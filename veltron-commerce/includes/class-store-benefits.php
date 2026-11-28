<?php
/**
 * Store Benefits Showcase Runtime, Multilingual Copy, Smart URL Engine & Shortcodes.
 *
 * Powers the `wsp_store_benefits` Elementor widget as well as [veltron_benefits] / [lkd_benefits]
 * shortcodes with zero hard dependency on Elementor during regular frontend/shortcode loads.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Store_Benefits {

	/**
	 * Request-level URL resolution cache.
	 *
	 * @var array<string, string>
	 */
	private static $url_cache = array();

	/**
	 * Bootstrap shortcodes and smart asset registration/preloading.
	 */
	public static function init(): void {
		add_shortcode( 'veltron_benefits', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'lkd_benefits', array( __CLASS__, 'render_shortcode' ) );

		add_action( 'init', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_preload_assets' ), 25 );
	}

	/**
	 * Register dedicated lightweight stylesheet with filemtime() cache-busting.
	 */
	public static function register_assets(): void {
		$css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-benefits.css';
		$css_ver  = file_exists( $css_path ) ? WSP_VERSION . '.' . (string) filemtime( $css_path ) : WSP_VERSION;

		if ( ! wp_style_is( 'wsp-benefits', 'registered' ) ) {
			wp_register_style(
				'wsp-benefits',
				WSP_PLUGIN_URL . 'assets/css/wsp-benefits.css',
				array(),
				$css_ver
			);
		}
	}

	/**
	 * Preload benefits CSS early in <head> when the page uses the widget or shortcode.
	 */
	public static function maybe_preload_assets(): void {
		if ( ! Admin_Hub::is_widget_enabled( 'wsp_store_benefits' ) ) {
			return;
		}
		self::register_assets();

		if ( Plugin::is_elementor_editor() ) {
			wp_enqueue_style( 'wsp-benefits' );
			return;
		}

		$qid = get_queried_object_id();
		if ( $qid > 0 ) {
			$el_data = get_post_meta( $qid, '_elementor_data', true );
			if ( is_string( $el_data ) && false !== strpos( $el_data, 'wsp_store_benefits' ) ) {
				wp_enqueue_style( 'wsp-benefits' );
				return;
			}
			$content = (string) get_post_field( 'post_content', $qid );
			if ( '' !== $content && ( false !== strpos( $content, '[veltron_benefits' ) || false !== strpos( $content, '[lkd_benefits' ) ) ) {
				wp_enqueue_style( 'wsp-benefits' );
			}
		}
	}

	/**
	 * Built-in multilingual copy dictionary (no legacy brand token inside gettext calls).
	 *
	 * @param string $lang  2-letter language slug.
	 * @param string $brand Store brand name (falls back to current WordPress site title).
	 * @return array<string, mixed>
	 */
	public static function get_language_pack( string $lang, string $brand = '' ): array {
		$brand = trim( $brand );
		if ( '' === $brand && function_exists( 'get_bloginfo' ) ) {
			$brand = trim( (string) get_bloginfo( 'name' ) );
		}
		if ( '' === $brand ) {
			$brand = __( 'Our Store', 'wsp-elementor-product' );
		}

		$free_ship_amt = '';
		if ( class_exists( __NAMESPACE__ . '\\Environment_Detector' ) && method_exists( Environment_Detector::class, 'get_free_shipping_min_amount' ) ) {
			$free_ship_amt = Environment_Detector::get_free_shipping_min_amount();
		}
		$ship_txt_de = '' !== $free_ship_amt
			? sprintf( 'Ab %s Bestellwert versandkostenfrei.', $free_ship_amt )
			: 'Kostenloser versicherter Versand für qualifizierte Bestellungen.';
		$ship_txt_fr = '' !== $free_ship_amt
			? sprintf( 'Livraison offerte dès %s d’achat.', $free_ship_amt )
			: 'Livraison offerte et suivie sur les commandes éligibles.';
		$ship_txt_en = '' !== $free_ship_amt
			? sprintf( 'Complimentary shipping on orders from %s.', $free_ship_amt )
			: 'Complimentary tracked shipping available on qualifying orders.';
		$ship_txt_fa = '' !== $free_ship_amt
			? sprintf( 'ارسال رایگان برای سفارش‌های بالای %s.', $free_ship_amt )
			: 'ارسال رایگان و پیگیری‌شده برای سفارش‌های واجد شرایط.';
		$ship_txt_ar = '' !== $free_ship_amt
			? sprintf( 'شحن مجاني للطلبات التي تتجاوز %s.', $free_ship_amt )
			: 'شحن مجاني متاح للطلبات المؤهلة.';
		$ship_txt_es = '' !== $free_ship_amt
			? sprintf( 'Envío gratuito en pedidos desde %s.', $free_ship_amt )
			: 'Envío gratuito disponible en pedidos seleccionados.';
		$ship_txt_it = '' !== $free_ship_amt
			? sprintf( 'Spedizione gratuita per ordini a partire da %s.', $free_ship_amt )
			: 'Spedizione gratuita disponibile sugli ordini idonei.';
		$ship_txt_nl = '' !== $free_ship_amt
			? sprintf( 'Gratis verzending bij bestellingen vanaf %s.', $free_ship_amt )
			: 'Gratis verzekerde verzending beschikbaar op kwalificerende bestellingen.';
		$ship_txt_tr = '' !== $free_ship_amt
			? sprintf( '%s ve üzeri siparişlerde ücretsiz kargo.', $free_ship_amt )
			: 'Uygun siparişlerde ücretsiz ve takipli kargo imkanı.';

		$packs = array(
			'de' => array(
				'eyebrow'  => sprintf( 'Ihre Vorteile bei %s', $brand ),
				'title'    => 'Mehr entdecken, Mehr genießen',
				'subtitle' => 'Freuen Sie sich auf exklusive Vorteile, besondere Angebote und einen Service, der Ihren Einkauf noch schöner macht.',
				'cta'      => 'Alle Vorteile entdecken',
				'copied'   => 'Kopiert!',
				'cards'    => array(
					'points'   => array(
						'soon'  => 'Demnächst',
						'title' => 'Treuepunkte',
						'text'  => 'Punkte sammeln und sich zukünftig exklusive Vorteile sichern.',
					),
					'discount' => array(
						'soon'  => '',
						'title' => '10% Willkommensrabatt',
						'text'  => 'Als neuer Kunde direkt von Ihrem ersten Einkauf profitieren.',
					),
					'referral' => array(
						'soon'  => 'Demnächst',
						'title' => 'Freunde einladen',
						'text'  => 'Freunde empfehlen und zukünftig exklusive Prämien erhalten.',
					),
					'shipping' => array(
						'soon'  => '',
						'title' => 'Kostenloser Versand',
						'text'  => $ship_txt_de,
					),
				),
			),
			'fr' => array(
				'eyebrow'  => sprintf( 'Vos avantages chez %s', $brand ),
				'title'    => 'Découvrez plus, profitez plus',
				'subtitle' => 'Profitez d’avantages exclusifs, d’offres spéciales et d’un service qui rend vos achats encore plus agréables.',
				'cta'      => 'Découvrir tous les avantages',
				'copied'   => 'Copié !',
				'cards'    => array(
					'points'   => array(
						'soon'  => 'Bientôt disponible',
						'title' => 'Points de fidélité',
						'text'  => 'Cumulez des points et profitez prochainement d’avantages exclusifs.',
					),
					'discount' => array(
						'soon'  => '',
						'title' => '10 % de réduction de bienvenue',
						'text'  => 'En tant que nouveau client, profitez-en dès votre premier achat.',
					),
					'referral' => array(
						'soon'  => 'Bientôt disponible',
						'title' => 'Inviter des amis',
						'text'  => 'Recommandez-nous à vos proches et recevez prochainement des récompenses exclusives.',
					),
					'shipping' => array(
						'soon'  => '',
						'title' => 'Livraison gratuite',
						'text'  => $ship_txt_fr,
					),
				),
			),
			'en' => array(
				'eyebrow'  => sprintf( 'Your Benefits at %s', $brand ),
				'title'    => 'Discover more, enjoy more',
				'subtitle' => 'Enjoy exclusive privileges, special offers, and a thoughtful service that makes every purchase even more rewarding.',
				'cta'      => 'Explore all benefits',
				'copied'   => 'Copied!',
				'cards'    => array(
					'points'   => array(
						'soon'  => 'Coming soon',
						'title' => 'Loyalty Points',
						'text'  => 'Collect points with your orders and unlock exclusive member rewards soon.',
					),
					'discount' => array(
						'soon'  => '',
						'title' => '10% Welcome Discount',
						'text'  => 'Enjoy an exclusive welcome privilege right on your very first order.',
					),
					'referral' => array(
						'soon'  => 'Coming soon',
						'title' => 'Invite Friends',
						'text'  => 'Recommend us to friends and earn exclusive referral rewards soon.',
					),
					'shipping' => array(
						'soon'  => '',
						'title' => 'Free Shipping',
						'text'  => $ship_txt_en,
					),
				),
			),
			'fa' => array(
				'eyebrow'  => sprintf( 'مزایای شما در %s', $brand ),
				'title'    => 'بیشتر کشف کنید، بیشتر لذت ببرید',
				'subtitle' => 'از مزایای اختصاصی، پیشنهادهای ویژه و خدماتی بهره‌مند شوید که تجربه خرید شما را دلپذیرتر می‌کند.',
				'cta'      => 'مشاهده همه مزایا',
				'copied'   => 'کپی شد!',
				'cards'    => array(
					'points'   => array(
						'soon'  => 'به‌زودی',
						'title' => 'امتیاز وفاداری',
						'text'  => 'امتیاز جمع‌آوری کنید و به‌زودی از جوایز و مزایای اختصاصی بهره‌مند شوید.',
					),
					'discount' => array(
						'soon'  => '',
						'title' => '۱۰٪ تخفیف خوش‌آمدگویی',
						'text'  => 'به‌عنوان مشتری جدید، همین حالا روی اولین خرید خود از تخفیف ویژه بهره‌مند شوید.',
					),
					'referral' => array(
						'soon'  => 'به‌زودی',
						'title' => 'دعوت از دوستان',
						'text'  => 'ما را به دوستان خود معرفی کنید و به‌زودی پاداش‌های اختصاصی دریافت کنید.',
					),
					'shipping' => array(
						'soon'  => '',
						'title' => 'ارسال رایگان',
						'text'  => $ship_txt_fa,
					),
				),
			),
			'ar' => array(
				'eyebrow'  => sprintf( 'مزاياك لدى %s', $brand ),
				'title'    => 'اكتشف أكثر، استمتع أكثر',
				'subtitle' => 'استمتع بمزايا حصرية وعروض مميزة وخدمة تجعل تجربة تسوقك أكثر تميزاً.',
				'cta'      => 'استكشف جميع المزايا',
				'copied'   => 'تم النسخ!',
				'cards'    => array(
					'points'   => array( 'soon' => 'قريباً', 'title' => 'نقاط الولاء', 'text' => 'اجمع النقاط مع كل طلب واحصل على مكافآت حصرية.' ),
					'discount' => array( 'soon' => '', 'title' => 'خصم ترحيبي 10%', 'text' => 'استمتع بخصم خاص على طلبك الأول مباشرة.' ),
					'referral' => array( 'soon' => 'قريباً', 'title' => 'دعوة الأصدقاء', 'text' => 'شارك متجرنا مع أصدقائك واحصل على مكافآت مميزة.' ),
					'shipping' => array( 'soon' => '', 'title' => 'شحن مجاني', 'text' => $ship_txt_ar ),
				),
			),
			'es' => array(
				'eyebrow'  => sprintf( 'Tus ventajas en %s', $brand ),
				'title'    => 'Descubre más, disfruta más',
				'subtitle' => 'Disfruta de ventajas exclusivas, ofertas especiales y un servicio pensado para cada compra.',
				'cta'      => 'Explorar ventajas',
				'copied'   => '¡Copiado!',
				'cards'    => array(
					'points'   => array( 'soon' => 'Próximamente', 'title' => 'Puntos de fidelidad', 'text' => 'Acumula puntos con tus pedidos y desbloquea ventajas exclusivas.' ),
					'discount' => array( 'soon' => '', 'title' => '10% de bienvenida', 'text' => 'Disfruta de un descuento especial en tu primer pedido.' ),
					'referral' => array( 'soon' => 'Próximamente', 'title' => 'Invitar amigos', 'text' => 'Recomiéndanos y consigue recompensas exclusivas.' ),
					'shipping' => array( 'soon' => '', 'title' => 'Envío gratuito', 'text' => $ship_txt_es ),
				),
			),
			'it' => array(
				'eyebrow'  => sprintf( 'I tuoi vantaggi su %s', $brand ),
				'title'    => 'Scopri di più, vivi di più',
				'subtitle' => 'Approfitta di privilegi esclusivi, offerte speciali e un servizio curato nei dettagli.',
				'cta'      => 'Scopri tutti i vantaggi',
				'copied'   => 'Copiato!',
				'cards'    => array(
					'points'   => array( 'soon' => 'Prossimamente', 'title' => 'Punti fedeltà', 'text' => 'Accumula punti con i tuoi ordini e ottieni premi dedicati.' ),
					'discount' => array( 'soon' => '', 'title' => '10% di benvenuto', 'text' => 'Approfitta subito dello sconto dedicato al tuo primo acquisto.' ),
					'referral' => array( 'soon' => 'Prossimamente', 'title' => 'Invita un amico', 'text' => 'Consiglia il nostro store e ricevi premi esclusivi.' ),
					'shipping' => array( 'soon' => '', 'title' => 'Spedizione gratuita', 'text' => $ship_txt_it ),
				),
			),
			'nl' => array(
				'eyebrow'  => sprintf( 'Jouw voordelen bij %s', $brand ),
				'title'    => 'Ontdek meer, geniet meer',
				'subtitle' => 'Profiteer van exclusieve voordelen, speciale aanbiedingen en persoonlijke service.',
				'cta'      => 'Bekijk alle voordelen',
				'copied'   => 'Gekopieerd!',
				'cards'    => array(
					'points'   => array( 'soon' => 'Binnenkort', 'title' => 'Spaarpunten', 'text' => 'Spaar punten bij elke bestelling voor exclusieve beloningen.' ),
					'discount' => array( 'soon' => '', 'title' => '10% welkomstkorting', 'text' => 'Profiteer direct als nieuwe klant op je eerste aankoop.' ),
					'referral' => array( 'soon' => 'Binnenkort', 'title' => 'Vrienden uitnodigen', 'text' => 'Deel je ervaring en ontvang binnenkort exclusieve beloningen.' ),
					'shipping' => array( 'soon' => '', 'title' => 'Gratis verzending', 'text' => $ship_txt_nl ),
				),
			),
			'tr' => array(
				'eyebrow'  => sprintf( '%s Ayrıcalıklarınız', $brand ),
				'title'    => 'Daha Fazlasını Keşfedin',
				'subtitle' => 'Özel ayrıcalıklar, avantajlı teklifler ve keyifli alışveriş deneyiminin tadını çıkarın.',
				'cta'      => 'Tüm Avantajları Gör',
				'copied'   => 'Kopyalandı!',
				'cards'    => array(
					'points'   => array( 'soon' => 'Yakında', 'title' => 'Sadakat Puanları', 'text' => 'Siparişlerinizden puan kazanın ve özel ödüllerin kilidini açın.' ),
					'discount' => array( 'soon' => '', 'title' => '%10 Hoş Geldin İndirimi', 'text' => 'İlk siparişinizde özel hoş geldin indiriminden hemen yararlanın.' ),
					'referral' => array( 'soon' => 'Yakında', 'title' => 'Arkadaşını Davet Et', 'text' => 'Bizi arkadaşlarınıza önerin, özel ödüller kazanın.' ),
					'shipping' => array( 'soon' => '', 'title' => 'Ücretsiz Kargo', 'text' => $ship_txt_tr ),
				),
			),
		);

		$short = strtolower( substr( $lang, 0, 2 ) );
		return $packs[ $short ] ?? $packs['en'];
	}

	/**
	 * Default 4 benefit cards matching the verified editorial block.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_cards(): array {
		return array(
			array(
				'enabled'         => 'yes',
				'card_preset'     => 'points',
				'highlight_card'  => '',
				'icon_preset'     => 'points',
				'show_soon_badge' => 'yes',
				'promo_code'      => '',
				'link_type'       => 'benefits_anchor',
				'anchor'          => '#lkpd-treueprogramm',
				'custom_title'    => '',
				'custom_text'     => '',
				'custom_soon'     => '',
				'title_de'        => '',
				'text_de'         => '',
				'soon_de'         => '',
				'title_fr'        => '',
				'text_fr'         => '',
				'soon_fr'         => '',
				'title_en'        => '',
				'text_en'         => '',
				'soon_en'         => '',
				'custom_url_de'   => '',
				'custom_url_fr'   => '',
				'custom_url_all'  => '',
			),
			array(
				'enabled'         => 'yes',
				'card_preset'     => 'discount',
				'highlight_card'  => 'yes',
				'icon_preset'     => 'discount',
				'show_soon_badge' => '',
				'promo_code'      => 'FIRST10',
				'link_type'       => 'benefits_anchor',
				'anchor'          => '#lkpd-willkommen',
				'custom_title'    => '',
				'custom_text'     => '',
				'custom_soon'     => '',
				'title_de'        => '',
				'text_de'         => '',
				'soon_de'         => '',
				'title_fr'        => '',
				'text_fr'         => '',
				'soon_fr'         => '',
				'title_en'        => '',
				'text_en'         => '',
				'soon_en'         => '',
				'custom_url_de'   => '',
				'custom_url_fr'   => '',
				'custom_url_all'  => '',
			),
			array(
				'enabled'         => 'yes',
				'card_preset'     => 'referral',
				'highlight_card'  => '',
				'icon_preset'     => 'referral',
				'show_soon_badge' => 'yes',
				'promo_code'      => '',
				'link_type'       => 'benefits_anchor',
				'anchor'          => '#lkpd-freunde',
				'custom_title'    => '',
				'custom_text'     => '',
				'custom_soon'     => '',
				'title_de'        => '',
				'text_de'         => '',
				'soon_de'         => '',
				'title_fr'        => '',
				'text_fr'         => '',
				'soon_fr'         => '',
				'title_en'        => '',
				'text_en'         => '',
				'soon_en'         => '',
				'custom_url_de'   => '',
				'custom_url_fr'   => '',
				'custom_url_all'  => '',
			),
			array(
				'enabled'         => 'yes',
				'card_preset'     => 'shipping',
				'highlight_card'  => '',
				'icon_preset'     => 'shipping',
				'show_soon_badge' => '',
				'promo_code'      => '',
				'link_type'       => 'benefits_anchor',
				'anchor'          => '#lkpd-versand',
				'custom_title'    => '',
				'custom_text'     => '',
				'custom_soon'     => '',
				'title_de'        => '',
				'text_de'         => '',
				'soon_de'         => '',
				'title_fr'        => '',
				'text_fr'         => '',
				'soon_fr'         => '',
				'title_en'        => '',
				'text_en'         => '',
				'soon_en'         => '',
				'custom_url_de'   => '',
				'custom_url_fr'   => '',
				'custom_url_all'  => '',
			),
		);
	}

	/**
	 * Detect active 2-letter language accurately across Polylang frontend, Elementor preview iframe, and Elementor AJAX.
	 *
	 * @param array<string, mixed> $settings Widget/shortcode settings.
	 */
	public static function detect_active_language( array $settings = array() ): string {
		$raw_mode = isset( $settings['language_mode'] ) ? sanitize_key( (string) $settings['language_mode'] ) : 'auto';
		if ( '' !== $raw_mode && 'auto' !== $raw_mode ) {
			return strtolower( substr( $raw_mode, 0, 2 ) );
		}

		// 1. Inside Elementor editor / preview / AJAX re-render: inspect edited post language first so Persian wp-admin never masks DE/FR pages.
		$post_candidates = array();
		if ( function_exists( 'get_the_ID' ) ) {
			$tid = (int) get_the_ID();
			if ( $tid > 0 ) {
				$post_candidates[] = $tid;
			}
		}
		if ( function_exists( 'get_queried_object_id' ) ) {
			$qid = (int) get_queried_object_id();
			if ( $qid > 0 ) {
				$post_candidates[] = $qid;
			}
		}
		foreach ( array( 'editor_post_id', 'post_id', 'post', 'elementor-preview' ) as $rk ) {
			if ( ! empty( $_REQUEST[ $rk ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$rv = absint( $_REQUEST[ $rk ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( $rv > 0 ) {
					$post_candidates[] = $rv;
				}
			}
		}

		$is_el_ctx = ( wp_doing_ajax() && ! empty( $_REQUEST['action'] ) && false !== strpos( sanitize_key( (string) $_REQUEST['action'] ), 'elementor' ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ! empty( $_GET['elementor-preview'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| ( is_admin() && isset( $_GET['action'] ) && 'elementor' === sanitize_key( (string) $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $is_el_ctx || ! is_admin() ) {
			foreach ( array_unique( $post_candidates ) as $pid ) {
				if ( function_exists( 'pll_get_post_language' ) ) {
					$pl = pll_get_post_language( $pid, 'slug' );
					if ( is_string( $pl ) && '' !== $pl ) {
						return strtolower( substr( $pl, 0, 2 ) );
					}
				}
				if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
					$wpml = apply_filters( 'wpml_post_language_details', null, $pid );
					if ( is_array( $wpml ) && ! empty( $wpml['language_code'] ) ) {
						return strtolower( substr( (string) $wpml['language_code'], 0, 2 ) );
					}
				}
			}
		}

		// 2. Frontend / Polylang runtime language.
		if ( class_exists( Polylang_Compat::class ) && ( ! is_admin() || wp_doing_ajax() ) ) {
			$c = Polylang_Compat::current_lang();
			if ( '' !== $c && 'en' !== $c ) {
				return strtolower( substr( $c, 0, 2 ) );
			}
		}

		if ( function_exists( 'pll_current_language' ) && ! is_admin() ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( is_string( $pll_slug ) && '' !== $pll_slug ) {
				return strtolower( substr( $pll_slug, 0, 2 ) );
			}
		}

		// 3. Explicit URL prefix check (/fr/..., /de/..., /en/..., /fa/...) across request & referer.
		foreach ( array( 'REQUEST_URI', 'HTTP_REFERER' ) as $srv ) {
			if ( empty( $_SERVER[ $srv ] ) ) {
				continue;
			}
			$raw_u = (string) wp_unslash( $_SERVER[ $srv ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$path  = (string) wp_parse_url( $raw_u, PHP_URL_PATH );
			if ( preg_match( '#^/(de|fr|en|fa)(?:/|$)#i', $path, $m ) ) {
				return strtolower( $m[1] );
			}
		}

		// 4. Slug heuristic when Polylang is disabled or unconfigured.
		foreach ( array_unique( $post_candidates ) as $pid ) {
			$slug = strtolower( (string) get_post_field( 'post_name', $pid ) );
			if ( preg_match( '#(?:accueil|avantages|paiement|boutique|fr\b)#', $slug ) ) {
				return 'fr';
			}
			if ( preg_match( '#(?:startseite|vorteile|zahlung|schmuck|de\b)#', $slug ) ) {
				return 'de';
			}
		}

		$loc   = function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale();
		$short = strtolower( substr( $loc, 0, 2 ) );
		return '' !== $short ? $short : 'en';
	}

	/**
	 * Build site root base URL cleanly without duplicate /de/de/ or /fr/fr/ segments.
	 */
	private static function build_site_root_base(): string {
		$home  = home_url( '/' );
		$parts = wp_parse_url( $home );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return trailingslashit( $home );
		}
		$scheme = ! empty( $parts['scheme'] ) ? $parts['scheme'] : ( is_ssl() ? 'https' : 'http' );
		$port   = ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? '/' . ltrim( (string) $parts['path'], '/' ) : '/';
		$path   = (string) preg_replace( '#/(?:de|fr|en|fa)/?$#i', '/', $path );
		return $scheme . '://' . $parts['host'] . $port . trailingslashit( $path );
	}

	/**
	 * Resolve language-specific root home URL safely (Polylang aware).
	 */
	private static function build_lang_home_url( string $lang ): string {
		$short = strtolower( substr( $lang, 0, 2 ) );
		if ( function_exists( 'pll_home_url' ) && function_exists( 'pll_languages_list' ) ) {
			$langs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $langs ) ) {
				foreach ( $langs as $s ) {
					if ( strtolower( substr( (string) $s, 0, 2 ) ) === $short ) {
						$u = (string) pll_home_url( (string) $s );
						if ( '' !== $u ) {
							return trailingslashit( $u );
						}
					}
				}
			}
		}
		return self::build_site_root_base() . $short . '/';
	}

	/**
	 * Translate a WordPress page ID into $lang when Polylang or WPML is available.
	 */
	private static function translate_page_id( int $page_id, string $lang ): int {
		if ( $page_id <= 0 ) {
			return 0;
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$tr = apply_filters( 'wpml_object_id', $page_id, 'page', false, $lang );
			if ( $tr ) {
				return (int) $tr;
			}
		}
		if ( function_exists( 'pll_get_post' ) ) {
			$tr = pll_get_post( $page_id, $lang );
			if ( $tr ) {
				return (int) $tr;
			}
		}
		return 0;
	}

	/**
	 * Auto-discover verified WordPress page permalink or fallback language URL for benefits / shipping.
	 *
	 * @param string $lang 2-letter active language.
	 * @param string $kind 'benefits' | 'shipping'.
	 */
	public static function discover_page_url( string $lang, string $kind = 'benefits' ): string {
		$short     = strtolower( substr( $lang, 0, 2 ) ) ?: 'en';
		$cache_key = $kind . ':' . $short;
		if ( isset( self::$url_cache[ $cache_key ] ) ) {
			return self::$url_cache[ $cache_key ];
		}

		$slug_groups = 'shipping' === $kind
			? array(
				'fr'      => array( 'paiement-et-envoi', 'zahlung-und-versand', 'shipping-and-payment', 'livraison' ),
				'de'      => array( 'zahlung-und-versand', 'paiement-et-envoi', 'shipping-and-payment', 'versand' ),
				'en'      => array( 'shipping-and-payment', 'payment-and-shipping', 'zahlung-und-versand', 'paiement-et-envoi' ),
				'default' => array( 'shipping-and-payment', 'zahlung-und-versand', 'paiement-et-envoi' ),
			)
			: array(
				'fr'      => array( 'avantages-exclusifs', 'exklusive-vorteile', 'exclusive-benefits', 'avantages' ),
				'de'      => array( 'exklusive-vorteile', 'avantages-exclusifs', 'exclusive-benefits', 'vorteile' ),
				'en'      => array( 'exclusive-benefits', 'benefits', 'exklusive-vorteile', 'avantages-exclusifs' ),
				'default' => array( 'exclusive-benefits', 'benefits', 'exklusive-vorteile', 'avantages-exclusifs' ),
			);

		$candidates = $slug_groups[ $short ] ?? $slug_groups['default'];

		// 1. Live WordPress page lookup + Polylang/WPML translation lookup.
		if ( function_exists( 'get_page_by_path' ) ) {
			foreach ( $candidates as $slug ) {
				$page = get_page_by_path( $slug, OBJECT, 'page' );
				if ( ! ( $page instanceof \WP_Post ) || 'publish' !== $page->post_status ) {
					continue;
				}
				$tr_id = self::translate_page_id( (int) $page->ID, $short );
				if ( $tr_id > 0 && 'publish' === get_post_status( $tr_id ) ) {
					$perm = get_permalink( $tr_id );
					if ( is_string( $perm ) && '' !== $perm ) {
						return self::$url_cache[ $cache_key ] = trailingslashit( $perm );
					}
				}
				if ( function_exists( 'pll_get_post_language' ) ) {
					$pl = pll_get_post_language( (int) $page->ID, 'slug' );
					if ( is_string( $pl ) && strtolower( substr( $pl, 0, 2 ) ) === $short ) {
						$perm = get_permalink( $page->ID );
						if ( is_string( $perm ) && '' !== $perm ) {
							return self::$url_cache[ $cache_key ] = trailingslashit( $perm );
						}
					}
				} elseif ( ! defined( 'ICL_SITEPRESS_VERSION' ) && $slug === $candidates[0] ) {
					$perm = get_permalink( $page->ID );
					if ( is_string( $perm ) && '' !== $perm ) {
						return self::$url_cache[ $cache_key ] = trailingslashit( $perm );
					}
				}
			}
		}

		// 2. Portable fallback: try WooCommerce My Account / Shop / active language home URL (never emit blind 404 slugs).
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$shop_url = (string) wc_get_page_permalink( 'shop' );
			if ( '' !== $shop_url && '#' !== $shop_url ) {
				return self::$url_cache[ $cache_key ] = $shop_url;
			}
		}
		return self::$url_cache[ $cache_key ] = trailingslashit( home_url( '/' ) );
	}

	/**
	 * Auto-translate internal custom URLs (including slug translation + #fragment preservation).
	 */
	public static function translate_url_preserving_fragment( string $raw_url, string $lang, bool $allow_rewrite = true ): string {
		$raw_url = trim( $raw_url );
		if ( '' === $raw_url ) {
			return '';
		}
		if ( ! $allow_rewrite ) {
			return $raw_url;
		}

		$parts    = wp_parse_url( $raw_url );
		$fragment = ( is_array( $parts ) && isset( $parts['fragment'] ) && '' !== $parts['fragment'] ) ? '#' . $parts['fragment'] : '';
		$host     = ( is_array( $parts ) && ! empty( $parts['host'] ) ) ? strtolower( (string) $parts['host'] ) : '';
		$site_h   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$is_local = ( '' === $host || $host === $site_h );

		if ( ! $is_local ) {
			return $raw_url;
		}

		$clean_base = $fragment ? substr( $raw_url, 0, -strlen( $fragment ) ) : $raw_url;
		if ( function_exists( 'url_to_postid' ) && '' !== $clean_base ) {
			$pid = (int) url_to_postid( $clean_base );
			if ( $pid > 0 ) {
				$tr_id = self::translate_page_id( $pid, $lang );
				if ( $tr_id > 0 && 'publish' === get_post_status( $tr_id ) ) {
					$perm = get_permalink( $tr_id );
					if ( is_string( $perm ) && '' !== $perm ) {
						return trailingslashit( $perm ) . $fragment;
					}
				}
			}
		}

		// Verified fallback slug translation if url_to_postid didn't match.
		$path = ( is_array( $parts ) && ! empty( $parts['path'] ) ) ? strtolower( (string) $parts['path'] ) : '';
		if ( false !== strpos( $path, 'exklusive-vorteile' ) || false !== strpos( $path, 'avantages-exclusifs' ) ) {
			return self::discover_page_url( $lang, 'benefits' ) . $fragment;
		}
		if ( false !== strpos( $path, 'zahlung-und-versand' ) || false !== strpos( $path, 'paiement-et-envoi' ) ) {
			return self::discover_page_url( $lang, 'shipping' ) . $fragment;
		}

		return $raw_url;
	}

	/**
	 * Resolve base benefits URL for current widget settings and language.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param string               $lang     2-letter language slug.
	 */
	public static function resolve_benefits_base_url( array $settings, string $lang ): string {
		$mode         = (string) ( $settings['link_mode'] ?? 'auto' );
		$auto_tr_urls = ! isset( $settings['smart_translate_custom_urls'] ) || 'yes' === $settings['smart_translate_custom_urls'];

		if ( 'page' === $mode && ! empty( $settings['target_page_id'] ) ) {
			$pid   = absint( $settings['target_page_id'] );
			$tr_id = self::translate_page_id( $pid, $lang );
			$use   = $tr_id > 0 ? $tr_id : $pid;
			if ( $use > 0 ) {
				$perm = get_permalink( $use );
				if ( is_string( $perm ) && '' !== $perm ) {
					return trailingslashit( $perm );
				}
			}
		}

		if ( 'custom' === $mode ) {
			$lang_key = 'custom_base_url_' . $lang;
			if ( ! empty( $settings[ $lang_key ] ) ) {
				return trailingslashit( trim( (string) $settings[ $lang_key ] ) );
			}
			if ( ! empty( $settings['custom_base_url_fallback'] ) ) {
				$u = self::translate_url_preserving_fragment( (string) $settings['custom_base_url_fallback'], $lang, $auto_tr_urls );
				return '' !== $u ? trailingslashit( $u ) : self::discover_page_url( $lang, 'benefits' );
			}
		}

		return self::discover_page_url( $lang, 'benefits' );
	}

	/**
	 * Resolve a text field across: (1) active-lang setting, (2) universal setting (+pll__), (3) built-in multilingual default.
	 */
	private static function pick_text( string $lang_val, string $universal_val, string $builtin_default ): string {
		if ( '' !== trim( $lang_val ) ) {
			return trim( $lang_val );
		}
		if ( '' !== trim( $universal_val ) ) {
			$raw = trim( $universal_val );
			return function_exists( 'pll__' ) ? (string) pll__( $raw ) : $raw;
		}
		return $builtin_default;
	}

	/**
	 * Join a base page URL cleanly with an anchor hash (#lkpd-...).
	 */
	private static function join_url_anchor( string $base_url, string $anchor ): string {
		$anchor = trim( $anchor );
		if ( '' === $anchor ) {
			return $base_url;
		}
		if ( '#' !== $anchor[0] ) {
			$anchor = '#' . ltrim( $anchor, '#' );
		}
		$hash_pos     = strpos( $base_url, '#' );
		$base_no_hash = false !== $hash_pos ? substr( $base_url, 0, $hash_pos ) : $base_url;
		if ( false === strpos( $base_no_hash, '?' ) ) {
			$base_no_hash = trailingslashit( $base_no_hash );
		}
		return $base_no_hash . $anchor;
	}

	/**
	 * Render inline crisp SVG icon matching the exact user specification.
	 *
	 * @param array<string, mixed> $card Card repeater item.
	 */
	private static function render_card_icon( array $card ): void {
		$preset = sanitize_key( (string) ( $card['icon_preset'] ?? 'points' ) );

		if ( 'custom_icon' === $preset && ! empty( $card['custom_icon']['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			\Elementor\Icons_Manager::render_icon( $card['custom_icon'], array( 'aria-hidden' => 'true' ) );
			return;
		}

		switch ( $preset ) {
			case 'discount':
				echo '<svg viewBox="0 0 24 24" fill="none"><path d="M20.5 13.5 13.5 20.5a2.1 2.1 0 0 1-3 0L3.5 13.5V3.5h10l7 7a2.1 2.1 0 0 1 0 3Z"></path><circle cx="7.5" cy="7.5" r="1.2"></circle></svg>';
				break;

			case 'referral':
				echo '<svg viewBox="0 0 24 24" fill="none"><circle cx="8" cy="7" r="3.5"></circle><path d="M2.5 20a5.5 5.5 0 0 1 11 0"></path><path d="M16 11.5a3 3 0 1 0 0-6"></path><path d="M15.5 15.5a5 5 0 0 1 6 4.5"></path></svg>';
				break;

			case 'shipping':
				echo '<svg viewBox="0 0 24 24" fill="none"><rect x="1.5" y="4" width="13" height="11" rx="1"></rect><path d="M14.5 8h4l4 4v3h-8V8Z"></path><circle cx="5.5" cy="18" r="2"></circle><circle cx="18.5" cy="18" r="2"></circle><path d="M7.5 18h9"></path></svg>';
				break;

			case 'gift':
				echo '<svg viewBox="0 0 24 24" fill="none"><rect x="3" y="8" width="18" height="4" rx="1"></rect><path d="M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8"></path><path d="M12 8v13"></path><path d="M12 8H8.5a2.5 2.5 0 1 1 0-5C11 3 12 8 12 8Z"></path><path d="M12 8h3.5a2.5 2.5 0 1 0 0-5C13 3 12 8 12 8Z"></path></svg>';
				break;

			case 'shield':
				echo '<svg viewBox="0 0 24 24" fill="none"><path d="M12 3l7 3v5.5c0 4.5-3 8.3-7 9.5-4-1.2-7-5-7-9.5V6l7-3Z"></path><path d="m9 12 2 2 4-4"></path></svg>';
				break;

			case 'sparkle':
				echo '<svg viewBox="0 0 24 24" fill="none"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2L12 3Z"></path></svg>';
				break;

			case 'points':
			default:
				echo '<svg viewBox="0 0 24 24" fill="none"><ellipse cx="12" cy="5" rx="8.5" ry="3"></ellipse><path d="M3.5 5v7c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3V5"></path><path d="M3.5 12v7c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3v-7"></path></svg>';
				break;
		}
	}

	/**
	 * Render benefits HTML cleanly (shared by Elementor widget & shortcodes).
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @param string               $uid      Unique element ID.
	 */
	public static function render_markup( array $settings, string $uid = '' ): void {
		self::register_assets();
		wp_enqueue_style( 'wsp-benefits' );

		$lang   = self::detect_active_language( $settings );
		$brand  = isset( $settings['brand_name'] ) ? (string) $settings['brand_name'] : '';
		$pack   = self::get_language_pack( $lang, $brand );
		$is_rtl = in_array( $lang, array( 'fa', 'ar', 'he', 'ur' ), true ) || ( function_exists( 'is_rtl' ) && is_rtl() && 'fa' === $lang );
		$dir    = $is_rtl ? 'rtl' : 'ltr';

		$base_benefits_url = self::resolve_benefits_base_url( $settings, $lang );
		$auto_tr_urls      = ! isset( $settings['smart_translate_custom_urls'] ) || 'yes' === $settings['smart_translate_custom_urls'];
		$new_tab           = ! empty( $settings['open_new_tab'] ) && 'yes' === $settings['open_new_tab'];
		$target_attr       = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';

		// Resolve header & footer strings.
		$eyebrow = self::pick_text(
			(string) ( $settings[ $lang . '_eyebrow' ] ?? '' ),
			(string) ( $settings['custom_eyebrow'] ?? '' ),
			(string) $pack['eyebrow']
		);
		$title = self::pick_text(
			(string) ( $settings[ $lang . '_title' ] ?? '' ),
			(string) ( $settings['custom_title'] ?? '' ),
			(string) $pack['title']
		);
		$subtitle = self::pick_text(
			(string) ( $settings[ $lang . '_subtitle' ] ?? '' ),
			(string) ( $settings['custom_subtitle'] ?? '' ),
			(string) $pack['subtitle']
		);
		$cta_label = self::pick_text(
			(string) ( $settings[ $lang . '_cta_text' ] ?? '' ),
			(string) ( $settings['custom_cta_text'] ?? '' ),
			(string) $pack['cta']
		);

		$cta_url = ! empty( $settings['cta_custom_url'] )
			? self::translate_url_preserving_fragment( (string) $settings['cta_custom_url'], $lang, $auto_tr_urls )
			: $base_benefits_url;

		$title_tag = in_array( (string) ( $settings['title_tag'] ?? 'h2' ), array( 'h1', 'h2', 'h3', 'h4', 'div' ), true )
			? (string) $settings['title_tag']
			: 'h2';
		$card_tag  = in_array( (string) ( $settings['card_title_tag'] ?? 'h3' ), array( 'h2', 'h3', 'h4', 'div' ), true )
			? (string) $settings['card_title_tag']
			: 'h3';

		$show_header = ! isset( $settings['show_header'] ) || 'yes' === $settings['show_header'];
		$show_footer = ! isset( $settings['show_footer'] ) || 'yes' === $settings['show_footer'];
		$rules_cls   = ( ! isset( $settings['show_eyebrow_rules'] ) || 'yes' === $settings['show_eyebrow_rules'] ) ? 'lkd-rules-on' : 'lkd-rules-off';
		$align       = sanitize_key( (string) ( $settings['header_align'] ?? 'center' ) );
		$align_cls   = 'lkd-align-' . ( in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'center' );
		$pal_raw     = sanitize_key( (string) ( $settings['palette_preset'] ?? 'site_charcoal_ivory' ) );
		$pal_cls     = 'lkd-palette-' . ( in_array( $pal_raw, array( 'site_charcoal_ivory', 'ivory_silver_soft', 'obsidian_atelier', 'espresso_gold' ), true ) ? $pal_raw : 'site_charcoal_ivory' );
		$frame_raw   = sanitize_key( (string) ( $settings['frame_style'] ?? 'card' ) );
		$frame_cls   = 'lkd-frame-' . ( in_array( $frame_raw, array( 'card', 'band' ), true ) ? $frame_raw : 'card' );
		$show_arrow  = ! isset( $settings['show_cta_arrow'] ) || 'yes' === $settings['show_cta_arrow'];

		$cards           = isset( $settings['cards'] ) && is_array( $settings['cards'] ) ? $settings['cards'] : self::get_default_cards();
		$has_copy_script = false;
		$uid_attr        = '' !== $uid ? ' id="' . esc_attr( $uid ) . '"' : '';
		?>
		<div<?php echo $uid_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="wsp-benefits-widget lkd-benefits <?php echo esc_attr( $pal_cls . ' ' . $frame_cls . ' ' . $rules_cls . ' ' . $align_cls ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
			<?php if ( $show_header ) : ?>
				<div class="lkd-benefits__header">
					<?php if ( '' !== $eyebrow ) : ?>
						<div class="lkd-benefits__eyebrow"><?php echo esc_html( $eyebrow ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $title ) : ?>
						<<?php echo esc_html( $title_tag ); ?> class="lkd-benefits__title"><?php echo esc_html( $title ); ?></<?php echo esc_html( $title_tag ); ?>>
					<?php endif; ?>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="lkd-benefits__subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="lkd-benefits__grid">
				<?php
				foreach ( $cards as $card ) :
					if ( ! is_array( $card ) || ( isset( $card['enabled'] ) && '' === $card['enabled'] ) ) {
						continue;
					}
					$preset     = sanitize_key( (string) ( $card['card_preset'] ?? 'custom' ) );
					$card_pack  = $pack['cards'][ $preset ] ?? array( 'soon' => '', 'title' => '', 'text' => '' );
					$is_hl      = ! empty( $card['highlight_card'] ) && 'yes' === $card['highlight_card'];
					$show_soon  = ! empty( $card['show_soon_badge'] ) && 'yes' === $card['show_soon_badge'];
					$promo_code = trim( (string) ( $card['promo_code'] ?? '' ) );
					$can_copy   = '' !== $promo_code && ! empty( $card['copy_code_on_click'] ) && 'yes' === $card['copy_code_on_click'];
					if ( $can_copy ) {
						$has_copy_script = true;
					}

					$c_title = self::pick_text(
						(string) ( $card[ 'title_' . $lang ] ?? '' ),
						(string) ( $card['custom_title'] ?? '' ),
						(string) ( $card_pack['title'] ?? '' )
					);
					$c_text  = self::pick_text(
						(string) ( $card[ 'text_' . $lang ] ?? '' ),
						(string) ( $card['custom_text'] ?? '' ),
						(string) ( $card_pack['text'] ?? '' )
					);
					$c_soon  = $show_soon
						? self::pick_text(
							(string) ( $card[ 'soon_' . $lang ] ?? '' ),
							(string) ( $card['custom_soon'] ?? '' ),
							(string) ( $card_pack['soon'] ?: ( 'fr' === $lang ? 'Bientôt disponible' : ( 'de' === $lang ? 'Demnächst' : 'Coming soon' ) ) )
						)
						: '';

					// Card destination URL resolution.
					$link_type = (string) ( $card['link_type'] ?? 'benefits_anchor' );
					$card_url  = '';
					if ( 'none' !== $link_type ) {
						if ( 'shipping_page' === $link_type ) {
							$card_url = self::discover_page_url( $lang, 'shipping' );
						} elseif ( 'custom' === $link_type ) {
							$l_url = (string) ( $card[ 'custom_url_' . $lang ] ?? '' );
							if ( '' !== trim( $l_url ) ) {
								$card_url = trim( $l_url );
							} elseif ( ! empty( $card['custom_url_all'] ) ) {
								$card_url = self::translate_url_preserving_fragment( (string) $card['custom_url_all'], $lang, $auto_tr_urls );
							}
						} else {
							$default_anchors = array(
								'points'   => '#lkpd-treueprogramm',
								'discount' => '#lkpd-willkommen',
								'referral' => '#lkpd-freunde',
								'shipping' => '#lkpd-versand',
							);
							$anchor   = ! empty( $card['anchor'] ) ? (string) $card['anchor'] : ( $default_anchors[ $preset ] ?? '' );
							$card_url = self::join_url_anchor( $base_benefits_url, $anchor );
						}
					}

					$card_cls  = 'lkd-benefit' . ( $is_hl ? ' lkd-benefit--discount' : '' );
					$tag_open  = '' !== $card_url
						? '<a class="' . esc_attr( $card_cls ) . '" href="' . esc_url( $card_url ) . '"' . $target_attr . '>'
						: '<div class="' . esc_attr( $card_cls ) . '">';
					$tag_close = '' !== $card_url ? '</a>' : '</div>';

					echo $tag_open; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					if ( '' !== $c_soon ) :
						?>
						<span class="lkd-benefit__soon"><?php echo esc_html( $c_soon ); ?></span>
					<?php endif; ?>
					<span class="lkd-benefit__icon" aria-hidden="true"><?php self::render_card_icon( $card ); ?></span>
					<?php if ( '' !== $c_title ) : ?>
						<<?php echo esc_html( $card_tag ); ?> class="lkd-benefit__title"><?php echo esc_html( $c_title ); ?></<?php echo esc_html( $card_tag ); ?>>
					<?php endif; ?>
					<?php if ( '' !== $c_text ) : ?>
						<p class="lkd-benefit__text"><?php echo esc_html( $c_text ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $promo_code ) : ?>
						<span class="lkd-benefit__code"<?php echo $can_copy ? ' data-wsp-copy-code="' . esc_attr( $promo_code ) . '" data-wsp-copied-label="' . esc_attr( (string) $pack['copied'] ) . '" role="button" tabindex="0"' : ''; ?>><?php echo esc_html( $promo_code ); ?></span>
					<?php endif; ?>
					<?php
					echo $tag_close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				endforeach;
				?>
			</div>

			<?php if ( $show_footer && '' !== $cta_label ) : ?>
				<div class="lkd-benefits__footer">
					<a class="lkd-benefits__button" href="<?php echo esc_url( $cta_url ); ?>"<?php echo $target_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<span><?php echo esc_html( $cta_label ); ?></span>
						<?php if ( $show_arrow ) : ?>
							<svg viewBox="0 0 24 24" aria-hidden="true">
								<path d="M5 12h14M13 5l7 7-7 7"/>
							</svg>
						<?php endif; ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $has_copy_script ) : ?>
			<script>
			(function(){
				if (window.__wspBenefitsCopyInit) return;
				window.__wspBenefitsCopyInit = true;
				function handleCopyBadge(badge) {
					var code = badge.getAttribute('data-wsp-copy-code') || badge.textContent;
					var done = badge.getAttribute('data-wsp-copied-label') || 'Copied!';
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(code).catch(function(){});
					}
					badge.classList.add('is-copied');
					badge.textContent = done;
					setTimeout(function() {
						badge.classList.remove('is-copied');
						badge.textContent = code;
					}, 1600);
				}
				document.addEventListener('click', function(ev) {
					var badge = ev.target && ev.target.closest ? ev.target.closest('.lkd-benefit__code[data-wsp-copy-code]') : null;
					if (!badge) return;
					ev.preventDefault();
					ev.stopPropagation();
					handleCopyBadge(badge);
				});
				document.addEventListener('keydown', function(ev) {
					if (ev.key !== 'Enter' && ev.key !== ' ') return;
					var badge = ev.target && ev.target.closest ? ev.target.closest('.lkd-benefit__code[data-wsp-copy-code]') : null;
					if (!badge) return;
					ev.preventDefault();
					ev.stopPropagation();
					handleCopyBadge(badge);
				});
			})();
			</script>
		<?php endif; ?>
		<?php
	}

	/**
	 * WordPress shortcode callback: [veltron_benefits] / [lkd_benefits].
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public static function render_shortcode( $atts = array() ): string {
		if ( ! Admin_Hub::is_widget_enabled( 'wsp_store_benefits' ) ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'lang'    => 'auto',
				'brand'   => '',
				'palette' => 'site_charcoal_ivory',
				'frame'   => 'card',
			),
			is_array( $atts ) ? $atts : array(),
			'veltron_benefits'
		);
		ob_start();
		self::render_markup(
			array(
				'language_mode'  => sanitize_key( (string) $atts['lang'] ) ?: 'auto',
				'brand_name'     => sanitize_text_field( (string) $atts['brand'] ),
				'palette_preset' => sanitize_key( (string) $atts['palette'] ) ?: 'site_charcoal_ivory',
				'frame_style'    => sanitize_key( (string) $atts['frame'] ) ?: 'card',
				'cards'          => self::get_default_cards(),
			),
			'wsp-benefits-sc-' . wp_rand( 100, 9999 )
		);
		return (string) ob_get_clean();
	}
}
