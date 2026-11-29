<?php
/**
 * Veltron AI Shopping Concierge.
 *
 * A conversational product advisor that:
 *  - answers in the shopper's language (detected from their message + store locale),
 *  - understands budgets, occasions, colours, materials, scent families and seasons,
 *  - returns REAL WooCommerce product cards (image, price, stock, add-to-cart)
 *    rendered directly inside the chat bubble,
 *  - can look up an order status when the shopper gives an order number + email,
 *  - hands the conversation over to a human agent in the Live Chat Desk,
 *  - runs on the external provider when configured, and on the internal semantic
 *    engine otherwise (with automatic failover).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Concierge {

	const AJAX_SEND     = 'wsp_ai_concierge_send';
	const AJAX_BOOT     = 'wsp_ai_concierge_boot';
	const AJAX_HANDOFF  = 'wsp_ai_concierge_handoff';
	const NONCE_ACTION  = 'wsp_ai_concierge_nonce';
	const OPTION_CONFIG = 'wsp_ai_concierge_config';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_shortcode( 'veltron_ai_concierge', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_' . self::AJAX_SEND, array( __CLASS__, 'ajax_send' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_SEND, array( __CLASS__, 'ajax_send' ) );
		add_action( 'wp_ajax_' . self::AJAX_BOOT, array( __CLASS__, 'ajax_boot' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_BOOT, array( __CLASS__, 'ajax_boot' ) );
		add_action( 'wp_ajax_' . self::AJAX_HANDOFF, array( __CLASS__, 'ajax_handoff' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_HANDOFF, array( __CLASS__, 'ajax_handoff' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'maybe_render_floating' ), 60 );
	}

	/**
	 * Is the concierge available?
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'ai_concierge' ) ) {
			return false;
		}
		return class_exists( __NAMESPACE__ . '\\AI_Core' );
	}

	/**
	 * Module configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$saved = get_option( self::OPTION_CONFIG, array() );
		$defs  = array(
			'enabled'          => 'no',
			'floating'         => 'no',
			'position'         => 'right',   // right|left.
			'bubble_style'     => 'aurora',  // aurora|minimal|obsidian|glass.
			'accent'           => '#ad8348',
			'title'            => '',
			'subtitle'         => '',
			'greeting'         => '',
			'quick_replies'    => array(),
			'card_style'       => 'cards',   // cards|list|carousel.
			'max_cards'        => 3,
			'allow_order_lookup' => 'yes',
			'allow_handoff'    => 'yes',
			'require_email_handoff' => 'yes',
			'auto_open_seconds' => 0,
			'auto_open_once'   => 'yes',
			'collect_lead'     => 'no',
			'show_mode_badge'  => 'yes',
			'hide_on_cart_checkout' => 'yes',
			'sound'            => 'yes',
			'widget_id'        => '',
		);
		if ( ! is_array( $saved ) ) {
			return $defs;
		}
		foreach ( $defs as $k => $v ) {
			if ( array_key_exists( $k, $saved ) ) {
				$defs[ $k ] = $saved[ $k ];
			}
		}
		if ( '' === (string) $defs['title'] ) {
			$defs['title'] = __( 'Shopping Concierge', 'wsp-elementor-product' );
		}
		if ( '' === (string) $defs['subtitle'] ) {
			$defs['subtitle'] = __( 'Personal answers in seconds', 'wsp-elementor-product' );
		}
		if ( '' === (string) $defs['greeting'] ) {
			$defs['greeting'] = __( 'Hi! Tell me the occasion, a budget or a style — I will find the right piece for you.', 'wsp-elementor-product' );
		}
		if ( empty( $defs['quick_replies'] ) || ! is_array( $defs['quick_replies'] ) ) {
			$defs['quick_replies'] = array(
				__( 'Gift under 100 €', 'wsp-elementor-product' ),
				__( 'Fresh summer scent', 'wsp-elementor-product' ),
				__( 'What is on sale?', 'wsp-elementor-product' ),
				__( 'Track my order', 'wsp-elementor-product' ),
			);
		}
		return $defs;
	}

	/**
	 * Register the lazy assets.
	 */
	public static function register_assets(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-ai-concierge', WSP_PLUGIN_URL . 'assets/css/wsp-ai-concierge.css', array( 'wsp-ai-search' ), $ver );
		wp_register_script( 'wsp-ai-concierge', WSP_PLUGIN_URL . 'assets/js/wsp-ai-concierge.js', array( 'wsp-ai-search' ), $ver, true );
	}

	/**
	 * Enqueue for a rendered widget.
	 */
	public static function enqueue(): void {
		$cfg = self::config();
		if ( 'yes' !== $cfg['enabled'] ) {
			return;
		}
		if ( ! wp_style_is( 'wsp-ai-search', 'registered' ) ) {
			AI_Search::register_assets();
		}
		if ( ! wp_style_is( 'wsp-ai-concierge', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'wsp-ai-search' );
		wp_enqueue_script( 'wsp-ai-search' );
		wp_enqueue_style( 'wsp-ai-concierge' );
		wp_enqueue_script( 'wsp-ai-concierge' );
	}

	/**
	 * Ordered bot config handed to the front-end script.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$cfg  = self::config();
		$lang = wsp_detect_lang();

		$mode = AI_Core::effective_mode();
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
			'action'    => self::AJAX_SEND,
			'bootAction' => self::AJAX_BOOT,
			'handoffAction' => self::AJAX_HANDOFF,
			// Guarded: these belong to AI_Live_Chat, which is required after this
			// class in the bootstrap. payload() only runs on shortcode/footer, so
			// the class is always loaded — but a hard failure here would blank the
			// whole storefront, so degrade to "no live agent" instead.
			'chatNonce'   => class_exists( __NAMESPACE__ . '\\AI_Live_Chat' ) ? wp_create_nonce( AI_Live_Chat::NONCE_VISITOR ) : '',
			'pollAction'  => class_exists( __NAMESPACE__ . '\\AI_Live_Chat' ) ? AI_Live_Chat::AJAX_VISITOR_POLL : '',
			'sendAction'  => class_exists( __NAMESPACE__ . '\\AI_Live_Chat' ) ? AI_Live_Chat::AJAX_VISITOR_SEND : '',
			'lang'      => $lang,
			'rtl'       => wsp_lang_is_rtl( $lang ),
			'mode'      => $mode,
			'brand'     => (string) ( get_option( 'wsp_store_brand_name', '' ) ? get_option( 'wsp_store_brand_name' ) : get_bloginfo( 'name' ) ),
			'title'     => (string) $cfg['title'],
			'subtitle'  => (string) $cfg['subtitle'],
			'greeting'  => (string) $cfg['greeting'],
			'quick'     => array_values( (array) $cfg['quick_replies'] ),
			'cardStyle' => (string) $cfg['card_style'],
			'maxCards'  => max( 1, min( 6, (int) $cfg['max_cards'] ) ),
			'orderLookup' => 'yes' === $cfg['allow_order_lookup'],
			'handoff'   => 'yes' === $cfg['allow_handoff'],
			'showBadge' => 'yes' === $cfg['show_mode_badge'],
			'sound'     => 'yes' === $cfg['sound'],
			'position'  => (string) $cfg['position'],
			'bubbleStyle' => (string) $cfg['bubble_style'],
			'accent'    => (string) $cfg['accent'],
			'autoOpen'  => (int) $cfg['auto_open_seconds'],
			'autoOnce'  => 'yes' === $cfg['auto_open_once'],
			'cartUrl'   => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'privacy'   => (string) get_privacy_policy_url(),
			'strings'   => self::strings( $lang ),
		);
	}

	/**
	 * Localised UI strings.
	 *
	 * @param string $lang Language code.
	 * @return array<string, string>
	 */
	public static function strings( string $lang ): array {
		$dict = array(
			'placeholder'   => array( 'en' => 'Ask anything about products, orders or delivery…', 'de' => 'Frag mich zu Produkten, Bestellungen oder Versand…', 'fr' => 'Posez votre question sur les produits, commandes ou livraison…', 'fa' => 'درباره محصول، سفارش یا ارسال بپرسید…', 'ar' => 'اسأل عن المنتجات أو الطلبات أو التوصيل…', 'nl' => 'Vraag over producten, bestellingen of levering…', 'es' => 'Pregunta sobre productos, pedidos o envíos…', 'it' => 'Chiedi di prodotti, ordini o spedizioni…', 'tr' => 'Ürünler, siparişler veya teslimat hakkında sor…' ),
			'send'          => array( 'en' => 'Send', 'de' => 'Senden', 'fr' => 'Envoyer', 'fa' => 'ارسال', 'ar' => 'إرسال', 'nl' => 'Verzenden', 'es' => 'Enviar', 'it' => 'Invia', 'tr' => 'Gönder' ),
			'you'           => array( 'en' => 'You', 'de' => 'Du', 'fr' => 'Vous', 'fa' => 'شما', 'ar' => 'أنت', 'nl' => 'Jij', 'es' => 'Tú', 'it' => 'Tu', 'tr' => 'Sen' ),
			'typing'        => array( 'en' => 'Thinking…', 'de' => 'Denke nach…', 'fr' => 'Je réfléchis…', 'fa' => 'در حال فکر کردن…', 'ar' => 'أفكر…', 'nl' => 'Denken…', 'es' => 'Pensando…', 'it' => 'Sto pensando…', 'tr' => 'Düşünüyorum…' ),
			'addToCart'     => array( 'en' => 'Add to cart', 'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier', 'fa' => 'افزودن به سبد', 'ar' => 'أضف إلى السلة', 'nl' => 'In winkelwagen', 'es' => 'Añadir al carrito', 'it' => 'Aggiungi al carrello', 'tr' => 'Sepete ekle' ),
			'added'         => array( 'en' => 'Added ✓', 'de' => 'Hinzugefügt ✓', 'fr' => 'Ajouté ✓', 'fa' => 'اضافه شد ✓', 'ar' => 'تمت الإضافة ✓', 'nl' => 'Toegevoegd ✓', 'es' => 'Añadido ✓', 'it' => 'Aggiunto ✓', 'tr' => 'Eklendi ✓' ),
			'inStock'       => array( 'en' => 'In stock', 'de' => 'Auf Lager', 'fr' => 'En stock', 'fa' => 'موجود', 'ar' => 'متوفر', 'nl' => 'Op voorraad', 'es' => 'En stock', 'it' => 'Disponibile', 'tr' => 'Stokta' ),
			'outOfStock'    => array( 'en' => 'Out of stock', 'de' => 'Ausverkauft', 'fr' => 'Épuisé', 'fa' => 'ناموجود', 'ar' => 'غير متوفر', 'nl' => 'Uitverkocht', 'es' => 'Agotado', 'it' => 'Esaurito', 'tr' => 'Tükendi' ),
			'handoff'       => array( 'en' => 'Talk to a human', 'de' => 'Mit einem Menschen sprechen', 'fr' => 'Parler à un humain', 'fa' => 'صحبت با کارشناس', 'ar' => 'تحدث مع موظف', 'nl' => 'Met een mens praten', 'es' => 'Hablar con una persona', 'it' => 'Parla con una persona', 'tr' => 'Bir insanla konuş' ),
			'handoffAsk'    => array( 'en' => 'Please enter your email so our team can reply.', 'de' => 'Bitte geben Sie Ihre E-Mail an, damit unser Team antworten kann.', 'fr' => 'Entrez votre e-mail pour que notre équipe puisse répondre.', 'fa' => 'ایمیل خود را وارد کنید تا تیم ما پاسخ دهد.', 'ar' => 'أدخل بريدك الإلكتروني ليرد فريقنا.', 'nl' => 'Vul je e-mail in zodat ons team kan antwoorden.', 'es' => 'Introduce tu email para que nuestro equipo responda.', 'it' => 'Inserisci la tua email così il team può rispondere.', 'tr' => 'Ekibimizin yanıt vermesi için e-postanızı girin.' ),
			'handoffOk'     => array( 'en' => 'Connected. A team member will reply right here.', 'de' => 'Verbunden. Ein Teammitglied antwortet hier.', 'fr' => 'Connecté. Un membre de l’équipe répondra ici.', 'fa' => 'متصل شد. یک کارشناس همین‌جا پاسخ می‌دهد.', 'ar' => 'تم الاتصال. سيرد أحد الموظفين هنا.', 'nl' => 'Verbonden. Een teamlid antwoordt hier.', 'es' => 'Conectado. Un miembro del equipo responderá aquí.', 'it' => 'Connesso. Un membro del team risponderà qui.', 'tr' => 'Bağlandı. Ekibimizden biri burada yanıtlayacak.' ),
			'error'         => array( 'en' => 'Something went wrong. Please try again.', 'de' => 'Etwas ist schiefgelaufen. Bitte erneut versuchen.', 'fr' => 'Une erreur est survenue. Réessayez.', 'fa' => 'خطایی رخ داد. دوباره تلاش کنید.', 'ar' => 'حدث خطأ. حاول مرة أخرى.', 'nl' => 'Er ging iets mis. Probeer het opnieuw.', 'es' => 'Algo salió mal. Inténtalo de nuevo.', 'it' => 'Qualcosa è andato storto. Riprova.', 'tr' => 'Bir şeyler ters gitti. Tekrar deneyin.' ),
			'orderLabel'    => array( 'en' => 'Order number', 'de' => 'Bestellnummer', 'fr' => 'Numéro de commande', 'fa' => 'شماره سفارش', 'ar' => 'رقم الطلب', 'nl' => 'Bestelnummer', 'es' => 'Número de pedido', 'it' => 'Numero ordine', 'tr' => 'Sipariş numarası' ),
			'yourName'      => array( 'en' => 'Your name', 'de' => 'Ihr Name', 'fr' => 'Votre nom', 'fa' => 'نام شما', 'ar' => 'اسمك', 'nl' => 'Je naam', 'es' => 'Tu nombre', 'it' => 'Il tuo nome', 'tr' => 'Adınız' ),
			'emailLabel'    => array( 'en' => 'Email used at checkout', 'de' => 'E-Mail der Bestellung', 'fr' => 'E-mail de la commande', 'fa' => 'ایمیل ثبت‌شده در سفارش', 'ar' => 'البريد المستخدم في الطلب', 'nl' => 'E-mail bij bestelling', 'es' => 'Email del pedido', 'it' => 'Email dell’ordine', 'tr' => 'Sipariş e-postası' ),
			'foundOrder'    => array( 'en' => 'I found your order:', 'de' => 'Ich habe Ihre Bestellung gefunden:', 'fr' => 'J’ai trouvé votre commande :', 'fa' => 'سفارش شما را پیدا کردم:', 'ar' => 'وجدت طلبك:', 'nl' => 'Ik heb je bestelling gevonden:', 'es' => 'He encontrado tu pedido:', 'it' => 'Ho trovato il tuo ordine:', 'tr' => 'Siparişinizi buldum:' ),
			'noOrder'       => array( 'en' => 'I could not find that order. Please check the number and email.', 'de' => 'Diese Bestellung wurde nicht gefunden. Bitte Nummer und E-Mail prüfen.', 'fr' => 'Commande introuvable. Vérifiez le numéro et l’e-mail.', 'fa' => 'سفارشی با این مشخصات پیدا نشد. شماره و ایمیل را بررسی کنید.', 'ar' => 'لم أجد الطلب. تحقق من الرقم والبريد.', 'nl' => 'Die bestelling is niet gevonden. Controleer nummer en e-mail.', 'es' => 'No encontré el pedido. Revisa el número y el email.', 'it' => 'Ordine non trovato. Controlla numero ed email.', 'tr' => 'Sipariş bulunamadı. Numara ve e-postayı kontrol edin.' ),
			'poweredBy'     => array( 'en' => 'Veltron AI', 'de' => 'Veltron AI', 'fr' => 'Veltron AI', 'fa' => 'هوش مصنوعی Veltron', 'ar' => 'Veltron AI', 'nl' => 'Veltron AI', 'es' => 'Veltron AI', 'it' => 'Veltron AI', 'tr' => 'Veltron AI' ),
			'close'         => array( 'en' => 'Close', 'de' => 'Schließen', 'fr' => 'Fermer', 'fa' => 'بستن', 'ar' => 'إغلاق', 'nl' => 'Sluiten', 'es' => 'Cerrar', 'it' => 'Chiudi', 'tr' => 'Kapat' ),
			'findProducts'  => array( 'en' => 'Product recommendations', 'de' => 'Produktempfehlungen', 'fr' => 'Recommandations de produits', 'fa' => 'پیشنهاد محصولات', 'ar' => 'توصيات المنتجات', 'nl' => 'Productaanbevelingen', 'es' => 'Recomendaciones', 'it' => 'Consigli di prodotto', 'tr' => 'Ürün önerileri' ),
		);
		$short = strtolower( substr( $lang, 0, 2 ) );
		$out   = array();
		foreach ( $dict as $key => $tr ) {
			$out[ $key ] = $tr[ $short ] ?? $tr['en'];
		}
		return $out;
	}

	/**
	 * Render `[veltron_ai_concierge]` (embedded, not floating).
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		// Same reasoning as the launcher: an embedded concierge on a non-shop
		// page should still answer delivery and order questions.
		if ( ! self::is_enabled() ) {
			return '';
		}
		self::enqueue();
		$atts  = shortcode_atts(
			array(
				'height'  => '620',
				'class'   => '',
				'mode'    => 'inline',
				'heading' => '',
			),
			(array) $atts
		);
		$cfg   = self::config();
		$uid   = 'wsp-ai-c-' . substr( md5( uniqid( 'concierge', true ) ), 0, 8 );
		$p     = self::payload();
		$h     = max( 380, min( 900, (int) $atts['height'] ) );
		$rtl   = $p['rtl'];
		$mode  = 'launcher' === (string) $atts['mode'] ? 'launcher' : 'inline';

		if ( 'launcher' === $mode ) {
			// A styled button that opens the floating concierge bubble.
			$p['forceLauncher'] = true;
			ob_start();
			?>
			<div id="<?php echo esc_attr( $uid ); ?>"
				class="wsp-ai-concierge wsp-ai-concierge--trigger<?php echo $atts['class'] ? ' ' . sanitize_html_class( (string) $atts['class'] ) : ''; ?>"
				style="--wsp-aic-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>"
				data-wsp-concierge-trigger="<?php echo esc_attr( (string) wp_json_encode( $p ) ); ?>"
				dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>">
				<?php if ( '' !== (string) $atts['heading'] ) : ?>
					<span class="wsp-aic-trigger-heading"><?php echo esc_html( (string) $atts['heading'] ); ?></span>
				<?php endif; ?>
				<button type="button" class="wsp-aic-trigger-btn">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-4.4 0-8 2.9-8 6.5S7.6 16 12 16c.7 0 1.4-.1 2-.2l3.5 2.2-.6-3.1c1.9-1.2 3.1-3.1 3.1-5.4C20 5.9 16.4 3 12 3Z"></path><path d="M9.5 9.5h.01M12 9.5h.01M14.5 9.5h.01"></path></svg>
					<span><?php echo esc_html( '' !== (string) $atts['heading'] ? (string) $atts['heading'] : (string) $p['title'] ); ?></span>
				</button>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		ob_start();
		?>
		<div id="<?php echo esc_attr( $uid ); ?>"
			class="wsp-ai-concierge wsp-ai-concierge--embedded wsp-ai-concierge--<?php echo esc_attr( (string) $cfg['bubble_style'] ); ?><?php echo $atts['class'] ? ' ' . sanitize_html_class( (string) $atts['class'] ) : ''; ?>"
			style="--wsp-aic-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>; height:<?php echo (int) $h; ?>px"
			data-wsp-concierge="<?php echo esc_attr( (string) wp_json_encode( $p ) ); ?>"
			dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>">
			<?php if ( '' !== (string) $atts['heading'] ) : ?>
				<h3 class="wsp-aic-inline-heading"><?php echo esc_html( (string) $atts['heading'] ); ?></h3>
			<?php endif; ?>
			<?php self::render_shell( $p ); ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Shared chat shell markup (used by embedded + floating modes).
	 *
	 * @param array<string, mixed> $p Payload.
	 */
	/**
	 * Render a fixed reply in the shopper's language.
	 *
	 * These are the concierge's own sentences — the handoff prompt, the order
	 * question, the not-found line. They were hardcoded English while $lang was
	 * computed one line above and then unused, so a German or Persian shopper got
	 * English system messages even though the AI answered in their language.
	 *
	 * @param string $english Source sentence (already translated into the
	 *                        admin's locale by __(), which is not the shopper's).
	 * @param string $lang    Shopper language code.
	 */
	public static function say( string $english, string $lang ): string {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( '' === $lang || 'en' === $lang ) {
			return $english;
		}
		// Offline table first: instant, free, and exactly right for these short
		// commodity sentences.
		if ( class_exists( __NAMESPACE__ . '\\AI_Copywriter' ) ) {
			$out = (string) AI_Copywriter::translate_text( $english, $lang );
			if ( '' !== $out && $out !== $english ) {
				return $out;
			}
		}
		if ( ! class_exists( __NAMESPACE__ . '\\AI_Core' ) ) {
			return $english;
		}
		$res = AI_Core::complete(
			array(
				'module'      => 'concierge_say',
				'system'      => 'Translate this single shop-assistant sentence. Output the translation only, no quotes or notes. Keep order numbers, prices and placeholders exactly.',
				'prompt'      => 'Translate into ' . AI_Core::language_name( $lang ) . ":\n\n" . $english,
				'max_tokens'  => 180,
				'temperature' => 0.2,
				'cache_ttl'   => WEEK_IN_SECONDS,
			)
		);
		$out = trim( (string) ( $res['text'] ?? '' ) );
		if ( '' === $out || strlen( $out ) > strlen( $english ) * 4 + 80 ) {
			return $english;
		}
		return $out;
	}

	public static function render_shell( array $p ): void {
		$s   = $p['strings'];
		$rtl = ! empty( $p['rtl'] );
		?>
		<div class="wsp-aic-card" role="dialog" aria-label="<?php echo esc_attr( (string) $p['title'] ); ?>">
			<header class="wsp-aic-head">
				<div class="wsp-aic-avatar" aria-hidden="true">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-4.4 0-8 2.9-8 6.5S7.6 16 12 16c.7 0 1.4-.1 2-.2l3.5 2.2-.6-3.1c1.9-1.2 3.1-3.1 3.1-5.4C20 5.9 16.4 3 12 3Z"></path><path d="M9.5 9.5h.01M12 9.5h.01M14.5 9.5h.01"></path></svg>
				</div>
				<div class="wsp-aic-head-text">
					<strong class="wsp-aic-title"><?php echo esc_html( (string) $p['title'] ); ?></strong>
					<span class="wsp-aic-sub"><?php echo esc_html( (string) $p['subtitle'] ); ?>
						<?php if ( ! empty( $p['showBadge'] ) ) : ?>
							<em class="wsp-aic-badge" data-mode="<?php echo esc_attr( (string) $p['mode'] ); ?>">
								<?php echo 'external' === $p['mode'] ? esc_html__( 'AI online', 'wsp-elementor-product' ) : esc_html__( 'Smart engine', 'wsp-elementor-product' ); ?>
							</em>
						<?php endif; ?>
					</span>
				</div>
				<div class="wsp-aic-head-actions">
					<?php if ( ! empty( $p['handoff'] ) ) : ?>
						<button type="button" class="wsp-aic-handoff-btn" title="<?php echo esc_attr( (string) $s['handoff'] ); ?>">
							<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M20 12a8 8 0 1 0-3.3 6.4"></path><path d="M20 5v5h-5"></path></svg>
							<span><?php echo esc_html( (string) $s['handoff'] ); ?></span>
						</button>
					<?php endif; ?>
					<button type="button" class="wsp-aic-close" aria-label="<?php echo esc_attr( (string) $s['close'] ); ?>" hidden>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"></path></svg>
					</button>
				</div>
			</header>
			<div class="wsp-aic-log" role="log" aria-live="polite" aria-relevant="additions">
				<div class="wsp-aic-msg is-bot">
					<div class="wsp-aic-bubble"><?php echo esc_html( (string) $p['greeting'] ); ?></div>
				</div>
			</div>
			<div class="wsp-aic-quick" <?php echo empty( $p['quick'] ) ? 'hidden' : ''; ?>>
				<?php foreach ( (array) $p['quick'] as $q ) : ?>
					<button type="button" class="wsp-aic-chip"><?php echo esc_html( (string) $q ); ?></button>
				<?php endforeach; ?>
			</div>
			<div class="wsp-aic-handoff" hidden>
				<p class="wsp-aic-handoff-hint"><?php echo esc_html( (string) $s['handoffAsk'] ); ?></p>
				<input type="text" class="wsp-aic-handoff-name" placeholder="<?php echo esc_attr( (string) $s['yourName'] ); ?>" autocomplete="name" />
				<input type="email" class="wsp-aic-handoff-email" placeholder="<?php echo esc_attr( (string) $s['emailLabel'] ); ?>" autocomplete="email" required />
				<div class="wsp-aic-handoff-actions">
					<button type="button" class="wsp-aic-handoff-go"><?php echo esc_html( (string) $s['handoff'] ); ?></button>
					<button type="button" class="wsp-aic-handoff-cancel"><?php echo esc_html( (string) $s['close'] ); ?></button>
				</div>
			</div>
			<div class="wsp-aic-order" hidden>
				<p class="wsp-aic-order-hint"></p>
				<input type="text" class="wsp-aic-order-id" placeholder="<?php echo esc_attr( (string) $s['orderLabel'] ); ?>" inputmode="numeric" autocomplete="off" />
				<input type="email" class="wsp-aic-order-email" placeholder="<?php echo esc_attr( (string) $s['emailLabel'] ); ?>" autocomplete="email" />
				<button type="button" class="wsp-aic-order-go"><?php echo esc_html( (string) $s['send'] ); ?></button>
			</div>
			<form class="wsp-aic-compose" autocomplete="off">
				<button type="button" class="wsp-aic-voice" title="<?php esc_attr_e( 'Voice input', 'wsp-elementor-product' ); ?>">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><rect x="9" y="3" width="6" height="11" rx="3"></rect><path d="M5 11a7 7 0 0 0 14 0"></path><path d="M12 18v3"></path></svg>
				</button>
				<textarea class="wsp-aic-input" rows="1" placeholder="<?php echo esc_attr( (string) $s['placeholder'] ); ?>" aria-label="<?php echo esc_attr( (string) $s['placeholder'] ); ?>"></textarea>
				<button type="submit" class="wsp-aic-send" aria-label="<?php echo esc_attr( (string) $s['send'] ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m4 12 16-8-6 16-3.2-6.4L4 12Z" transform="<?php echo $rtl ? 'scale(-1,1) translate(-24,0)' : ''; ?>"></path></svg>
				</button>
			</form>
			<div class="wsp-aic-foot">
				<span><?php echo esc_html( (string) $s['poweredBy'] ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the floating launcher on every storefront page when enabled.
	 */
	public static function maybe_render_floating(): void {
		// Deliberately NOT gated on WooCommerce. This is a chat button, and it
		// belongs on every page the shop owns — the blog, the landing pages,
		// the contact page. Product cards inside the conversation check for
		// WooCommerce themselves and simply omit the carousel when it is absent.
		if ( ! self::is_enabled() ) {
			return;
		}
		$cfg = self::config();
		if ( 'yes' !== $cfg['enabled'] || 'yes' !== $cfg['floating'] ) {
			return;
		}
		// Display rules are the difference between a chat bubble a shop owner
		// trusts and one they switch off entirely because it turns up in the
		// checkout.
		if ( class_exists( __NAMESPACE__ . '\\Display_Rules' ) && ! Display_Rules::allowed( 'ai_concierge' ) ) {
			return;
		}
		if ( 'yes' === $cfg['hide_on_cart_checkout']
			&& function_exists( 'is_cart' ) && ( is_cart() || ( function_exists( 'is_checkout' ) && is_checkout() ) ) ) {
			return;
		}
		if ( did_action( 'wsp_ai_concierge_embedded' ) && ! apply_filters( 'wsp_ai_concierge_also_float_when_embedded', false ) ) {
			return;
		}

		self::enqueue();
		$p   = self::payload();
		$uid = 'wsp-aic-float';
		?>
		<div id="<?php echo esc_attr( $uid ); ?>"
			class="wsp-ai-concierge wsp-ai-concierge--floating is-<?php echo esc_attr( (string) $cfg['position'] ); ?> wsp-ai-concierge--<?php echo esc_attr( (string) $cfg['bubble_style'] ); ?>"
			style="--wsp-aic-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>"
			data-wsp-concierge="<?php echo esc_attr( (string) wp_json_encode( $p ) ); ?>"
			dir="<?php echo ! empty( $p['rtl'] ) ? 'rtl' : 'ltr'; ?>"
			hidden>
			<button type="button" class="wsp-aic-launcher" aria-label="<?php echo esc_attr( (string) $p['title'] ); ?>">
				<span class="wsp-aic-launcher-orb"></span>
				<span class="wsp-aic-launcher-icon">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-4.4 0-8 2.9-8 6.5S7.6 16 12 16c.7 0 1.4-.1 2-.2l3.5 2.2-.6-3.1c1.9-1.2 3.1-3.1 3.1-5.4C20 5.9 16.4 3 12 3Z"></path><path d="M9.5 9.5h.01M12 9.5h.01M14.5 9.5h.01"></path></svg>
				</span>
				<span class="wsp-aic-launcher-label"><?php echo esc_html( (string) $p['title'] ); ?></span>
				<span class="wsp-aic-launcher-dot" hidden aria-hidden="true"></span>
			</button>
			<div class="wsp-aic-floating-panel" hidden>
				<?php self::render_shell( $p ); ?>
			</div>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Conversation engine
	 * ------------------------------------------------------------------ */

	/**
	 * Detect intent shortcuts before hitting the model (saves tokens).
	 *
	 * @param string $text Shopper message.
	 * @return string track|sale|order|human|shipping|returns|general
	 */
	public static function detect_intent( string $text ): string {
		$t = ' ' . AI_Catalog::normalize( $text ) . ' ';
		$map = array(
			'order'    => array( 'order', 'bestellung', 'commande', 'pedido', 'ordine', 'siparis', 'sipariş', 'سفارش', 'طلب', 'پیگیری', 'track', 'tracking', 'where is my' ),
			'human'    => array( 'human', 'agent', 'person', 'mensch', 'mitarbeit', 'humain', 'personne', 'humano', 'persona', 'insan', 'temsilci', 'کارشناس', 'اپراتور', 'موظف', 'بشري', 'support' ),
			'shipping' => array( 'shipping', 'delivery', 'versand', 'lieferung', 'livraison', 'envio', 'envío', 'spedizione', 'kargo', 'teslimat', 'ارسال', 'پست', 'تحویل', 'توصيل', 'شحن' ),
			'returns'  => array( 'return', 'refund', 'exchange', 'retoure', 'ruckgabe', 'rückgabe', 'retour', 'devolucion', 'devolución', 'reso', 'iade', 'مرجوع', 'استرداد', 'ارجاع', 'إرجاع', 'استرجاع' ),
			'sale'     => array( 'sale', 'discount', 'offer', 'promo', 'rabatt', 'angebot', 'solde', 'promotion', 'oferta', 'descuento', 'sconto', 'indirim', 'تخفیف', 'حراج', 'خصم', 'عرض' ),
			'track'    => array( 'cart', 'warenkorb', 'panier', 'carrito', 'carrello', 'sepet', 'سبد خرید', 'السلة' ),
		);
		foreach ( $map as $intent => $words ) {
			foreach ( $words as $w ) {
				if ( false !== strpos( $t, ' ' . $w . ' ' ) || false !== strpos( $t, $w ) ) {
					if ( 'track' === $intent ) {
						continue; // Weak signal, let the model decide.
					}
					return $intent;
				}
			}
		}
		return 'general';
	}

	/**
	 * Resolve an order by number + email (logged-in users may omit the email).
	 *
	 * @param string $order_ref Raw order number.
	 * @param string $email     Email on the order.
	 * @return array<string, mixed>|null
	 */
	public static function lookup_order( string $order_ref, string $email ): ?array {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order_ref = preg_replace( '/[^0-9]/', '', $order_ref );
		if ( '' === (string) $order_ref ) {
			return null;
		}
		$order = wc_get_order( (int) $order_ref );
		if ( ! $order ) {
			return null;
		}
		$email = strtolower( trim( $email ) );
		$owner = strtolower( (string) $order->get_billing_email() );
		$uid   = get_current_user_id();
		$can   = ( $uid > 0 && (int) $order->get_customer_id() === $uid ) || ( '' !== $email && $email === $owner );
		if ( ! $can ) {
			return array( 'denied' => true );
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'  => $item->get_name(),
				'qty'   => (int) $item->get_quantity(),
			);
		}
		$status_labels = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$status_key    = 'wc-' . $order->get_status();

		return array(
			'id'        => (int) $order->get_id(),
			'number'    => $order->get_order_number(),
			'status'    => (string) ( $status_labels[ $status_key ] ?? $order->get_status() ),
			'status_key' => (string) $order->get_status(),
			'date'      => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '',
			'total'     => wp_strip_all_tags( (string) $order->get_formatted_order_total() ),
			'items'     => $items,
			'tracking'  => (string) get_post_meta( $order->get_id(), '_wsp_tracking_number', true ),
			'tracking_url' => (string) get_post_meta( $order->get_id(), '_wsp_tracking_url', true ),
			'url'       => $order->get_view_order_url(),
		);
	}

	/**
	 * AJAX: quick boot payload (mode + greeting + suggestions).
	 */
	public static function ajax_boot(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'invalid_nonce' ), 403 );
		}
		$cfg = self::config();
		wp_send_json_success(
			array(
				'mode'        => AI_Core::effective_mode(),
				'greeting'    => (string) $cfg['greeting'],
				'quick'       => array_values( (array) $cfg['quick_replies'] ),
				'cartCount'   => ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0,
				'loggedIn'    => is_user_logged_in(),
				'customerName' => is_user_logged_in() ? wp_get_current_user()->display_name : '',
				'customerEmail' => is_user_logged_in() ? (string) wp_get_current_user()->user_email : '',
			)
		);
	}

	/**
	 * Main AJAX conversation endpoint.
	 */
	public static function ajax_send(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Please refresh the page.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! self::is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'The concierge is offline.', 'wsp-elementor-product' ) ), 400 );
		}
		if ( ! AI_Search::rate_limit_ok( 'concierge', 30, 60 ) ) {
			wp_send_json_error( array( 'message' => __( 'You are sending messages too quickly. Please pause a moment.', 'wsp-elementor-product' ) ), 429 );
		}

		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		$message = mb_substr( trim( $message ), 0, 600 );
		if ( '' === $message ) {
			wp_send_json_error( array( 'message' => __( 'Please write a message.', 'wsp-elementor-product' ) ), 400 );
		}

		$cfg       = self::config();
		$history   = array();
		$raw_hist  = isset( $_POST['history'] ) ? (string) wp_unslash( $_POST['history'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded   = json_decode( $raw_hist, true );
		if ( is_array( $decoded ) ) {
			foreach ( array_slice( $decoded, -8 ) as $turn ) {
				if ( ! is_array( $turn ) ) {
					continue;
				}
				$role    = ( 'assistant' === ( $turn['role'] ?? '' ) ) ? 'assistant' : 'user';
				$content = mb_substr( wp_strip_all_tags( (string) ( $turn['content'] ?? '' ) ), 0, 600 );
				if ( '' !== $content ) {
					$history[] = array( 'role' => $role, 'content' => $content );
				}
			}
		}
		if ( ! empty( $history ) && 'assistant' === end( $history )['role'] ) {
			array_pop( $history );
		}

		$lang_detected = AI_Catalog::detect_language( $message );
		$site_lang     = wsp_detect_lang();
		$lang          = 'en' !== $lang_detected ? $lang_detected : $site_lang;

		$intent = self::detect_intent( $message );

		// Human handoff intent → return a flag so the front-end opens the email gate.
		if ( 'human' === $intent && 'yes' === $cfg['allow_handoff'] ) {
			wp_send_json_success(
				array(
					'ok'       => true,
					'mode'     => 'handoff',
					'text'     => self::say( __( 'Sure — I will connect you with a real person.', 'wsp-elementor-product' ), $lang ),
					'products' => array(),
					'intent'   => 'human',
					'handoff'  => true,
				)
			);
		}

		// Order tracking shortcut with a fast, deterministic answer.
		if ( 'order' === $intent && 'yes' === $cfg['allow_order_lookup'] ) {
			$order_ref = isset( $_POST['order_ref'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['order_ref'] ) ) : '';
			$email     = isset( $_POST['order_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['order_email'] ) ) : '';
			if ( '' === $order_ref ) {
				wp_send_json_success(
					array(
						'ok'       => true,
						'mode'     => 'internal',
						'text'     => self::say( __( 'Happy to help — please share your order number and the email used at checkout.', 'wsp-elementor-product' ), $lang ),
						'askOrder' => true,
						'products' => array(),
					)
				);
			}
			$order = self::lookup_order( $order_ref, $email );
			if ( null === $order || ! empty( $order['denied'] ) ) {
				wp_send_json_success(
					array(
						'ok'       => true,
						'mode'     => 'internal',
						'text'     => self::say( __( 'I could not match that order number with the email. Please check both and try again.', 'wsp-elementor-product' ), $lang ),
						'askOrder' => true,
						'products' => array(),
					)
				);
			}
			$status_line = self::say(
				sprintf(
					/* translators: 1: order number, 2: status, 3: total */
					__( 'Order #%1$s is currently “%2$s”. Total: %3$s.', 'wsp-elementor-product' ),
					$order['number'],
					$order['status'],
					$order['total']
				),
				$lang
			);
			wp_send_json_success(
				array(
					'ok'      => true,
					'mode'    => 'internal',
					'text'    => $status_line,
					'order'   => $order,
					'products' => array(),
					'intent'  => 'order',
				)
			);
		}

		// Ground the answer on real products.
		$search  = AI_Catalog::search(
			$message,
			array(
				'limit' => max( 4, (int) $cfg['max_cards'] * 2 ),
			)
		);
		$cards   = $search['items'];
		$top_ids = wp_list_pluck( $cards, 'id' );

		$internal = function () use ( $message, $cards, $intent, $lang, $cfg ) {
			return self::internal_reply( $message, $cards, $intent, $lang, $cfg );
		};

		$mode = AI_Core::effective_mode();
		if ( 'external' === $mode ) {
			$system = AI_Core::store_system_prompt(
				$lang,
				"Reply with JSON only:\n" .
				"{\"reply\": \"<answer text, max 70 words, no markdown>\", \"product_ids\": [<ids you recommend, max 3, only from the catalog>], \"ask_order\": false}\n" .
				"Rules: recommend ONLY ids from the catalog below. If the shopper asks about an order, set \"ask_order\": true and ask for order number + email. Never mention that you are an AI model.",
				true
			);
			$prompt = "Shopper message: " . $message . "\n\nCatalog candidates:\n" . AI_Catalog::grounding( $cards ) . "\n\nConversation so far:\n" . self::history_text( $history );

			$llm = AI_Core::complete(
				array(
					'module'       => 'concierge',
					'system'       => $system,
					'prompt'       => $prompt,
					'json'         => true,
					'max_tokens'   => (int) AI_Core::setting( 'max_tokens', 700 ),
					'temperature'  => (float) AI_Core::setting( 'temperature', 0.6 ),
					'cache_ttl'    => 0,
					'internal'     => $internal,
				)
			);

			if ( ! empty( $llm['ok'] ) && 'external' === ( $llm['mode'] ?? '' ) ) {
				$json = is_array( $llm['json'] ?? null ) ? $llm['json'] : AI_Core::extract_json( (string) $llm['text'] );
				$text = '';
				$pick = array();
				$ask_order = false;
				if ( is_array( $json ) ) {
					$text      = (string) ( $json['reply'] ?? $json['text'] ?? '' );
					$pick      = array_map( 'absint', (array) ( $json['product_ids'] ?? array() ) );
					$ask_order = ! empty( $json['ask_order'] );
				} else {
					$text = wp_strip_all_tags( (string) $llm['text'] );
				}
				if ( '' === trim( $text ) ) {
					$fallback = call_user_func( $internal );
					$text     = (string) ( $fallback['text'] ?? '' );
				}
				// Keep only IDs that are actually in the grounded candidates.
				$pick = array_values( array_intersect( $pick, array_map( 'absint', $top_ids ) ) );
				$shown = ! empty( $pick ) ? AI_Catalog::cards( $pick ) : array_slice( $cards, 0, (int) $cfg['max_cards'] );

				wp_send_json_success(
					array(
						'ok'       => true,
						'mode'     => 'external',
						'text'     => $text,
						'products' => $shown,
						'intent'   => $intent,
						'askOrder' => $ask_order,
						'lang'     => $lang,
						'tokens'   => (int) ( $llm['tokens_out'] ?? 0 ),
					)
				);
			}
			if ( ! empty( $llm['degraded'] ) ) {
				// Fall through to the internal answer already produced.
				$out = call_user_func( $internal );
				wp_send_json_success(
					array(
						'ok'       => true,
						'mode'     => 'internal',
						'text'     => (string) $out['text'],
						'products' => array_slice( $cards, 0, (int) $cfg['max_cards'] ),
						'intent'   => $intent,
						'lang'     => $lang,
					)
				);
			}
		}

		$out = call_user_func( $internal );
		wp_send_json_success(
			array(
				'ok'       => true,
				'mode'     => 'internal',
				'text'     => (string) $out['text'],
				'products' => array_slice( $cards, 0, (int) $cfg['max_cards'] ),
				'intent'   => $intent,
				'lang'     => $lang,
				'suggest'  => (array) ( $out['suggest'] ?? array() ),
			)
		);
	}

	/**
	 * Flatten history for prompts.
	 *
	 * @param array<int, array<string, string>> $history Turns.
	 */
	private static function history_text( array $history ): string {
		$lines = array();
		foreach ( $history as $h ) {
			$lines[] = ( 'assistant' === $h['role'] ? 'Assistant: ' : 'Shopper: ' ) . $h['content'];
		}
		return empty( $lines ) ? '(new conversation)' : implode( "\n", $lines );
	}

	/**
	 * The zero-API internal reply generator.
	 *
	 * @param string                      $message Shopper message.
	 * @param array<int, array<string,mixed>> $cards Candidate product cards.
	 * @param string                      $intent  Detected intent.
	 * @param string                      $lang    Reply language.
	 * @param array<string, mixed>        $cfg     Module config.
	 * @return array<string, mixed>
	 */
	public static function internal_reply( string $message, array $cards, string $intent, string $lang, array $cfg ): array {
		$short = strtolower( substr( $lang, 0, 2 ) );
		$t     = function ( string $key ) use ( $short ): string {
			$d = array(
				'found'        => array( 'en' => 'Here are my picks', 'de' => 'Meine Auswahl', 'fr' => 'Ma sélection', 'fa' => 'پیشنهاد من', 'ar' => 'اختياراتي', 'nl' => 'Mijn selectie', 'es' => 'Mi selección', 'it' => 'La mia selezione', 'tr' => 'Seçimlerim' ),
				'found_for'    => array( 'en' => 'for', 'de' => 'für', 'fr' => 'pour', 'fa' => 'برای', 'ar' => 'لـ', 'nl' => 'voor', 'es' => 'para', 'it' => 'per', 'tr' => 'için' ),
				'none'         => array( 'en' => 'I could not find an exact match. Tell me a colour, an occasion or a budget range and I will narrow it down.', 'de' => 'Ich habe keinen exakten Treffer gefunden. Nennen Sie mir eine Farbe, einen Anlass oder ein Budget.', 'fr' => 'Aucun résultat exact. Indiquez une couleur, une occasion ou un budget.', 'fa' => 'محصول دقیقی پیدا نکردم. یک رنگ، مناسبت یا بودجه بگویید تا دقیق‌تر پیدا کنم.', 'ar' => 'لم أجد تطابقاً دقيقاً. أخبرني بلون أو مناسبة أو ميزانية.', 'nl' => 'Geen exacte match. Noem een kleur, gelegenheid of budget.', 'es' => 'No encontré una coincidencia exacta. Dime un color, ocasión o presupuesto.', 'it' => 'Nessuna corrispondenza esatta. Dimmi colore, occasione o budget.', 'tr' => 'Tam eşleşme bulamadım. Bir renk, özel gün veya bütçe söyleyin.' ),
				'sale'         => array( 'en' => 'These are currently discounted:', 'de' => 'Diese sind aktuell reduziert:', 'fr' => 'Ces articles sont en promotion :', 'fa' => 'این‌ها الان تخفیف دارند:', 'ar' => 'هذه عليها خصم الآن:', 'nl' => 'Deze zijn nu afgeprijsd:', 'es' => 'Estos están rebajados:', 'it' => 'Questi sono scontati:', 'tr' => 'Bunlar indirimde:' ),
				'ship'         => array( 'en' => 'Delivery is calculated at checkout based on your address. Most orders leave the warehouse within 24 hours.', 'de' => 'Der Versand wird an der Kasse anhand Ihrer Adresse berechnet. Die meisten Bestellungen verlassen das Lager innerhalb von 24 Stunden.', 'fr' => 'La livraison est calculée au paiement selon votre adresse. La plupart des commandes partent sous 24 heures.', 'fa' => 'هزینه ارسال در مرحله پرداخت بر اساس آدرس محاسبه می‌شود. بیشتر سفارش‌ها ظرف ۲۴ ساعت ارسال می‌شوند.', 'ar' => 'يُحسب التوصيل عند الدفع حسب عنوانك. تغادر معظم الطلبات المستودع خلال ٢٤ ساعة.', 'nl' => 'Verzendkosten worden bij het afrekenen berekend. De meeste bestellingen verlaten het magazijn binnen 24 uur.', 'es' => 'El envío se calcula al pagar según tu dirección. La mayoría de los pedidos salen en 24 horas.', 'it' => 'La spedizione è calcolata al pagamento in base all’indirizzo. La maggior parte degli ordini parte entro 24 ore.', 'tr' => 'Kargo ödeme sırasında adresinize göre hesaplanır. Siparişlerin çoğu 24 saat içinde çıkar.' ),
				'returns'      => array( 'en' => 'You can return unused items within the return window from your account page — I can send you the link.', 'de' => 'Unbenutzte Artikel können innerhalb der Frist über Ihr Konto zurückgesandt werden.', 'fr' => 'Vous pouvez retourner les articles non utilisés depuis votre compte.', 'fa' => 'می‌توانید کالای استفاده‌نشده را از صفحه حساب کاربری مرجوع کنید.', 'ar' => 'يمكنك إرجاع المنتجات غير المستخدمة من صفحة حسابك.', 'nl' => 'Ongebruikte artikelen kunt u retourneren via uw account.', 'es' => 'Puedes devolver artículos sin usar desde tu cuenta.', 'it' => 'Puoi restituire articoli non usati dal tuo account.', 'tr' => 'Kullanılmamış ürünleri hesabınızdan iade edebilirsiniz.' ),
				'budget'       => array( 'en' => 'within your budget', 'de' => 'im Budget', 'fr' => 'dans le budget', 'fa' => 'در محدوده بودجه', 'ar' => 'داخل الميزانية', 'nl' => 'binnen budget', 'es' => 'dentro del presupuesto', 'it' => 'nel budget', 'tr' => 'bütçe içinde' ),
				'ask'          => array( 'en' => 'What occasion is it for, and what budget should I stay within?', 'de' => 'Für welchen Anlass ist es und welches Budget soll ich einhalten?', 'fr' => 'Pour quelle occasion, et quel budget ?', 'fa' => 'برای چه مناسبتی است و چه بودجه‌ای در نظر دارید؟', 'ar' => 'ما المناسبة وما ميزانيتك؟', 'nl' => 'Voor welke gelegenheid en welk budget?', 'es' => '¿Para qué ocasión y con qué presupuesto?', 'it' => 'Per quale occasione e con quale budget?', 'tr' => 'Hangi özel gün için ve bütçeniz nedir?' ),
			);
			return (string) ( $d[ $key ][ $short ] ?? $d[ $key ]['en'] );
		};

		if ( 'shipping' === $intent ) {
			return array( 'text' => $t( 'ship' ) );
		}
		if ( 'returns' === $intent ) {
			return array( 'text' => $t( 'returns' ) );
		}
		if ( 'sale' === $intent && empty( $cards ) ) {
			$sale = AI_Catalog::search( '', array( 'on_sale' => true, 'limit' => (int) $cfg['max_cards'] ) );
			$cards = $sale['items'];
		}

		if ( empty( $cards ) ) {
			return array( 'text' => $t( 'none' ) );
		}

		$lines = array();
		$lines[] = $t( 'found' );
		foreach ( array_slice( $cards, 0, (int) $cfg['max_cards'] ) as $c ) {
			$price = wp_strip_all_tags( (string) $c['price_html'] );
			$lines[] = '• ' . $c['title'] . ' — ' . $price . ( ! empty( $c['in_stock'] ) ? '' : ' (' . __( 'out of stock', 'wsp-elementor-product' ) . ')' );
		}
		if ( null !== ( $search_bounds = AI_Catalog::extract_price_bounds( $message ) ) && null !== $search_bounds['max'] ) {
			$lines[] = '— ' . $t( 'budget' );
		}
		$lines[] = $t( 'ask' );

		return array( 'text' => implode( "\n", $lines ) );
	}

	/**
	 * AJAX: hand the conversation over to a human agent (creates a live-chat session).
	 */
	public static function ajax_handoff(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! AI_Search::rate_limit_ok( 'handoff', 6, 300 ) ) {
			wp_send_json_error( array( 'message' => __( 'Please wait before starting another chat.', 'wsp-elementor-product' ) ), 429 );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';
		$msg   = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'A valid email is required so our team can reply.', 'wsp-elementor-product' ) ), 400 );
		}

		$session = AI_Live_Chat::create_session(
			array(
				'name'    => $name,
				'email'   => $email,
				'lang'    => wsp_detect_lang(),
				'channel' => 'concierge',
				'message' => $msg,
			)
		);
		if ( is_wp_error( $session ) ) {
			wp_send_json_error( array( 'message' => $session->get_error_message() ), 500 );
		}
		wp_send_json_success(
			array(
				'ok'      => true,
				'token'   => (string) $session['token'],
				'session' => (int) $session['id'],
				'message' => __( 'A team member has been notified and will reply here shortly.', 'wsp-elementor-product' ),
			)
		);
	}
}
