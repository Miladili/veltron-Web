<?php
/**
 * Elementor Widget: Veltron Checkout & Order Bump.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Checkout_Conversion;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Checkout_Builder_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_checkout_builder';
	}

	public function get_title(): string {
		return __( 'Veltron Checkout & Order Bump', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-checkout';
	}

	public function get_categories(): array {
		return array( 'likadeo_luxury_category' );
	}

	public function get_keywords(): array {
		return array( 'checkout', 'order bump', 'woocommerce', 'veltron' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_checkout_layout',
			array(
				'label' => __( 'Checkout Layout & Bump', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout_mode',
			array(
				'label'   => __( 'Layout Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'        => __( 'Follow Checkout Studio Settings (Recommended)', 'wsp-elementor-product' ),
					'step_2_express' => __( 'Fast 2-Step Express Checkout', 'wsp-elementor-product' ),
					'step_3_luxury'  => __( 'Luxury 3-Step Guided Checkout', 'wsp-elementor-product' ),
					'modern_split'   => __( 'Modern Split 2-Column Checkout', 'wsp-elementor-product' ),
					'standard'       => __( 'Standard Checkout', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'style_preset',
			array(
				'label'   => __( 'Visual Design Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'        => __( 'Follow Checkout Studio Settings (Recommended)', 'wsp-elementor-product' ),
					'likadeo_noir'   => __( 'Atelier Obsidian & Champagne Gold (Boutique)', 'wsp-elementor-product' ),
					'atelier_gold'   => __( 'Atelier Gold & Ivory (Luxury)', 'wsp-elementor-product' ),
					'minimal_pure'   => __( 'Minimal Pure White', 'wsp-elementor-product' ),
					'obsidian_vip'   => __( 'Obsidian Noir & Gold', 'wsp-elementor-product' ),
					'nordic_glass'   => __( 'Nordic Glass & Teal', 'wsp-elementor-product' ),
					'royal_emerald'  => __( 'Royal Emerald & Gold', 'wsp-elementor-product' ),
					'rose_champagne' => __( 'Rose Champagne Boutique', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-co-shell'          => '--wsp-co-accent: {{VALUE}};',
					'{{WRAPPER}} .wsp-co-editor-preview' => '--wsp-co-accent: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$s      = $this->get_settings_for_display();
		$cfg    = class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::get_config() : array();
		$mode   = sanitize_key( (string) ( $s['layout_mode'] ?? 'inherit' ) );
		$preset = sanitize_key( (string) ( $s['style_preset'] ?? 'inherit' ) );

		if ( 'inherit' === $mode || '' === $mode ) {
			$mode = (string) ( $cfg['layout_mode'] ?? 'step_2_express' );
		}
		if ( 'inherit' === $preset || '' === $preset ) {
			$preset = (string) ( $cfg['style_preset'] ?? 'likadeo_noir' );
		}

		$in_editor = class_exists( Plugin::class ) && Plugin::is_elementor_editor();

		if ( $in_editor ) {
			$presets = class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::get_presets() : array();
			$p       = $presets[ $preset ] ?? ( $presets['likadeo_noir'] ?? array(
				'surface' => '#FAF8F4',
				'card'    => '#FFFFFF',
				'border'  => '#EAE2D3',
				'text'    => '#1C1917',
				'muted'   => '#6E6459',
				'accent'  => '#1C1917',
				'gold'    => '#B8965A',
				'btn_txt' => '#FFFFFF',
			) );
			$accent  = sanitize_hex_color( (string) ( $s['accent_color'] ?? '' ) )
				?: sanitize_hex_color( (string) ( $cfg['accent_color'] ?? '' ) )
				?: $p['accent'];
			$gold    = sanitize_hex_color( (string) ( $cfg['secondary_color'] ?? '' ) ) ?: ( $p['gold'] ?? '#B8965A' );
			$surface = sanitize_hex_color( (string) ( $cfg['surface_color'] ?? '' ) ) ?: $p['surface'];
			$card    = sanitize_hex_color( (string) ( $cfg['card_bg_color'] ?? '' ) ) ?: $p['card'];
			$border  = sanitize_hex_color( (string) ( $cfg['border_color'] ?? '' ) ) ?: $p['border'];
			$text    = sanitize_hex_color( (string) ( $cfg['text_color'] ?? '' ) ) ?: $p['text'];
			$muted   = sanitize_hex_color( (string) ( $cfg['muted_color'] ?? '' ) ) ?: $p['muted'];
			$btn_txt = sanitize_hex_color( (string) ( $cfg['btn_txt_color'] ?? '' ) ) ?: $p['btn_txt'];
			$rad     = max( 0, min( 28, (int) ( $cfg['card_radius'] ?? 16 ) ) );

			$style_vars = sprintf(
				'--wsp-co-accent:%s;--wsp-co-gold:%s;--wsp-co-surface:%s;--wsp-co-card:%s;--wsp-co-border:%s;--wsp-co-text:%s;--wsp-co-muted:%s;--wsp-co-btn-txt:%s;',
				esc_attr( $accent ),
				esc_attr( $gold ),
				esc_attr( $surface ),
				esc_attr( $card ),
				esc_attr( $border ),
				esc_attr( $text ),
				esc_attr( $muted ),
				esc_attr( $btn_txt )
			);
			$co_uid = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'wsp-co-pv-' ) : 'wsp-co-pv-' . wp_rand( 1000, 999999 );
			?>
			<style>:where(#<?php echo esc_attr( $co_uid ); ?>){<?php echo str_replace( array( '<', '>' ), '', wp_strip_all_tags( $style_vars ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>}</style>
			<div id="<?php echo esc_attr( $co_uid ); ?>" class="wsp-co-editor-preview" style="padding:8px 0;color:var(--wsp-co-text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
				<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
					<strong style="font-size:13px;letter-spacing:0.04em;text-transform:uppercase;color:var(--wsp-co-gold);"><?php esc_html_e( 'Veltron Checkout & Order Bump Studio', 'wsp-elementor-product' ); ?></strong>
					<span style="font-size:11px;padding:3px 10px;border-radius:999px;background:var(--wsp-co-surface);border:1px solid var(--wsp-co-border);color:var(--wsp-co-muted);font-weight:700;">
						<?php echo esc_html( strtoupper( str_replace( '_', ' ', $mode ) ) . ' · ' . strtoupper( str_replace( '_', ' ', $preset ) ) ); ?>
					</span>
				</div>
				<?php if ( 'step_2_express' === $mode || 'step_3_luxury' === $mode ) : ?>
					<div style="display:flex;align-items:center;gap:10px;padding:0 0 12px;border-bottom:1px solid var(--wsp-co-border);margin-bottom:20px;flex-wrap:wrap;font-size:12.5px;">
						<span style="color:var(--wsp-co-gold);font-weight:600;"><?php esc_html_e( 'Cart', 'wsp-elementor-product' ); ?></span>
						<span style="color:var(--wsp-co-muted);">›</span>
						<span style="display:inline-flex;align-items:center;gap:6px;padding-bottom:4px;border-bottom:2px solid var(--wsp-co-gold);font-weight:700;color:var(--wsp-co-text);">
							<span style="width:18px;height:18px;border-radius:50%;background:var(--wsp-co-accent);color:var(--wsp-co-btn-txt);display:inline-flex;align-items:center;justify-content:center;font-size:10.5px;">1</span>
							<span><?php esc_html_e( 'Customer & Shipping', 'wsp-elementor-product' ); ?></span>
						</span>
						<span style="color:var(--wsp-co-muted);">›</span>
						<?php if ( 'step_3_luxury' === $mode ) : ?>
							<span style="display:inline-flex;align-items:center;gap:6px;padding-bottom:4px;font-weight:600;color:var(--wsp-co-muted);">
								<span style="width:18px;height:18px;border-radius:50%;border:1px solid var(--wsp-co-border);background:var(--wsp-co-surface);display:inline-flex;align-items:center;justify-content:center;font-size:10.5px;">2</span>
								<span><?php esc_html_e( 'Delivery Method', 'wsp-elementor-product' ); ?></span>
							</span>
							<span style="color:var(--wsp-co-muted);">›</span>
							<span style="display:inline-flex;align-items:center;gap:6px;padding-bottom:4px;font-weight:600;color:var(--wsp-co-muted);">
								<span style="width:18px;height:18px;border-radius:50%;border:1px solid var(--wsp-co-border);background:var(--wsp-co-surface);display:inline-flex;align-items:center;justify-content:center;font-size:10.5px;">3</span>
								<span><?php esc_html_e( 'Payment & Complete', 'wsp-elementor-product' ); ?></span>
							</span>
						<?php else : ?>
							<span style="display:inline-flex;align-items:center;gap:6px;padding-bottom:4px;font-weight:600;color:var(--wsp-co-muted);">
								<span style="width:18px;height:18px;border-radius:50%;border:1px solid var(--wsp-co-border);background:var(--wsp-co-surface);display:inline-flex;align-items:center;justify-content:center;font-size:10.5px;">2</span>
								<span><?php esc_html_e( 'Payment & Complete', 'wsp-elementor-product' ); ?></span>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div style="display:grid;grid-template-columns:1.25fr 0.92fr;gap:28px;align-items:start;">
					<div style="padding:2px 0;">
						<div style="font-size:16px;font-weight:700;margin-bottom:14px;"><?php esc_html_e( 'Billing & Shipping Details', 'wsp-elementor-product' ); ?></div>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
							<div style="height:40px;border-radius:9px;border:1px solid #DCD5C9;background:#fff;"></div>
							<div style="height:40px;border-radius:9px;border:1px solid #DCD5C9;background:#fff;"></div>
							<div style="grid-column:span 2;height:40px;border-radius:9px;border:1px solid #DCD5C9;background:#fff;"></div>
							<div style="grid-column:span 2;height:40px;border-radius:9px;border:1px solid #DCD5C9;background:#fff;"></div>
						</div>
						<div style="margin-top:18px;padding:13px 18px;border-radius:10px;background:var(--wsp-co-accent);color:var(--wsp-co-btn-txt);text-align:center;font-weight:700;font-size:13.5px;">
							<?php esc_html_e( 'Continue to Payment →', 'wsp-elementor-product' ); ?>
						</div>
					</div>
					<div style="background:var(--wsp-co-surface,#FAF8F4);border:1px solid var(--wsp-co-border);border-radius:14px;padding:22px;">
						<div style="font-size:15px;font-weight:700;padding-bottom:12px;margin-bottom:14px;border-bottom:1px solid var(--wsp-co-border);"><?php esc_html_e( 'Order Summary', 'wsp-elementor-product' ); ?></div>
						<div style="height:46px;border-radius:9px;border:1px solid var(--wsp-co-border);background:#fff;margin-bottom:12px;"></div>
						<div style="display:flex;gap:8px;margin-bottom:14px;">
							<div style="flex:1;height:36px;border-radius:8px;border:1px solid #DCD5C9;background:#fff;"></div>
							<div style="width:68px;height:36px;border-radius:8px;background:var(--wsp-co-accent);"></div>
						</div>
						<div style="padding:10px 12px;border-radius:10px;border:1px solid var(--wsp-co-border);background:#fff;font-size:11.5px;display:flex;align-items:center;justify-content:space-between;gap:8px;">
							<strong>VISA · PayPal · Klarna</strong>
							<span style="color:var(--wsp-co-gold);font-weight:700;"><?php esc_html_e( 'Payment Logos Ready', 'wsp-elementor-product' ); ?></span>
						</div>
					</div>
				</div>
			</div>
			<?php
			return;
		}

		if ( class_exists( Checkout_Conversion::class ) ) {
			echo Checkout_Conversion::shortcode_checkout( array( 'layout' => $mode, 'preset' => $preset ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo do_shortcode( '[woocommerce_checkout]' );
		}
	}
}
