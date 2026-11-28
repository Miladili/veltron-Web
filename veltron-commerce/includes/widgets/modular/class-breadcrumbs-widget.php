<?php
/**
 * Modular Elementor Widget: Breadcrumbs & Prev/Next Product Navigation.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Polylang_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs & Adjacent Product Navigation Widget.
 */
class Breadcrumbs_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_breadcrumbs';
	}

	public function get_title(): string {
		return __( 'Product Breadcrumbs & Nav', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-breadcrumbs wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'breadcrumbs', 'navigation', 'prev', 'next', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_breadcrumbs_content',
			array(
				'label' => __( 'Breadcrumbs & Prev/Next Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_breadcrumbs',
			array(
				'label'        => __( 'Show Breadcrumbs Trail', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_home_icon',
			array(
				'label'        => __( 'Show Home Icon', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_breadcrumbs' => 'yes' ),
			)
		);

		$this->add_control(
			'show_current_title',
			array(
				'label'        => __( 'Show Current Product Title', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_breadcrumbs' => 'yes' ),
			)
		);

		$this->add_control(
			'show_prev_next',
			array(
				'label'        => __( 'Show Back / Prev / Next Switcher', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'prev_next_style',
			array(
				'label'     => __( 'Prev / Next Display Style', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'compact_hover',
				'options'   => array(
					'compact_hover' => __( 'Compact Arrows + Back to Category', 'wsp-elementor-product' ),
					'pill'          => __( 'Icon Pills Only', 'wsp-elementor-product' ),
					'titles'        => __( 'Product Title Links', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_prev_next' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'topbar_align',
			array(
				'label'   => __( 'Alignment (When Prev/Next Hidden)', 'wsp-elementor-product' ),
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
					'{{WRAPPER}} .wsp-topbar' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'pill_bar'       => __( 'Glass Pill Bar', 'wsp-elementor-product' ),
				'minimal_line'   => __( 'Editorial Minimal Line', 'wsp-elementor-product' ),
				'soft_surface'   => __( 'Soft Tinted Card', 'wsp-elementor-product' ),
				'floating_chips' => __( 'Floating Micro Chips', 'wsp-elementor-product' ),
			),
			'pill_bar'
		);

		$this->start_controls_section(
			'section_breadcrumbs_style',
			array(
				'label' => __( 'Breadcrumbs Typography & Colors', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'breadcrumbs_typography',
				'selector' => '{{WRAPPER}} .wsp-breadcrumbs, {{WRAPPER}} .wsp-breadcrumbs a, {{WRAPPER}} .wsp-bc-current, {{WRAPPER}} .wsp-nav-back-btn',
			)
		);

		$this->add_control(
			'bc_link_color',
			array(
				'label'     => __( 'Link Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-breadcrumbs a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'bc_hover_color',
			array(
				'label'     => __( 'Link Hover Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-breadcrumbs a:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'bc_current_color',
			array(
				'label'     => __( 'Current Product Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-bc-current' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$show_bc = 'yes' === ( $settings['show_breadcrumbs'] ?? 'yes' );
				$show_pn = 'yes' === ( $settings['show_prev_next'] ?? 'yes' );
				if ( ! $show_bc && ! $show_pn ) {
					return;
				}

				$product_id  = $product->get_id();
				$terms       = wc_get_product_terms( $product_id, 'product_cat', array( 'orderby' => 'parent', 'order' => 'DESC' ) );
				$main_term   = ( ! empty( $terms ) && ! is_wp_error( $terms ) ) ? $terms[0] : null;
				$shop_id     = Polylang_Compat::translate_post_id( (int) wc_get_page_id( 'shop' ) );
				$back_url    = ( $main_term && ! is_wp_error( get_term_link( $main_term ) ) ) ? get_term_link( $main_term ) : ( $shop_id > 0 ? get_permalink( $shop_id ) : Polylang_Compat::home_url() );
				$back_label  = $main_term ? $main_term->name : __( 'Shop', 'wsp-elementor-product' );
				$pn_style    = (string) ( $settings['prev_next_style'] ?? 'compact_hover' );
				$show_home   = 'yes' === ( $settings['show_home_icon'] ?? 'yes' );
				$show_title  = 'yes' === ( $settings['show_current_title'] ?? 'yes' );
				$bc_chevron  = '<span class="wsp-bc-sep" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg></span>';
				?>
				<div class="wsp-topbar wsp-prevnext-<?php echo esc_attr( $pn_style ); ?>">
					<?php if ( $show_bc ) : ?>
						<nav class="wsp-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'wsp-elementor-product' ); ?>">
							<a class="wsp-bc-home" href="<?php echo esc_url( Polylang_Compat::home_url() ); ?>">
								<?php if ( $show_home ) : ?>
									<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
								<?php endif; ?>
								<span><?php esc_html_e( 'Home', 'wsp-elementor-product' ); ?></span>
							</a>
							<?php
							if ( $shop_id > 0 ) {
								echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								echo '<a href="' . esc_url( get_permalink( $shop_id ) ) . '">' . esc_html( Polylang_Compat::translate_ui_text( (string) get_the_title( $shop_id ) ) ) . '</a>';
							}
							if ( $main_term ) {
								$ancestors = array_reverse( get_ancestors( $main_term->term_id, 'product_cat' ) );
								foreach ( $ancestors as $ancestor_id ) {
									$anc_term = get_term( $ancestor_id, 'product_cat' );
									if ( $anc_term && ! is_wp_error( $anc_term ) ) {
										$anc_link = get_term_link( $anc_term );
										if ( ! is_wp_error( $anc_link ) ) {
											echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											echo '<a href="' . esc_url( $anc_link ) . '">' . esc_html( $anc_term->name ) . '</a>';
										}
									}
								}
								$term_link = get_term_link( $main_term );
								if ( ! is_wp_error( $term_link ) ) {
									echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo '<a href="' . esc_url( $term_link ) . '">' . esc_html( $main_term->name ) . '</a>';
								}
							}
							if ( $show_title ) {
								echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								echo '<span class="wsp-bc-current">' . esc_html( $product->get_name() ) . '</span>';
							}
							?>
						</nav>
					<?php endif; ?>

					<?php if ( $show_pn ) : ?>
						<?php
						$prev_post = get_previous_post( true, '', 'product_cat' );
						$next_post = get_next_post( true, '', 'product_cat' );
						?>
						<div class="wsp-prev-next">
							<?php if ( 'compact_hover' === $pn_style ) : ?>
								<a class="wsp-nav-back-btn" href="<?php echo esc_url( $back_url ); ?>">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
									<span><?php echo esc_html( $back_label ); ?></span>
								</a>
							<?php endif; ?>
							<?php if ( $prev_post instanceof \WP_Post ) : ?>
								<a class="wsp-nav-btn wsp-nav-prev" href="<?php echo esc_url( get_permalink( $prev_post ) ); ?>" title="<?php echo esc_attr( get_the_title( $prev_post ) ); ?>" aria-label="<?php echo esc_attr( get_the_title( $prev_post ) ); ?>">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
									<?php if ( 'titles' === $pn_style ) : ?>
										<span class="wsp-nav-label"><?php echo esc_html( wp_trim_words( get_the_title( $prev_post ), 4 ) ); ?></span>
									<?php endif; ?>
								</a>
							<?php endif; ?>
							<?php if ( $next_post instanceof \WP_Post ) : ?>
								<a class="wsp-nav-btn wsp-nav-next" href="<?php echo esc_url( get_permalink( $next_post ) ); ?>" title="<?php echo esc_attr( get_the_title( $next_post ) ); ?>" aria-label="<?php echo esc_attr( get_the_title( $next_post ) ); ?>">
									<?php if ( 'titles' === $pn_style ) : ?>
										<span class="wsp-nav-label"><?php echo esc_html( wp_trim_words( get_the_title( $next_post ), 4 ) ); ?></span>
									<?php endif; ?>
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
								</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
				<?php
			}
		);
	}
}
