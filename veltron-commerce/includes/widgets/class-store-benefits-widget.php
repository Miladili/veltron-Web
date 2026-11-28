<?php
/**
 * Elementor Widget: Veltron Store Benefits Showcase (.lkd-benefits).
 *
 * Registers rich Elementor Content + Style controls with multilingual defaults (DE / FR / EN / FA),
 * language-aware destination URL resolution, and editable overrides per language or universally,
 * delegating runtime rendering cleanly to `WSP_Elementor_Product\Store_Benefits`.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Admin_Hub;
use WSP_Elementor_Product\Store_Benefits;

defined( 'ABSPATH' ) || exit;

class Store_Benefits_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_store_benefits';
	}

	public function get_title(): string {
		return __( 'Veltron Store Benefits Showcase', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-info-box';
	}

	public function get_categories(): array {
		return array( 'likadeo-elements', 'aurashop-suite', 'wsp-product-pro', 'general' );
	}

	public function get_keywords(): array {
		return array(
			'benefits', 'vorteile', 'avantages', 'exklusive', 'exclusifs',
			'loyalty', 'treuepunkte', 'fidelite', 'first10', 'discount',
			'referral', 'freunde', 'shipping', 'versand', 'livraison',
			'likadeo', 'veltron', 'lkd-benefits', 'trust', 'showcase',
		);
	}

	public function get_style_depends(): array {
		return array( 'wsp-benefits' );
	}

	/**
	 * List published WordPress pages for the Elementor Page Selector control.
	 *
	 * @return array<string, string>
	 */
	private function get_pages_options(): array {
		$opts = array( '' => __( '— Auto-Detect Benefits Page —', 'wsp-elementor-product' ) );
		if ( ! function_exists( 'get_pages' ) ) {
			return $opts;
		}
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'sort_column' => 'post_title',
				'number'      => 150,
			)
		);
		if ( is_array( $pages ) ) {
			foreach ( $pages as $p ) {
				if ( $p instanceof \WP_Post ) {
					$label = '' !== trim( $p->post_title ) ? $p->post_title : '#' . $p->ID;
					if ( function_exists( 'pll_get_post_language' ) ) {
						$pl = pll_get_post_language( $p->ID, 'slug' );
						if ( is_string( $pl ) && '' !== $pl ) {
							$label .= ' [' . strtoupper( $pl ) . ']';
						}
					}
					$opts[ (string) $p->ID ] = $label;
				}
			}
		}
		return $opts;
	}

	protected function register_controls(): void {
		$this->register_multilingual_controls();
		$this->register_header_footer_controls();
		$this->register_cards_controls();
		$this->register_layout_controls();
		$this->register_style_controls();
	}

	private function register_multilingual_controls(): void {
		$this->start_controls_section(
			'sec_multilingual',
			array(
				'label' => __( 'Smart Language & Link Resolution', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'lang_info_box',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<div style="padding:10px 12px;border-radius:8px;background:#F5F0E8;border:1px solid #D5D0C7;font-size:12px;line-height:1.55;color:#252525;">'
					. esc_html__( 'Styled natively with the Store Site Palette (#171717 Charcoal · #8A9298 Silver · #F5F0E8 Ivory · #D5D0C7 Beige). Automatically detects the active Polylang / WPML language and resolves /de/exklusive-vorteile/ on German pages and /fr/avantages-exclusifs/ on French pages.', 'wsp-elementor-product' )
					. '</div>',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->add_control(
			'language_mode',
			array(
				'label'   => __( 'Language Detection', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Smart Auto (Polylang / WPML / TranslatePress / Page Language)', 'wsp-elementor-product' ),
					'de'   => __( 'Force German (DE)', 'wsp-elementor-product' ),
					'fr'   => __( 'Force French (FR)', 'wsp-elementor-product' ),
					'en'   => __( 'Force English (EN)', 'wsp-elementor-product' ),
					'fa'   => __( 'Force Persian (FA)', 'wsp-elementor-product' ),
					'ar'   => __( 'Force Arabic (AR)', 'wsp-elementor-product' ),
					'es'   => __( 'Force Spanish (ES)', 'wsp-elementor-product' ),
					'it'   => __( 'Force Italian (IT)', 'wsp-elementor-product' ),
					'nl'   => __( 'Force Dutch (NL)', 'wsp-elementor-product' ),
					'tr'   => __( 'Force Turkish (TR)', 'wsp-elementor-product' ),
				),
			)
		);

		$default_brand = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
		$this->add_control(
			'brand_name',
			array(
				'label'       => __( 'Store / Brand Name', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $default_brand,
				'placeholder' => '' !== $default_brand ? $default_brand : __( 'Your Store Name', 'wsp-elementor-product' ),
				'description' => __( 'Used inside the default multilingual eyebrow headline when no custom eyebrow text is set (defaults to WordPress Site Title).', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'link_mode',
			array(
				'label'   => __( 'Destination URL Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => __( 'Smart Auto Benefits / Store Page', 'wsp-elementor-product' ),
					'page'   => __( 'Select WordPress Page (Auto-Translated)', 'wsp-elementor-product' ),
					'custom' => __( 'Custom URLs per Language', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'target_page_id',
			array(
				'label'     => __( 'Benefits Target Page', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT2,
				'default'   => '',
				'options'   => $this->get_pages_options(),
				'condition' => array( 'link_mode' => 'page' ),
			)
		);

		$site_base_ph = function_exists( 'home_url' ) ? home_url( '/exclusive-benefits/' ) : 'https://example.com/exclusive-benefits/';
		$this->add_control(
			'custom_base_url_de',
			array(
				'label'       => __( 'German Base URL (DE)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => function_exists( 'home_url' ) ? home_url( '/de/exklusive-vorteile/' ) : $site_base_ph,
				'label_block' => true,
				'condition'   => array( 'link_mode' => 'custom' ),
			)
		);

		$this->add_control(
			'custom_base_url_fr',
			array(
				'label'       => __( 'French Base URL (FR)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => function_exists( 'home_url' ) ? home_url( '/fr/avantages-exclusifs/' ) : $site_base_ph,
				'label_block' => true,
				'condition'   => array( 'link_mode' => 'custom' ),
			)
		);

		$this->add_control(
			'custom_base_url_en',
			array(
				'label'       => __( 'English Base URL (EN)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => $site_base_ph,
				'label_block' => true,
				'condition'   => array( 'link_mode' => 'custom' ),
			)
		);

		$this->add_control(
			'custom_base_url_fallback',
			array(
				'label'       => __( 'Fallback Base URL (Other Languages)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => $site_base_ph,
				'label_block' => true,
				'condition'   => array( 'link_mode' => 'custom' ),
			)
		);

		$this->add_control(
			'smart_translate_custom_urls',
			array(
				'label'        => __( 'Auto-Translate Internal Custom URLs', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'When a single fallback/custom URL points to an internal page (like /exklusive-vorteile/), automatically map it to the active language translation while keeping #anchors.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'open_new_tab',
			array(
				'label'        => __( 'Open Links in New Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	private function register_header_footer_controls(): void {
		$this->start_controls_section(
			'sec_header_footer',
			array(
				'label' => __( 'Header & CTA Button Copy (Editable)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_header',
			array(
				'label'        => __( 'Show Section Header', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_footer',
			array(
				'label'        => __( 'Show Integrated Footer CTA Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'hdr_edit_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => '<div style="font-size:11.5px;color:#6E6257;line-height:1.5;margin-bottom:4px;">'
					. esc_html__( 'Leave any field blank to use the built-in smart text for that language, or type custom text in Universal Override or inside each language tab.', 'wsp-elementor-product' )
					. '</div>',
			)
		);

		$this->start_controls_tabs( 'tabs_header_copy' );

		$this->start_controls_tab( 'tab_hdr_de', array( 'label' => 'DE' ) );
		$this->add_control( 'de_eyebrow', array( 'label' => __( 'Eyebrow (German)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Ihre Vorteile bei Likadeo', 'label_block' => true ) );
		$this->add_control( 'de_title', array( 'label' => __( 'Main Heading (German)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Mehr entdecken, Mehr genießen', 'label_block' => true ) );
		$this->add_control( 'de_subtitle', array( 'label' => __( 'Subtitle (German)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'placeholder' => 'Freuen Sie sich auf exklusive Vorteile, besondere Angebote und einen Service, der Ihren Einkauf noch schöner macht.' ) );
		$this->add_control( 'de_cta_text', array( 'label' => __( 'CTA Button Label (German)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Alle Vorteile entdecken', 'label_block' => true ) );
		$this->end_controls_tab();

		$this->start_controls_tab( 'tab_hdr_fr', array( 'label' => 'FR' ) );
		$this->add_control( 'fr_eyebrow', array( 'label' => __( 'Eyebrow (French)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Vos avantages chez Likadeo', 'label_block' => true ) );
		$this->add_control( 'fr_title', array( 'label' => __( 'Main Heading (French)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Découvrez plus, profitez plus', 'label_block' => true ) );
		$this->add_control( 'fr_subtitle', array( 'label' => __( 'Subtitle (French)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'placeholder' => 'Profitez d’avantages exclusifs, d’offres spéciales et d’un service qui rend vos achats encore plus agréables.' ) );
		$this->add_control( 'fr_cta_text', array( 'label' => __( 'CTA Button Label (French)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Découvrir tous les avantages', 'label_block' => true ) );
		$this->end_controls_tab();

		$this->start_controls_tab( 'tab_hdr_en', array( 'label' => __( 'EN / All', 'wsp-elementor-product' ) ) );
		$this->add_control( 'en_eyebrow', array( 'label' => __( 'Eyebrow (English)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Your Store Benefits', 'wsp-elementor-product' ), 'label_block' => true ) );
		$this->add_control( 'en_title', array( 'label' => __( 'Main Heading (English)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Discover more, enjoy more', 'wsp-elementor-product' ), 'label_block' => true ) );
		$this->add_control( 'en_subtitle', array( 'label' => __( 'Subtitle (English)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'placeholder' => __( 'Enjoy exclusive privileges, special offers, and attentive service.', 'wsp-elementor-product' ) ) );
		$this->add_control( 'en_cta_text', array( 'label' => __( 'CTA Button Label (English)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Explore all benefits', 'wsp-elementor-product' ), 'label_block' => true ) );
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'hdr_universal_heading',
			array(
				'label'     => __( 'Universal Fallback / Current-Page Override (Optional)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control( 'custom_eyebrow', array( 'label' => __( 'Universal Eyebrow', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Overrides auto text if language tab above is empty', 'wsp-elementor-product' ), 'label_block' => true ) );
		$this->add_control( 'custom_title', array( 'label' => __( 'Universal Main Heading', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ) );
		$this->add_control( 'custom_subtitle', array( 'label' => __( 'Universal Subtitle', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '' ) );
		$this->add_control( 'custom_cta_text', array( 'label' => __( 'Universal CTA Button Label', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ) );
		$this->add_control( 'cta_custom_url', array( 'label' => __( 'Override Footer CTA URL (Optional)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Leave blank to use smart language benefits URL', 'wsp-elementor-product' ), 'label_block' => true ) );

		$this->end_controls_section();
	}

	private function register_cards_controls(): void {
		$this->start_controls_section(
			'sec_cards',
			array(
				'label' => __( 'Benefit Cards (4 Ready + Editable)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'enabled',
			array(
				'label'        => __( 'Show Card', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$repeater->add_control(
			'card_preset',
			array(
				'label'   => __( 'Card Multilingual Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'points'   => __( '01 · Loyalty Points (Treuepunkte / Fidélité)', 'wsp-elementor-product' ),
					'discount' => __( '02 · 10% Welcome Discount (FIRST10)', 'wsp-elementor-product' ),
					'referral' => __( '03 · Invite Friends (Freunde / Parrainage)', 'wsp-elementor-product' ),
					'shipping' => __( '04 · Free Shipping (Versand / Livraison)', 'wsp-elementor-product' ),
					'custom'   => __( 'Custom Card', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'highlight_card',
			array(
				'label'        => __( 'Highlighted Obsidian Card (.lkd-benefit--discount)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'icon_preset',
			array(
				'label'   => __( 'Icon Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'points',
				'options' => array(
					'points'      => __( 'Coins Stack (Points)', 'wsp-elementor-product' ),
					'discount'    => __( 'Price Tag (Discount)', 'wsp-elementor-product' ),
					'referral'    => __( 'Friends / Users (Referral)', 'wsp-elementor-product' ),
					'shipping'    => __( 'Delivery Truck (Shipping)', 'wsp-elementor-product' ),
					'gift'        => __( 'Gift Box', 'wsp-elementor-product' ),
					'shield'      => __( 'Guarantee Shield', 'wsp-elementor-product' ),
					'sparkle'     => __( 'VIP Star / Sparkle', 'wsp-elementor-product' ),
					'custom_icon' => __( 'Custom Elementor Icon / SVG', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'custom_icon',
			array(
				'label'     => __( 'Choose Custom Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array( 'icon_preset' => 'custom_icon' ),
			)
		);

		$repeater->add_control(
			'show_soon_badge',
			array(
				'label'        => __( 'Show "Coming Soon" Corner Pill', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'promo_code',
			array(
				'label'       => __( 'Promo / Voucher Code Pill (e.g. FIRST10)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'FIRST10',
			)
		);

		$repeater->add_control(
			'copy_code_on_click',
			array(
				'label'        => __( 'Copy Code When Clicking Badge Pill', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'promo_code!' => '' ),
			)
		);

		$repeater->add_control( 'heading_de_card', array( 'label' => __( 'German Text Overrides (DE)', 'wsp-elementor-product' ), 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
		$repeater->add_control( 'title_de', array( 'label' => __( 'Title (DE)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Leave blank for smart German default', 'wsp-elementor-product' ), 'label_block' => true ) );
		$repeater->add_control( 'text_de', array( 'label' => __( 'Description (DE)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'placeholder' => __( 'Leave blank for smart German default', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'soon_de', array( 'label' => __( 'Badge Text (DE)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Demnächst', 'condition' => array( 'show_soon_badge' => 'yes' ) ) );

		$repeater->add_control( 'heading_fr_card', array( 'label' => __( 'French Text Overrides (FR)', 'wsp-elementor-product' ), 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
		$repeater->add_control( 'title_fr', array( 'label' => __( 'Title (FR)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => __( 'Leave blank for smart French default', 'wsp-elementor-product' ), 'label_block' => true ) );
		$repeater->add_control( 'text_fr', array( 'label' => __( 'Description (FR)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'placeholder' => __( 'Leave blank for smart French default', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'soon_fr', array( 'label' => __( 'Badge Text (FR)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Bientôt disponible', 'condition' => array( 'show_soon_badge' => 'yes' ) ) );

		$repeater->add_control( 'heading_en_card', array( 'label' => __( 'English & Universal Text Overrides', 'wsp-elementor-product' ), 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
		$repeater->add_control( 'title_en', array( 'label' => __( 'Title (EN)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ) );
		$repeater->add_control( 'text_en', array( 'label' => __( 'Description (EN)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '' ) );
		$repeater->add_control( 'soon_en', array( 'label' => __( 'Badge Text (EN)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'Coming soon', 'condition' => array( 'show_soon_badge' => 'yes' ) ) );
		$repeater->add_control( 'custom_title', array( 'label' => __( 'Universal Title Override', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ) );
		$repeater->add_control( 'custom_text', array( 'label' => __( 'Universal Description Override', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '' ) );
		$repeater->add_control( 'custom_soon', array( 'label' => __( 'Universal Badge Override', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'show_soon_badge' => 'yes' ) ) );

		$repeater->add_control( 'heading_link_card', array( 'label' => __( 'Card Destination URL (Language-Aware)', 'wsp-elementor-product' ), 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
		$repeater->add_control(
			'link_type',
			array(
				'label'   => __( 'Link Target Behavior', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'benefits_anchor',
				'options' => array(
					'benefits_anchor' => __( 'Active-Language Benefits Page + Anchor (#lkpd-...)', 'wsp-elementor-product' ),
					'shipping_page'   => __( 'Dedicated Shipping Info Page (/de/zahlung-und-versand/ · /fr/paiement-et-envoi/)', 'wsp-elementor-product' ),
					'custom'          => __( 'Custom URLs (per Language / Universal)', 'wsp-elementor-product' ),
					'none'            => __( 'Static Card (No Link)', 'wsp-elementor-product' ),
				),
			)
		);
		$repeater->add_control( 'anchor', array( 'label' => __( 'Section Anchor ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => '#lkpd-treueprogramm', 'condition' => array( 'link_type' => 'benefits_anchor' ) ) );
		$repeater->add_control( 'custom_url_de', array( 'label' => __( 'Custom Link (DE)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => function_exists( 'home_url' ) ? home_url( '/de/exklusive-vorteile/#lkpd-...' ) : 'https://example.com/de/exklusive-vorteile/#lkpd-...', 'label_block' => true, 'condition' => array( 'link_type' => 'custom' ) ) );
		$repeater->add_control( 'custom_url_fr', array( 'label' => __( 'Custom Link (FR)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'placeholder' => function_exists( 'home_url' ) ? home_url( '/fr/avantages-exclusifs/#lkpd-...' ) : 'https://example.com/fr/avantages-exclusifs/#lkpd-...', 'label_block' => true, 'condition' => array( 'link_type' => 'custom' ) ) );
		$repeater->add_control( 'custom_url_all', array( 'label' => __( 'Universal Custom Link (Fallback)', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true, 'condition' => array( 'link_type' => 'custom' ) ) );

		$this->add_control(
			'cards',
			array(
				'label'       => __( 'Benefit Items', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => Store_Benefits::get_default_cards(),
				'title_field' => '<# var lbl = custom_title || title_de || title_fr || card_preset; #>{{{ lbl }}}',
			)
		);

		$this->end_controls_section();
	}

	private function register_layout_controls(): void {
		$this->start_controls_section(
			'sec_layout',
			array(
				'label' => __( 'Layout & HTML Semantics', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Grid Columns', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '4',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => array( '1' => '1', '2' => '2', '3' => '3', '4' => '4' ),
				'selectors'      => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-cols: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'palette_preset',
			array(
				'label'   => __( 'Color Palette Theme', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'site_charcoal_ivory',
				'options' => array(
					'site_charcoal_ivory' => __( 'Site Palette — Charcoal, Silver & Ivory (#171717 · #8A9298 · #F5F0E8)', 'wsp-elementor-product' ),
					'ivory_silver_soft'   => __( 'Light Editorial — Pure White Frame & Ivory Cards', 'wsp-elementor-product' ),
					'obsidian_atelier'    => __( 'Obsidian Gallery — Dark Charcoal Frame & Ivory Highlight', 'wsp-elementor-product' ),
					'espresso_gold'       => __( 'Classic Espresso & Champagne Gold (#4E3E31 · #B59365)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'frame_style',
			array(
				'label'   => __( 'Container Frame Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'card',
				'options' => array(
					'card' => __( 'Rounded Ivory Section Frame (Matches Homepage Sections)', 'wsp-elementor-product' ),
					'band' => __( 'Full-Width Edge-to-Edge Band', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control( 'title_tag', array( 'label' => __( 'Main Heading HTML Tag', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'h2', 'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'div' => 'DIV' ) ) );
		$this->add_control( 'card_title_tag', array( 'label' => __( 'Card Heading HTML Tag', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'h3', 'options' => array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'div' => 'DIV' ) ) );
		$this->add_control( 'show_eyebrow_rules', array( 'label' => __( 'Show Eyebrow Side Hairlines', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'show_cta_arrow', array( 'label' => __( 'Show Arrow Icon on CTA Button', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control(
			'header_align',
			array(
				'label'   => __( 'Header Alignment', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::CHOOSE,
				'default' => 'center',
				'options' => array(
					'left'   => array( 'title' => __( 'Start', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Center', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => __( 'End', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-right' ),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {
		$this->start_controls_section( 'sec_style_container', array( 'label' => __( 'Container & Surfaces', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( Group_Control_Background::get_type(), array( 'name' => 'header_background', 'label' => __( 'Header Surface Background', 'wsp-elementor-product' ), 'types' => array( 'classic', 'gradient' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__header' ) );
		$this->add_control( 'footer_bg_color', array( 'label' => __( 'Footer Background Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-footer-bg: {{VALUE}};' ) ) );
		$this->add_control( 'divider_border_color', array( 'label' => __( 'Hairline Divider & Border Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-border: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'container_radius', array( 'label' => __( 'Outer Corner Radius', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 36 ) ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'header_padding', array( 'label' => __( 'Header Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__header' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'footer_padding', array( 'label' => __( 'Footer Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__footer' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style_header', array( 'label' => __( 'Header Typography & Colors', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'eyebrow_color', array( 'label' => __( 'Eyebrow Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-eyebrow-color: {{VALUE}};' ) ) );
		$this->add_control( 'eyebrow_rule_color', array( 'label' => __( 'Eyebrow Hairline Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-rule-color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'eyebrow_typography', 'label' => __( 'Eyebrow Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__eyebrow' ) );
		$this->add_control( 'title_color', array( 'label' => __( 'Main Heading Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-title-color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'title_typography', 'label' => __( 'Main Heading Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__title' ) );
		$this->add_control( 'subtitle_color', array( 'label' => __( 'Subtitle Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-subtitle-color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'subtitle_typography', 'label' => __( 'Subtitle Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__subtitle' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style_cards', array( 'label' => __( 'Standard Benefit Cards', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'card_bg_color', array( 'label' => __( 'Card Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-card-bg: {{VALUE}};' ) ) );
		$this->add_control( 'card_hover_bg_color', array( 'label' => __( 'Card Hover Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-card-hover-bg: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'card_padding', array( 'label' => __( 'Card Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefit' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'icon_circle_size', array( 'label' => __( 'Icon Circle Diameter', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 36, 'max' => 84 ) ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-icon-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'icon_bg_color', array( 'label' => __( 'Icon Circle Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-icon-bg: {{VALUE}};' ) ) );
		$this->add_control( 'icon_border_color', array( 'label' => __( 'Icon Circle Border', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-icon-border: {{VALUE}};' ) ) );
		$this->add_control( 'icon_stroke_color', array( 'label' => __( 'Icon Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-icon-color: {{VALUE}};' ) ) );
		$this->add_control( 'card_title_color', array( 'label' => __( 'Card Title Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-card-title: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'card_title_typography', 'label' => __( 'Card Title Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefit__title' ) );
		$this->add_control( 'card_text_color', array( 'label' => __( 'Card Description Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-card-text: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'card_text_typography', 'label' => __( 'Card Description Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefit__text' ) );
		$this->add_control( 'soon_bg_color', array( 'label' => __( '"Soon" Pill Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-soon-bg: {{VALUE}};' ) ) );
		$this->add_control( 'soon_border_color', array( 'label' => __( '"Soon" Pill Border', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-soon-border: {{VALUE}};' ) ) );
		$this->add_control( 'soon_text_color', array( 'label' => __( '"Soon" Pill Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-soon-color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style_highlight', array( 'label' => __( 'Highlighted Discount Card & Code Badge', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( Group_Control_Background::get_type(), array( 'name' => 'discount_card_background', 'label' => __( 'Highlighted Card Background', 'wsp-elementor-product' ), 'types' => array( 'classic', 'gradient' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefit.lkd-benefit--discount' ) );
		$this->add_control( 'discount_icon_bg', array( 'label' => __( 'Highlighted Icon Circle Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-discount-icon-bg: {{VALUE}};' ) ) );
		$this->add_control( 'discount_icon_border', array( 'label' => __( 'Highlighted Icon Border', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-discount-icon-border: {{VALUE}};' ) ) );
		$this->add_control( 'discount_icon_color', array( 'label' => __( 'Highlighted Icon Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-discount-icon-color: {{VALUE}};' ) ) );
		$this->add_control( 'discount_title_color', array( 'label' => __( 'Highlighted Title Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-discount-title: {{VALUE}};' ) ) );
		$this->add_control( 'discount_text_color', array( 'label' => __( 'Highlighted Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-discount-text: {{VALUE}};' ) ) );
		$this->add_control( 'code_bg_color', array( 'label' => __( 'Promo Code Pill Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'separator' => 'before', 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-code-bg: {{VALUE}};' ) ) );
		$this->add_control( 'code_border_color', array( 'label' => __( 'Promo Code Pill Border', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-code-border: {{VALUE}};' ) ) );
		$this->add_control( 'code_text_color', array( 'label' => __( 'Promo Code Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-code-color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'code_typography', 'label' => __( 'Promo Code Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefit__code' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style_cta', array( 'label' => __( 'Footer CTA Button', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'cta_bg_color', array( 'label' => __( 'Button Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-btn-bg: {{VALUE}};' ) ) );
		$this->add_control( 'cta_hover_bg_color', array( 'label' => __( 'Button Hover Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-btn-hover-bg: {{VALUE}};' ) ) );
		$this->add_control( 'cta_text_color', array( 'label' => __( 'Button Text & Arrow Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-btn-color: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'cta_radius', array( 'label' => __( 'Button Corner Radius', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 999 ) ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits' => '--lkd-btn-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'cta_padding', array( 'label' => __( 'Button Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'cta_typography', 'label' => __( 'Button Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__button' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'cta_border', 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__button' ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'cta_shadow', 'selector' => '{{WRAPPER}} .wsp-benefits-widget.lkd-benefits .lkd-benefits__button' ) );
		$this->end_controls_section();
	}

	protected function render(): void {
		if ( class_exists( Admin_Hub::class ) && ! Admin_Hub::is_widget_enabled( 'wsp_store_benefits' ) ) {
			return;
		}
		$s = $this->get_settings_for_display();
		$s = is_array( $s ) ? $s : array();
		Store_Benefits::render_markup( $s, 'wsp-benefits-' . sanitize_html_class( (string) $this->get_id() ) );
	}
}
