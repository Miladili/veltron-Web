<?php
/**
 * Loop Card: Quick View, Wishlist & Compare Actions Widget (Free).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Actions_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_actions';
	}

	public function get_title(): string {
		return __( 'Loop Quick Actions (View, Wishlist, Compare)', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-favorite';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'quick view', 'wishlist', 'compare', 'actions' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_actions',
			array(
				'label' => __( 'Quick Actions', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_quick_view',
			array(
				'label'        => __( 'Quick View Popup', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_wishlist',
			array(
				'label'        => __( 'Wishlist Toggle', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_compare',
			array(
				'label'        => __( 'Compare Toggle', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		Plugin::print_inline_css_once();
		Plugin::enqueue_widget_assets();
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) && class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ) {
			\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->mark_assets_active();
		}
		$s       = $this->get_settings_for_display();
		$product = Loop_Card_Helper::resolve_loop_product( $s );
		if ( ! $product ) {
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Quick Actions', 'wsp-elementor-product' ) );
			return;
		}
		$pid = $product->get_id();
		?>
		<div class="wsp-loop-actions">
			<?php if ( 'yes' === ( $s['show_quick_view'] ?? 'yes' ) ) : ?>
				<button type="button" class="wsp-loop-act-btn as-qv-trigger" data-as-quickview="<?php echo esc_attr( (string) $pid ); ?>" data-product-url="<?php echo esc_url( $product->get_permalink() ); ?>" title="<?php esc_attr_e( 'Quick View', 'wsp-elementor-product' ); ?>" aria-label="<?php esc_attr_e( 'Quick View', 'wsp-elementor-product' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				</button>
			<?php endif; ?>
			<?php if ( 'yes' === ( $s['show_wishlist'] ?? 'yes' ) ) : ?>
				<button type="button" class="wsp-loop-act-btn" data-as-wishlist="<?php echo esc_attr( (string) $pid ); ?>" title="<?php esc_attr_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?>" aria-label="<?php esc_attr_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
				</button>
			<?php endif; ?>
			<?php if ( 'yes' === ( $s['show_compare'] ?? '' ) ) : ?>
				<button type="button" class="wsp-loop-act-btn" data-as-compare="<?php echo esc_attr( (string) $pid ); ?>" title="<?php esc_attr_e( 'Compare', 'wsp-elementor-product' ); ?>" aria-label="<?php esc_attr_e( 'Compare', 'wsp-elementor-product' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/></svg>
				</button>
			<?php endif; ?>
		</div>
		<?php
	}
}
