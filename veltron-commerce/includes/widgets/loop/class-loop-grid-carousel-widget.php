<?php
/**
 * Loop Grid & Carousel Widget (Free Elementor Pro Alternative).
 *
 * Displays WooCommerce products in a responsive Grid or Carousel using ANY custom
 * Elementor Loop Card template built with Elementor Free + Veltron Commerce Loop widgets.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Grid_Carousel_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_grid_carousel';
	}

	public function get_title(): string {
		return __( 'Loop Grid & Carousel (Custom Card Template)', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder', 'woocommerce-elements', 'general' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'grid', 'carousel', 'products', 'elementor free', 'template', 'کارت', 'حلقه' );
	}

	public function get_script_depends(): array {
		return array( 'wsp-frontend' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	private function get_product_terms_options( string $taxonomy ): array {
		$opts = array();
		if ( ! is_admin() && ! Plugin::is_elementor_editor() ) {
			return $opts;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 100,
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $t ) {
				if ( $t instanceof \WP_Term ) {
					$opts[ $t->slug ] = $t->name;
				}
			}
		}
		return $opts;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_loop_template',
			array(
				'label' => __( 'Loop Template & Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'template_id',
			array(
				'label'       => __( 'Choose Loop Card Template', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => Loop_Card_Helper::get_loop_templates_options(),
				'description' => __( 'Design a custom card in Templates -> Saved Templates using Veltron Commerce Loop Builder widgets (or run the Store Setup Wizard to generate one automatically).', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'card_preset',
			array(
				'label'   => __( 'Loop Card Design Skin', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'minimal',
				'options' => array(
					'minimal'        => __( 'Simple — Atelier Minimal Card', 'wsp-elementor-product' ),
					'jewelry_crown'  => __( 'High-Luxury — Jewelry Crown (Gold Double Border)', 'wsp-elementor-product' ),
					'chic_boutique'  => __( 'Chic — Parisian Boutique', 'wsp-elementor-product' ),
					'obsidian_vault' => __( 'Vault Dark — Obsidian & Champagne Gold', 'wsp-elementor-product' ),
					'glass_modern'   => __( 'Modern — Frosted Glass Card', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'layout_mode',
			array(
				'label'   => __( 'Display Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid'     => __( 'Responsive Grid', 'wsp-elementor-product' ),
					'carousel' => __( 'Smooth Carousel Slider', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'cols_desktop',
			array(
				'label'   => __( 'Desktop Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '4',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
			)
		);

		$this->add_control(
			'cols_tablet',
			array(
				'label'   => __( 'Tablet Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);

		$this->add_control(
			'cols_mobile',
			array(
				'label'   => __( 'Mobile Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '2',
				'options' => array(
					'1' => '1',
					'2' => '2',
				),
			)
		);

		$this->add_control(
			'show_arrows',
			array(
				'label'        => __( 'Carousel Arrows', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => __( 'Autoplay', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => __( 'Autoplay Delay (ms)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4500,
				'min'       => 1500,
				'max'       => 12000,
				'step'      => 500,
				'condition' => array(
					'layout_mode' => 'carousel',
					'autoplay'    => 'yes',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_loop_query',
			array(
				'label' => __( 'Product Query & Source', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'query_source',
			array(
				'label'   => __( 'Product Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'latest',
				'options' => array(
					'latest'      => __( 'Latest Products', 'wsp-elementor-product' ),
					'bestsellers' => __( 'Best Sellers', 'wsp-elementor-product' ),
					'onsale'      => __( 'On Sale Products', 'wsp-elementor-product' ),
					'featured'    => __( 'Featured Products', 'wsp-elementor-product' ),
					'related'     => __( 'Related to Current Product', 'wsp-elementor-product' ),
					'archive'     => __( 'Current Archive / Search Query', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'categories',
			array(
				'label'       => __( 'Filter by Categories', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_product_terms_options( 'product_cat' ),
				'label_block' => true,
				'condition'   => array( 'query_source!' => 'archive' ),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => __( 'Products Count', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 8,
				'min'     => 1,
				'max'     => 48,
			)
		);

		$this->add_control(
			'hide_out_of_stock',
			array(
				'label'        => __( 'Hide Out of Stock', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_loop_style',
			array(
				'label' => __( 'Spacing & Grid Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'grid_gap',
			array(
				'label'      => __( 'Columns & Row Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 48 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 20 ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-loop-grid-track' => '--wsp-loop-gap: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'card_bg',
			array(
				'label'     => __( 'Card Surface Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-card-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_border',
			array(
				'label'     => __( 'Card Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-card-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_accent',
			array(
				'label'     => __( 'Accent & Button Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_btn_text',
			array(
				'label'     => __( 'Button Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-btn-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_text',
			array(
				'label'     => __( 'Card Title & Price Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_radius',
			array(
				'label'      => __( 'Card Roundness', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 32 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => __( 'Card Inner Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 28 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-loop-collection' => '--wsp-loop-pad: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	private function query_products( array $s ): array {
		$limit  = max( 1, min( 48, (int) ( $s['posts_per_page'] ?? 8 ) ) );
		$source = sanitize_key( (string) ( $s['query_source'] ?? 'latest' ) );

		if ( 'archive' === $source && ( is_shop() || is_product_taxonomy() || is_search() ) && ( ! class_exists( '\AuraShop_Query_Engine' ) || ! \AuraShop_Query_Engine::instance()->has_active_request_filters() ) ) {
			global $wp_query;
			if ( $wp_query instanceof \WP_Query && ! empty( $wp_query->posts ) ) {
				$out = array();
				foreach ( array_slice( $wp_query->posts, 0, $limit ) as $p ) {
					$pid = is_object( $p ) ? (int) $p->ID : (int) $p;
					$wc  = wc_get_product( $pid );
					if ( $wc instanceof \WC_Product ) {
						$out[] = $wc;
					}
				}
				if ( ! empty( $out ) ) {
					return $out;
				}
			}
		}

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$tax_query  = array();
		$meta_query = array();

		if ( 'archive' === $source && is_product_taxonomy() ) {
			$qo = get_queried_object();
			if ( $qo instanceof \WP_Term && ! empty( $qo->taxonomy ) ) {
				$tax_query[] = array(
					'taxonomy'         => $qo->taxonomy,
					'field'            => 'term_id',
					'terms'            => array( (int) $qo->term_id ),
					'include_children' => true,
				);
			}
		}

		if ( ! empty( $s['categories'] ) && is_array( $s['categories'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', $s['categories'] ),
			);
		}

		if ( 'bestsellers' === $source ) {
			$args['meta_key'] = 'total_sales';
			$args['orderby']  = 'meta_value_num';
		} elseif ( 'onsale' === $source && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$sale_ids         = wc_get_product_ids_on_sale();
			$args['post__in'] = ! empty( $sale_ids ) ? $sale_ids : array( 0 );
		} elseif ( 'featured' === $source ) {
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => 'featured',
			);
		} elseif ( 'related' === $source ) {
			global $product;
			if ( $product instanceof \WC_Product && function_exists( 'wc_get_related_products' ) ) {
				$rel              = wc_get_related_products( $product->get_id(), $limit );
				$args['post__in'] = ! empty( $rel ) ? $rel : array( 0 );
			}
		}

		if ( 'yes' === ( $s['hide_out_of_stock'] ?? '' ) ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => 'instock',
				'compare' => '=',
			);
		}

		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		if ( 'archive' === $source && class_exists( '\AuraShop_Query_Engine' ) && \AuraShop_Query_Engine::instance()->has_active_request_filters() ) {
			$args = \AuraShop_Query_Engine::instance()->apply_request_filters_to_args( $args );
		}

		$q        = new \WP_Query( $args );
		$products = array();
		foreach ( $q->posts as $post ) {
			$wc = wc_get_product( $post->ID );
			if ( $wc instanceof \WC_Product ) {
				$products[] = $wc;
			}
		}
		return $products;
	}

	protected function render(): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		Plugin::print_inline_css_once();
		Plugin::enqueue_widget_assets();
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) && class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ) {
			\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->mark_assets_active();
		}

		$s          = $this->get_settings_for_display();
		$tpl_id     = absint( $s['template_id'] ?? 0 );
		$mode       = ( 'carousel' === ( $s['layout_mode'] ?? 'grid' ) ) ? 'carousel' : 'grid';
		$c_desk     = max( 1, min( 6, absint( $s['cols_desktop'] ?? 4 ) ) );
		$c_tab      = max( 1, min( 4, absint( $s['cols_tablet'] ?? 3 ) ) );
		$c_mob      = max( 1, min( 2, absint( $s['cols_mobile'] ?? 2 ) ) );
		$products   = $this->query_products( $s );
		$is_archive_filtered = ( 'archive' === ( $s['query_source'] ?? 'latest' ) )
			&& class_exists( '\AuraShop_Query_Engine' )
			&& \AuraShop_Query_Engine::instance()->has_active_request_filters();

		if ( empty( $products ) && ! $is_archive_filtered ) {
			if ( Plugin::is_elementor_editor() ) {
				Loop_Card_Helper::render_editor_placeholder( __( 'No published WooCommerce products match this query yet.', 'wsp-elementor-product' ) );
			}
			return;
		}

		$style_vars = sprintf(
			'--wsp-loop-cols:%d;--wsp-loop-cols-tab:%d;--wsp-loop-cols-mob:%d;',
			$c_desk,
			$c_tab,
			$c_mob
		);

		$preset     = sanitize_key( (string) ( $s['card_preset'] ?? 'minimal' ) );
		if ( ! in_array( $preset, array( 'minimal', 'jewelry_crown', 'chic_boutique', 'obsidian_vault', 'glass_modern' ), true ) ) {
			$preset = 'minimal';
		}

		$wrap_cls = 'wsp-loop-collection is-mode-' . $mode . ' is-card-' . $preset;
		?>
		<div class="<?php echo esc_attr( $wrap_cls ); ?>"
			style="<?php echo esc_attr( $style_vars ); ?>"
			<?php if ( 'carousel' === $mode ) : ?>
				data-wsp-loop-carousel
				data-autoplay="<?php echo esc_attr( ( 'yes' === ( $s['autoplay'] ?? '' ) ) ? '1' : '0' ); ?>"
				data-speed="<?php echo esc_attr( (string) max( 1500, (int) ( $s['autoplay_speed'] ?? 4500 ) ) ); ?>"
			<?php endif; ?>>

			<?php if ( 'carousel' === $mode && 'yes' === ( $s['show_arrows'] ?? 'yes' ) ) : ?>
				<button type="button" class="wsp-loop-nav wsp-loop-prev" data-wsp-loop-prev aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">‹</button>
				<button type="button" class="wsp-loop-nav wsp-loop-next" data-wsp-loop-next aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">›</button>
			<?php endif; ?>

			<div class="wsp-loop-grid-track" data-wsp-loop-track>
				<?php if ( empty( $products ) ) : ?>
					<div class="wsp-loop-empty" style="grid-column:1 / -1;padding:36px 20px;text-align:center;">
						<p style="margin:0;opacity:0.78;"><?php echo esc_html( class_exists( '\AuraShop_I18n' ) ? \AuraShop_I18n::t( 'no_products_found' ) : __( 'No matching products found.', 'wsp-elementor-product' ) ); ?></p>
					</div>
				<?php else : ?>
				<?php foreach ( $products as $wc_prod ) : ?>
					<article class="wsp-loop-card-item" data-wsp-loop-card data-product-id="<?php echo esc_attr( (string) $wc_prod->get_id() ); ?>">
						<?php
						$card_html = '';
						if ( $tpl_id > 0 ) {
							$card_html = Loop_Card_Helper::render_loop_template_for_product( $tpl_id, $wc_prod );
						}
						if ( '' !== trim( $card_html ) ) {
							echo $card_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						} else {
							// Clean native fallback card when no Elementor template is selected yet.
							$img_id = (int) $wc_prod->get_image_id();
							$img_u  = $img_id ? wp_get_attachment_image_url( $img_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
							?>
							<div class="wsp-loop-fallback-card">
								<a class="wsp-loop-fallback-img" href="<?php echo esc_url( $wc_prod->get_permalink() ); ?>">
									<img src="<?php echo esc_url( (string) $img_u ); ?>" alt="<?php echo esc_attr( $wc_prod->get_name() ); ?>" loading="lazy" />
								</a>
								<h3 class="wsp-loop-fallback-title">
									<a href="<?php echo esc_url( $wc_prod->get_permalink() ); ?>"><?php echo esc_html( $wc_prod->get_name() ); ?></a>
								</h3>
								<div class="wsp-loop-fallback-price"><?php echo wp_kses_post( $wc_prod->get_price_html() ); ?></div>
							</div>
							<?php
						}
						?>
					</article>
				<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
