<?php
/**
 * Advanced Occasion, Announcement & Product Popup Studio.
 *
 * Powers multi-campaign luxury popups, seasonal promotions, sticky announcement bars,
 * desktop + mobile image-only posters (WP Media Library), live WooCommerce product cards,
 * 1-click coupon copy & auto-apply, real-time countdown timers, smart triggers/targeting,
 * and priority coordination with Similar Product Nudges.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Popup_Studio {

	const OPTION_CAMPAIGNS   = 'wsp_popup_campaigns_v1';
	const OPTION_STATS       = 'wsp_popup_stats_v1';
	const NONCE_STUDIO       = 'wsp_popup_studio_save';
	const AJAX_GET_POPUPS    = 'wsp_get_active_popups';
	const AJAX_TRACK_EVENT   = 'wsp_track_popup_event';
	const AJAX_APPLY_COUPON  = 'wsp_popup_apply_coupon';
	const AJAX_SEARCH_PRODS  = 'wsp_popup_search_products';
	const PENDING_COUPON_KEY = 'wsp_pending_popup_coupon';

	/**
	 * Cached campaigns array.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $campaigns_cache = null;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::NONCE_STUDIO, array( __CLASS__, 'handle_admin_action' ) );
			add_action( 'wp_ajax_' . self::AJAX_SEARCH_PRODS, array( __CLASS__, 'ajax_search_products' ) );
		}

		// Public & logged-in storefront endpoints (safe with full-page caching).
		add_action( 'wp_ajax_' . self::AJAX_GET_POPUPS, array( __CLASS__, 'ajax_get_active_popups' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_GET_POPUPS, array( __CLASS__, 'ajax_get_active_popups' ) );

		add_action( 'wp_ajax_' . self::AJAX_TRACK_EVENT, array( __CLASS__, 'ajax_track_popup_event' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_TRACK_EVENT, array( __CLASS__, 'ajax_track_popup_event' ) );

		add_action( 'wp_ajax_' . self::AJAX_APPLY_COUPON, array( __CLASS__, 'ajax_apply_coupon' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_APPLY_COUPON, array( __CLASS__, 'ajax_apply_coupon' ) );

		// Auto-apply queued coupon as soon as an item is added to WooCommerce cart.
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'maybe_apply_pending_coupon_on_atc' ), 25 );
	}

	/**
	 * Localized UI dictionary across 12 storefront languages (EN / DE / FR / FA / AR / ES / IT / NL / TR / PT / PL / RU).
	 */
	public static function i18n( string $key, string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$l = strtolower( substr( $lang, 0, 2 ) );
		if ( ! in_array( $l, array( 'de', 'fr', 'fa', 'ar', 'en', 'es', 'it', 'nl', 'tr', 'pt', 'pl', 'ru' ), true ) ) {
			$l = 'en';
		}

		$dict = array(
			'copy_code'        => array(
				'de' => 'Code kopieren', 'fr' => 'Copier le code', 'fa' => 'کپی کد', 'ar' => 'نسخ الكود',
				'es' => 'Copiar código', 'it' => 'Copia codice', 'nl' => 'Code kopiëren', 'tr' => 'Kodu kopyala',
				'pt' => 'Copiar código', 'pl' => 'Kopiuj kod', 'ru' => 'Копировать код', 'en' => 'Copy Code',
			),
			'copied'           => array(
				'de' => 'Kopiert!', 'fr' => 'Copié !', 'fa' => 'کپی شد!', 'ar' => 'تم النسخ!',
				'es' => '¡Copiado!', 'it' => 'Copiato!', 'nl' => 'Gekopieerd!', 'tr' => 'Kopyalandı!',
				'pt' => 'Copiado!', 'pl' => 'Skopiowano!', 'ru' => 'Скопировано!', 'en' => 'Copied!',
			),
			'apply_coupon'     => array(
				'de' => 'Rabatt anwenden', 'fr' => 'Appliquer le code', 'fa' => 'اعمال تخفیف', 'ar' => 'تطبيق الخصم',
				'es' => 'Aplicar código', 'it' => 'Applica codice', 'nl' => 'Code toepassen', 'tr' => 'Kodu uygula',
				'pt' => 'Aplicar código', 'pl' => 'Zastosuj kod', 'ru' => 'Применить код', 'en' => 'Apply Code',
			),
			'copy_apply_short' => array(
				'de' => 'KOPIEREN & EINLÖSEN', 'fr' => 'COPIER & APPLIQUER', 'fa' => 'کپی و اعمال', 'ar' => 'نسخ وتطبيق',
				'es' => 'COPIAR Y APLICAR', 'it' => 'COPIA E APPLICA', 'nl' => 'KOPIËREN & TOEPASSEN', 'tr' => 'KOPYALA VE UYGULA',
				'pt' => 'COPIAR E APLICAR', 'pl' => 'KOPIUJ I UŻYJ', 'ru' => 'КОПИРОВАТЬ И ПРИМЕНИТЬ', 'en' => 'COPY & APPLY',
			),
			'tap_poster_hint'  => array(
				'de' => 'Auf Poster tippen zum Kopieren & Einlösen:', 'fr' => 'Appuyez sur l’affiche pour copier et appliquer :', 'fa' => 'برای کپی و اعمال کد روی پوستر بزنید:', 'ar' => 'اضغط على الملصق لنسخ وتطبيق الكود:',
				'es' => 'Toca el póster para copiar y aplicar:', 'it' => 'Tocca il poster per copiare e applicare:', 'nl' => 'Tik op de poster om te kopiëren en toe te passen:', 'tr' => 'Kopyalayıp uygulamak için postere dokunun:',
				'pt' => 'Toque no cartaz para copiar e aplicar:', 'pl' => 'Dotknij plakatu, aby skopiować i użyć:', 'ru' => 'Нажмите на постер, чтобы скопировать и применить:', 'en' => 'Tap poster to copy & apply:',
			),
			'custom_el_title'  => array(
				'de' => 'Benutzerdefiniertes Elementor-Template', 'fr' => 'Modèle Elementor personnalisé', 'fa' => 'قالب اختصاصی المنتور', 'ar' => 'قالب إليمينتور مخصص',
				'es' => 'Plantilla Elementor personalizada', 'it' => 'Template Elementor personalizzato', 'nl' => 'Aangepast Elementor-sjabloon', 'tr' => 'Özel Elementor Şablonu',
				'pt' => 'Modelo Elementor personalizado', 'pl' => 'Własny szablon Elementora', 'ru' => 'Пользовательский шаблон Elementor', 'en' => 'Custom Elementor Template',
			),
			'custom_el_desc'   => array(
				'de' => 'Ihr ausgewähltes Elementor-Template wird hier sauber im Modal, Slide-in oder der Leiste angezeigt.', 'fr' => 'Votre modèle Elementor sélectionné s’affiche ici dans le modal, le volet ou la barre.', 'fa' => 'قالب المنتور انتخاب‌شده دقیقاً در همین پنجره یا نوار نمایش داده می‌شود.', 'ar' => 'سيظهر قالب إليمينتور المحدد هنا داخل النافذة أو الشريط.',
				'es' => 'Tu plantilla Elementor seleccionada se mostrará aquí dentro del modal, tarjeta o barra.', 'it' => 'Il template Elementor selezionato verrà mostrato qui nel modal, riquadro o barra.', 'nl' => 'Je geselecteerde Elementor-sjabloon wordt hier netjes weergegeven.', 'tr' => 'Seçtiğiniz Elementor şablonu burada temiz şekilde görüntülenir.',
				'pt' => 'Seu modelo Elementor selecionado aparece aqui no modal, cartão ou barra.', 'pl' => 'Wybrany szablon Elementora wyświetli się tutaj w oknie lub pasku.', 'ru' => 'Выбранный шаблон Elementor отобразится здесь в окне или панели.', 'en' => 'Your selected Elementor template renders cleanly here inside the chosen modal, corner card, or sticky bar.',
			),
			'applied_cart'     => array(
				'de' => 'Rabattcode im Warenkorb aktiviert!', 'fr' => 'Code appliqué au panier !', 'fa' => 'کد تخفیف روی سبد خرید اعمال شد!', 'ar' => 'تم تطبيق الكود على سلتك!',
				'es' => '¡Código aplicado a tu carrito!', 'it' => 'Codice applicato al carrello!', 'nl' => 'Kortingscode toegepast op je winkelwagen!', 'tr' => 'İndirim kodu sepetinize uygulandı!',
				'pt' => 'Cupom aplicado ao seu carrinho!', 'pl' => 'Kod rabatowy zastosowany w koszyku!', 'ru' => 'Купон применён к вашей корзине!', 'en' => 'Coupon applied to your cart!',
			),
			'queued_cart'      => array(
				'de' => 'Code gespeichert — wird beim Hinzufügen automatisch eingelöst.', 'fr' => 'Code enregistré — appliqué dès l’ajout au panier.', 'fa' => 'کد تخفیف ذخیره شد و به محض افزودن محصول به سبد اعمال می‌شود.', 'ar' => 'تم حفظ الكود وسيُطبّق تلقائياً عند إضافة منتج.',
				'es' => 'Código guardado — se aplicará automáticamente al añadir un artículo.', 'it' => 'Codice salvato — si applicherà automaticamente all’aggiunta.', 'nl' => 'Code opgeslagen — wordt automatisch toegepast bij toevoegen.', 'tr' => 'Kod kaydedildi — ürün eklendiğinde otomatik uygulanacak!',
				'pt' => 'Código salvo — será aplicado ao adicionar um item!', 'pl' => 'Kod zapisany — zastosuje się automatycznie po dodaniu produktu!', 'ru' => 'Код сохранён — применится автоматически при добавлении товара!', 'en' => 'Code saved — it will auto-apply when you add an item!',
			),
			'invalid_coupon'   => array(
				'de' => 'Dieser Gutscheincode ist derzeit ungültig.', 'fr' => 'Ce code promo n’est pas valide actuellement.', 'fa' => 'این کد تخفیف در حال حاضر معتبر نیست.', 'ar' => 'كود الخصم غير صالح حالياً.',
				'es' => 'Este código de descuento no es válido actualmente.', 'it' => 'Questo codice sconto non è attualmente valido.', 'nl' => 'Deze kortingscode is momenteel ongeldig.', 'tr' => 'Bu indirim kodu şu anda geçerli değil.',
				'pt' => 'Este cupom não é válido no momento.', 'pl' => 'Ten kod rabatowy nie jest obecnie ważny.', 'ru' => 'Этот промокод сейчас недействителен.', 'en' => 'This coupon code is not currently valid.',
			),
			'add_to_cart'      => array(
				'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier', 'fa' => 'افزودن به سبد', 'ar' => 'أضف للسلة',
				'es' => 'Añadir al carrito', 'it' => 'Aggiungi al carrello', 'nl' => 'In winkelwagen', 'tr' => 'Sepete Ekle',
				'pt' => 'Adicionar ao carrinho', 'pl' => 'Dodaj do koszyka', 'ru' => 'В корзину', 'en' => 'Add to Cart',
			),
			'added'            => array(
				'de' => 'Hinzugefügt', 'fr' => 'Ajouté', 'fa' => 'اضافه شد', 'ar' => 'تمت الإضافة',
				'es' => 'Añadido', 'it' => 'Aggiunto', 'nl' => 'Toegevoegd', 'tr' => 'Eklendi',
				'pt' => 'Adicionado', 'pl' => 'Dodano', 'ru' => 'Добавлено', 'en' => 'Added',
			),
			'view_product'     => array(
				'de' => 'Ansehen', 'fr' => 'Découvrir', 'fa' => 'مشاهده', 'ar' => 'عرض',
				'es' => 'Ver', 'it' => 'Scopri', 'nl' => 'Bekijk', 'tr' => 'İncele',
				'pt' => 'Ver', 'pl' => 'Zobacz', 'ru' => 'Смотреть', 'en' => 'View',
			),
			'shop_now'         => array(
				'de' => 'Jetzt entdecken', 'fr' => 'Découvrir', 'fa' => 'خرید و مشاهده', 'ar' => 'تسوق الآن',
				'es' => 'Comprar ahora', 'it' => 'Acquista ora', 'nl' => 'Shop nu', 'tr' => 'Şimdi Keşfet',
				'pt' => 'Comprar agora', 'pl' => 'Kup teraz', 'ru' => 'В каталог', 'en' => 'Shop Now',
			),
			'close'            => array(
				'de' => 'Schließen', 'fr' => 'Fermer', 'fa' => 'بستن', 'ar' => 'إغلاق',
				'es' => 'Cerrar', 'it' => 'Chiudi', 'nl' => 'Sluiten', 'tr' => 'Kapat',
				'pt' => 'Fechar', 'pl' => 'Zamknij', 'ru' => 'Закрыть', 'en' => 'Close',
			),
			'ends_in'          => array(
				'de' => 'Endet in', 'fr' => 'Expire dans', 'fa' => 'پایان تخفیف تا', 'ar' => 'ينتهي خلال',
				'es' => 'Termina en', 'it' => 'Scade tra', 'nl' => 'Eindigt over', 'tr' => 'Bitiş süresi',
				'pt' => 'Termina em', 'pl' => 'Kończy się za', 'ru' => 'Закончится через', 'en' => 'Ends in',
			),
			'days'             => array(
				'de' => 'Tage', 'fr' => 'Jours', 'fa' => 'روز', 'ar' => 'أيام',
				'es' => 'Días', 'it' => 'Giorni', 'nl' => 'Dagen', 'tr' => 'Gün',
				'pt' => 'Dias', 'pl' => 'Dni', 'ru' => 'Дн.', 'en' => 'Days',
			),
			'hours'            => array(
				'de' => 'Std.', 'fr' => 'Heures', 'fa' => 'ساعت', 'ar' => 'ساعات',
				'es' => 'Horas', 'it' => 'Ore', 'nl' => 'Uur', 'tr' => 'Saat',
				'pt' => 'Horas', 'pl' => 'Godz.', 'ru' => 'Час.', 'en' => 'Hours',
			),
			'mins'             => array(
				'de' => 'Min.', 'fr' => 'Min', 'fa' => 'دقیقه', 'ar' => 'دقائق',
				'es' => 'Min', 'it' => 'Min', 'nl' => 'Min', 'tr' => 'Dk',
				'pt' => 'Min', 'pl' => 'Min.', 'ru' => 'Мин.', 'en' => 'Min',
			),
			'secs'             => array(
				'de' => 'Sek.', 'fr' => 'Sec', 'fa' => 'ثانیه', 'ar' => 'ثوانٍ',
				'es' => 'Seg', 'it' => 'Sec', 'nl' => 'Sec', 'tr' => 'Sn',
				'pt' => 'Seg', 'pl' => 'Sek.', 'ru' => 'Сек.', 'en' => 'Sec',
			),
			'teaser_default'   => array(
				'de' => 'Sonderangebot', 'fr' => 'Offre spéciale', 'fa' => 'پیشنهاد ویژه', 'ar' => 'عرض خاص',
				'es' => 'Oferta especial', 'it' => 'Offerta speciale', 'nl' => 'Speciale aanbieding', 'tr' => 'Özel Teklif',
				'pt' => 'Oferta especial', 'pl' => 'Oferta specjalna', 'ru' => 'Спецпредложение', 'en' => 'Special Offer',
			),
		);

		return $dict[ $key ][ $l ] ?? ( $dict[ $key ]['en'] ?? '' );
	}

	/**
	 * Return full frontend/preview JS dictionary for a specific language code.
	 *
	 * @return array<string, string>
	 */
	public static function get_frontend_i18n( string $lang = '' ): array {
		return array(
			'copyCode'       => self::i18n( 'copy_code', $lang ),
			'copied'         => self::i18n( 'copied', $lang ),
			'applyCoupon'    => self::i18n( 'apply_coupon', $lang ),
			'copyApplyShort' => self::i18n( 'copy_apply_short', $lang ),
			'tapPosterHint'  => self::i18n( 'tap_poster_hint', $lang ),
			'customElTitle'  => self::i18n( 'custom_el_title', $lang ),
			'customElDesc'   => self::i18n( 'custom_el_desc', $lang ),
			'addToCart'      => self::i18n( 'add_to_cart', $lang ),
			'added'          => self::i18n( 'added', $lang ),
			'viewProduct'    => self::i18n( 'view_product', $lang ),
			'shopNow'        => self::i18n( 'shop_now', $lang ),
			'close'          => self::i18n( 'close', $lang ),
			'endsIn'         => self::i18n( 'ends_in', $lang ),
			'days'           => self::i18n( 'days', $lang ),
			'hours'          => self::i18n( 'hours', $lang ),
			'mins'           => self::i18n( 'mins', $lang ),
			'secs'           => self::i18n( 'secs', $lang ),
			'invalidCoupon'  => self::i18n( 'invalid_coupon', $lang ),
			'teaserDefault'  => self::i18n( 'teaser_default', $lang ),
		);
	}

	/**
	 * Return all built-in i18n bundles keyed by 2-letter language slug for Admin Live Preview.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_all_frontend_i18n_bundles(): array {
		$out = array();
		foreach ( array( 'en', 'de', 'fr', 'fa', 'ar', 'es', 'it', 'nl', 'tr', 'pt', 'pl', 'ru' ) as $code ) {
			$out[ $code ] = self::get_frontend_i18n( $code );
		}
		return $out;
	}

	/**
	 * Multilingual preset translations for built-in template texts (never alters custom user text).
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_preset_translations(): array {
		return array(
			array( 'en' => 'New Campaign', 'de' => 'Neue Kampagne', 'fr' => 'Nouvelle campagne', 'fa' => 'کمپین جدید', 'ar' => 'حملة جديدة' ),
			array( 'en' => 'Shop Now', 'de' => 'Jetzt entdecken', 'fr' => 'Découvrir', 'fa' => 'خرید و مشاهده', 'ar' => 'تسوق الآن' ),
			array( 'en' => 'Black Friday VIP Event', 'de' => 'Black Friday VIP-Event', 'fr' => 'Événement VIP Black Friday', 'fa' => 'رویداد ویژه بلک فرایدی', 'ar' => 'حدث البلاك فرايدي لكبار الشخصيات' ),
			array( 'en' => 'BLACK FRIDAY EVENT', 'de' => 'BLACK FRIDAY AKTION', 'fr' => 'OFFRE BLACK FRIDAY', 'fa' => 'فروش ویژه بلک فرایدی', 'ar' => 'عرض البلاك فرايدي' ),
			array( 'en' => 'Private Access: Up to 35% Off Signature Editions', 'de' => 'Exklusiver Zugang: Bis zu 35 % Rabatt auf Signature-Editionen', 'fr' => 'Accès privé : jusqu’à -35 % sur nos éditions signature', 'fa' => 'دسترسی ویژه: تا ۳۵٪ تخفیف روی کلکسیون منتخب', 'ar' => 'وصول حصري: خصم حتى 35% على الإصدارات المميزة' ),
			array( 'en' => 'Unlock archive-rare deals before public release ends.', 'de' => 'Sichern Sie sich exklusive Angebote, bevor die Aktion endet.', 'fr' => 'Profitez d’offres exclusives avant la fin de l’événement.', 'fa' => 'پیش از پایان زمان، از تخفیف‌های کمیاب بهره‌مند شوید.', 'ar' => 'اغتنم العروض الحصرية قبل انتهاء الفترة المحددة.' ),
			array( 'en' => 'Apply Code & Shop', 'de' => 'Code anwenden & shoppen', 'fr' => 'Appliquer & découvrir', 'fa' => 'اعمال کد و خرید', 'ar' => 'تطبيق الكود والتسوق' ),
			array( 'en' => '24-Hour Flash Sale', 'de' => '24-Stunden-Blitzangebot', 'fr' => 'Vente Flash 24h', 'fa' => 'فروش ویژه ۲۴ ساعته', 'ar' => 'تخفيضات سريعة 24 ساعة' ),
			array( 'en' => 'FLASH DROP · 24H', 'de' => 'BLITZANGEBOT · 24 STD', 'fr' => 'VENTE FLASH · 24H', 'fa' => 'پیشنهاد لحظه‌ای ۲۴ ساعته', 'ar' => 'عرض سريع · 24 ساعة' ),
			array( 'en' => 'Extra 20% Off Curated Bestsellers Today', 'de' => 'Heute 20 % Extra-Rabatt auf unsere Bestseller', 'fr' => '20 % de remise supplémentaire sur nos best-sellers aujourd’hui', 'fa' => 'امروز ۲۰٪ تخفیف بیشتر روی پرفروش‌ترین‌ها', 'ar' => 'خصم إضافي 20% اليوم على الأكثر مبيعاً' ),
			array( 'en' => 'Limited stock allocated for this flash window.', 'de' => 'Nur solange der Vorrat für dieses Kurzangebot reicht.', 'fr' => 'Stock limité réservé à cette offre éclair.', 'fa' => 'موجودی محدود ویژه این بازه زمانی.', 'ar' => 'كمية محدودة مخصصة لهذا العرض السريع.' ),
			array( 'en' => 'Claim 20% Off', 'de' => '20 % Rabatt sichern', 'fr' => 'Profiter des -20 %', 'fa' => 'دریافت ۲۰٪ تخفیف', 'ar' => 'احصل على خصم 20%' ),
			array( 'en' => 'Seasonal Occasion Campaign', 'de' => 'Saisonale Anlass-Kampagne', 'fr' => 'Campagne saisonnière', 'fa' => 'کمپین مناسبتی فصلی', 'ar' => 'حملة المناسبة الموسمية' ),
			array( 'en' => 'LIMITED EDITION GIFTING', 'de' => 'EXKLUSIVE GESCHENKAKTION', 'fr' => 'ÉDITION CADEAU LIMITÉE', 'fa' => 'هدیه ویژه مناسبت', 'ar' => 'إصدار هدايا محدود' ),
			array( 'en' => 'Celebrate the Season With Complimentary Gift Wrapping', 'de' => 'Feiern Sie die Saison mit kostenloser Geschenkverpackung', 'fr' => 'Célébrez la saison avec notre emballage cadeau offert', 'fa' => 'جشن فصل با بسته‌بندی کادویی رایگان و شیک', 'ar' => 'احتفل بالموسم مع تغليف هدايا مجاني' ),
			array( 'en' => 'Curated keepsakes & an exclusive 15% privilege for our guests.', 'de' => 'Ausgewählte Stücke & ein exklusiver 15-%-Vorteil für Sie.', 'fr' => 'Des pièces choisies avec 15 % de privilège exclusif.', 'fa' => 'گزیده‌ای خاص همراه با ۱۵٪ امتیاز تخفیف ویژه شما.', 'ar' => 'مختارات مميزة مع خصم حصري 15% لضيوفنا.' ),
			array( 'en' => 'Explore Gift Edit', 'de' => 'Geschenke entdecken', 'fr' => 'Découvrir la sélection', 'fa' => 'مشاهده هدایا', 'ar' => 'استكشف الهدايا' ),
			array( 'en' => 'New Collection Launch', 'de' => 'Neue Kollektion', 'fr' => 'Nouvelle collection', 'fa' => 'رونمایی کلکسیون جدید', 'ar' => 'إطلاق التشكيلة الجديدة' ),
			array( 'en' => 'JUST ARRIVED', 'de' => 'NEU EINGETROFFEN', 'fr' => 'NOUVEAUTÉ', 'fa' => 'تازه‌رسیده', 'ar' => 'وصل حديثاً' ),
			array( 'en' => 'Introducing the Atelier Capsule Collection', 'de' => 'Entdecken Sie die neue Atelier-Kollektion', 'fr' => 'Découvrez la nouvelle collection Atelier', 'fa' => 'معرفی کلکسیون جدید آتلیه', 'ar' => 'نقدم لكم تشكيلة أتيليه الجديدة' ),
			array( 'en' => 'Handpicked new releases available for immediate dispatch.', 'de' => 'Handverlesene Neuheiten sofort versandfertig.', 'fr' => 'Nouveautés sélectionnées, prêtes à être expédiées.', 'fa' => 'جدیدترین مدل‌های دست‌چین‌شده آماده ارسال فوری.', 'ar' => 'إصدارات جديدة مختارة جاهزة للشحن الفوري.' ),
			array( 'en' => 'View Full Collection', 'de' => 'Kollektion ansehen', 'fr' => 'Voir la collection', 'fa' => 'مشاهده کلکسیون کامل', 'ar' => 'عرض التشكيلة الكاملة' ),
			array( 'en' => 'First-Visit Welcome Code', 'de' => 'Willkommensgeschenk', 'fr' => 'Cadeau de bienvenue', 'fa' => 'هدیه خوش‌آمدگویی', 'ar' => 'هدية الترحيب' ),
			array( 'en' => 'WELCOME GIFT', 'de' => 'WILLKOMMENSGESCHENK', 'fr' => 'CADEAU DE BIENVENUE', 'fa' => 'هدیه خوش‌آمدگویی', 'ar' => 'هدية ترحيبية' ),
			array( 'en' => 'Enjoy 10% Off Your First Order', 'de' => '10 % Rabatt auf Ihre erste Bestellung', 'fr' => 'Profitez de -10 % sur votre première commande', 'fa' => '۱۰٪ تخفیف ویژه اولین خرید شما', 'ar' => 'استمتع بخصم 10% على طلبك الأول' ),
			array( 'en' => 'Tap once to copy and queue your privilege automatically.', 'de' => 'Ein Tipp genügt — Code automatisch kopieren & aktivieren.', 'fr' => 'Appuyez une fois pour copier et activer votre remise.', 'fa' => 'با یک کلیک کد تخفیف خودکار کپی و ذخیره می‌شود.', 'ar' => 'اضغط مرة واحدة لنسخ وتفعيل خصمك تلقائياً.' ),
			array( 'en' => 'Apply Welcome Gift', 'de' => 'Willkommensrabatt nutzen', 'fr' => 'Utiliser mon cadeau', 'fa' => 'اعمال هدیه خوش‌آمد', 'ar' => 'تطبيق هدية الترحيب' ),
			array( 'en' => 'Storewide Announcement Bar', 'de' => 'Shop-Ankündigungsleiste', 'fr' => 'Barre d’annonce boutique', 'fa' => 'نوار اطلاع‌رسانی فروشگاه', 'ar' => 'شريط إعلانات المتجر' ),
			array( 'en' => 'LIMITED', 'de' => 'LIMITIERT', 'fr' => 'LIMITÉ', 'fa' => 'محدود', 'ar' => 'محدود' ),
			array( 'en' => 'Complimentary Express Shipping + 15% Off Orders Over $150', 'de' => 'Kostenloser Expressversand + 15 % Rabatt ab 150 €', 'fr' => 'Livraison express offerte + 15 % dès 150 € d’achat', 'fa' => 'ارسال اکسپرس رایگان + ۱۵٪ تخفیف ویژه سفارش‌های بالای مبلغ مشخص', 'ar' => 'شحن سريع مجاني + خصم 15% للطلبات فوق 150' ),
			array( 'en' => 'Visual Poster Popup (Desktop & Mobile)', 'de' => 'Bild-Poster Popup (Desktop & Mobil)', 'fr' => 'Popup Affiche Visuelle (Bureau & Mobile)', 'fa' => 'پاپ‌آپ پوستر تصویری (دسکتاپ و موبایل)', 'ar' => 'نافذة ملصق مرئي (سطح المكتب والجوال)' ),
			array( 'en' => 'Seasonal Visual Poster', 'de' => 'Saisonales Aktions-Poster', 'fr' => 'Affiche promotionnelle saisonnière', 'fa' => 'پوستر مناسبتی فروشگاه', 'ar' => 'ملصق ترويجي موسمي' ),
			array( 'en' => 'Exit-Intent Cart Rescue', 'de' => 'Warenkorb-Retter (Exit-Intent)', 'fr' => 'Sauvetage de panier (Intention de sortie)', 'fa' => 'نجات سبد خرید هنگام خروج', 'ar' => 'إنقاذ السلة عند المغادرة' ),
			array( 'en' => 'WAIT — BEFORE YOU GO', 'de' => 'MOMENT — BEVOR SIE GEHEN', 'fr' => 'ATTENDEZ — AVANT DE PARTIR', 'fa' => 'صبر کنید — پیش از خروج', 'ar' => 'انتظر — قبل أن تغادر' ),
			array( 'en' => 'Complete Your Order Now With 12% Off', 'de' => 'Bestellung jetzt abschließen & 12 % sparen', 'fr' => 'Finalisez votre commande avec 12 % de remise', 'fa' => 'سفارش خود را همین حالا با ۱۲٪ تخفیف تکمیل کنید', 'ar' => 'أكمل طلبك الآن مع خصم 12%' ),
			array( 'en' => 'Apply this exclusive code directly to the items waiting in your bag.', 'de' => 'Lösen Sie diesen exklusiven Code direkt für Ihren Warenkorb ein.', 'fr' => 'Appliquez ce code exclusif directement à votre panier.', 'fa' => 'این کد اختصاصی را مستقیماً روی محصولات سبدتان اعمال کنید.', 'ar' => 'طبّق هذا الكود الحصري مباشرة على المنتجات في سلتك.' ),
			array( 'en' => 'Apply 12% to Cart', 'de' => '12 % im Warenkorb einlösen', 'fr' => 'Appliquer -12 % au panier', 'fa' => 'اعمال ۱۲٪ روی سبد', 'ar' => 'تطبيق 12% على السلة' ),
			array( 'en' => 'Custom Elementor Campaign', 'de' => 'Eigene Elementor-Kampagne', 'fr' => 'Campagne Elementor sur mesure', 'fa' => 'کمپین اختصاصی المنتور', 'ar' => 'حملة إليمينتور مخصصة' ),
		);
	}

	/**
	 * Translate built-in preset strings to target language without ever modifying custom merchant text.
	 */
	public static function smart_localize_preset_text( string $text, string $lang ): string {
		$trimmed = trim( $text );
		if ( '' === $trimmed ) {
			return $text;
		}
		$target = strtolower( substr( trim( $lang ), 0, 2 ) );
		if ( ! in_array( $target, array( 'en', 'de', 'fr', 'fa', 'ar' ), true ) ) {
			$target = 'en';
		}
		foreach ( self::get_preset_translations() as $group ) {
			foreach ( $group as $val ) {
				if ( $val === $trimmed ) {
					return $group[ $target ] ?? ( $group['en'] ?? $text );
				}
			}
		}
		return $text;
	}

	/**
	 * Resolve accurate storefront language during uncached AJAX calls (protecting against admin-profile locale leakage and stale cookies).
	 */
	public static function resolve_storefront_lang( string $cur_url = '', string $posted_lang = '', string $posted_cfg_lang = '' ): string {
		$active_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::get_site_frontend_languages()
			: array( 'en', 'de', 'fr', 'fa' );
		$supported    = array_values( array_unique( array_merge( $active_langs, array( 'en', 'de', 'fr', 'fa', 'ar', 'es', 'it', 'nl', 'tr', 'pt', 'pl', 'ru' ) ) ) );

		// 1. Explicit URL query param (?lang=de), Polylang domain/home prefix, subdomain, or path prefix (/de/, /de-de/, subfolder /shop/de/).
		if ( '' !== $cur_url ) {
			$query_str = (string) wp_parse_url( $cur_url, PHP_URL_QUERY );
			if ( '' !== $query_str ) {
				parse_str( $query_str, $q_args );
				if ( ! empty( $q_args['lang'] ) && is_string( $q_args['lang'] ) ) {
					$ql = strtolower( substr( sanitize_key( $q_args['lang'] ), 0, 2 ) );
					if ( '' !== $ql && 'al' !== $ql && in_array( $ql, $supported, true ) ) {
						return $ql;
					}
				}
			}

			$cur_host = strtolower( (string) wp_parse_url( $cur_url, PHP_URL_HOST ) );
			$cur_path = '/' . ltrim( (string) wp_parse_url( $cur_url, PHP_URL_PATH ), '/' );

			// Match Polylang multi-domain, subdomain, or custom-prefix home URLs (longest matching base wins).
			if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
				$best_slug = '';
				$best_len  = -1;
				foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
					$sl = strtolower( substr( sanitize_key( (string) $slug ), 0, 2 ) );
					if ( '' === $sl ) {
						continue;
					}
					$hurl  = (string) pll_home_url( (string) $slug );
					$hhost = strtolower( (string) wp_parse_url( $hurl, PHP_URL_HOST ) );
					$hpath = '/' . trim( (string) wp_parse_url( $hurl, PHP_URL_PATH ), '/' );
					if ( '' !== $hhost && '' !== $cur_host && $hhost !== $cur_host ) {
						continue;
					}
					$hpath_norm = '/' === $hpath ? '/' : ( $hpath . '/' );
					$cpath_norm = ( '/' === $cur_path ? '/' : rtrim( $cur_path, '/' ) . '/' );
					if ( '/' === $hpath_norm || 0 === stripos( $cpath_norm, $hpath_norm ) ) {
						$score = strlen( $hhost ) * 10 + strlen( $hpath_norm );
						if ( '/' !== $hpath_norm && $score > $best_len ) {
							$best_len  = $score;
							$best_slug = $sl;
						} elseif ( '' !== $hhost && '' === $best_slug && $hhost === $cur_host && count( array_unique( array_map( static function ( $s ) { return strtolower( (string) wp_parse_url( (string) pll_home_url( (string) $s ), PHP_URL_HOST ) ); }, (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) ) ) > 1 ) {
							$best_len  = $score;
							$best_slug = $sl;
						}
					}
				}
				if ( '' !== $best_slug ) {
					return $best_slug;
				}
			}

			if ( '' !== $cur_host && preg_match( '/^([a-z]{2})\./i', $cur_host, $hm ) ) {
				$sub_lang = strtolower( $hm[1] );
				if ( 'wp' !== $sub_lang && in_array( $sub_lang, $supported, true ) ) {
					return $sub_lang;
				}
			}

			$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			$rel_path  = $cur_path;
			if ( '' !== $home_path && 0 === stripos( ltrim( $cur_path, '/' ), $home_path ) ) {
				$rel_path = '/' . ltrim( substr( ltrim( $cur_path, '/' ), strlen( $home_path ) ), '/' );
			}
			foreach ( array( $rel_path, $cur_path ) as $candidate_path ) {
				if ( preg_match( '#^/([a-z]{2})(?:[-_][a-z]{2})?(?:/|$)#i', $candidate_path, $m ) ) {
					$url_lang = strtolower( $m[1] );
					if ( 'wp' !== $url_lang && in_array( $url_lang, $supported, true ) ) {
						return $url_lang;
					}
				}
			}
		}

		// 2. Non-English client-reported page/config language (beats stale/admin-default server locales while preventing broken <html lang="en-US"> from overriding non-EN stores).
		$pl  = strtolower( substr( sanitize_key( $posted_lang ), 0, 2 ) );
		$pcl = strtolower( substr( sanitize_key( $posted_cfg_lang ), 0, 2 ) );
		if ( '' !== $pl && 'al' !== $pl && 'en' !== $pl && in_array( $pl, $supported, true ) ) {
			return $pl;
		}
		if ( '' !== $pcl && 'al' !== $pcl && 'en' !== $pcl && in_array( $pcl, $supported, true ) ) {
			return $pcl;
		}

		// 3. Explicit client-reported English when English is active on site (prevents stale pll_language=de cookies or cached ?lang=de ajaxUrl from showing DE popups on EN pages).
		if ( 'en' === $pl && ( '' === $pcl || 'en' === $pcl ) && in_array( 'en', $active_langs, true ) ) {
			return 'en';
		}

		// 4. Explicit multilingual plugin runtime state, request param, or cookies on admin-ajax.php.
		if ( function_exists( 'pll_current_language' ) ) {
			$pll = pll_current_language( 'slug' );
			if ( is_string( $pll ) && '' !== $pll ) {
				return strtolower( substr( sanitize_key( $pll ), 0, 2 ) );
			}
		}
		if ( defined( 'ICL_LANGUAGE_CODE' ) && is_string( ICL_LANGUAGE_CODE ) && '' !== ICL_LANGUAGE_CODE && 'all' !== ICL_LANGUAGE_CODE ) {
			return strtolower( substr( sanitize_key( ICL_LANGUAGE_CODE ), 0, 2 ) );
		}
		if ( ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_string( $GLOBALS['TRP_LANGUAGE'] ) ) {
			$trp = strtolower( substr( sanitize_key( (string) $GLOBALS['TRP_LANGUAGE'] ), 0, 2 ) );
			if ( '' !== $trp ) {
				return $trp;
			}
		}
		if ( function_exists( 'weglot_get_current_language' ) ) {
			$wg = weglot_get_current_language();
			if ( is_string( $wg ) && '' !== $wg ) {
				return strtolower( substr( sanitize_key( $wg ), 0, 2 ) );
			}
		}
		if ( ! empty( $_REQUEST['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$req = strtolower( substr( sanitize_key( wp_unslash( (string) $_REQUEST['lang'] ) ), 0, 2 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $req ) {
				return $req;
			}
		}
		foreach ( array( 'pll_language', 'wp-wpml_current_language' ) as $ck_name ) {
			if ( ! empty( $_COOKIE[ $ck_name ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$ck = strtolower( substr( sanitize_key( wp_unslash( (string) $_COOKIE[ $ck_name ] ) ), 0, 2 ) );
				if ( '' !== $ck && in_array( $ck, $supported, true ) ) {
					return $ck;
				}
			}
		}

		// 5. True storefront default (never an admin user's profile locale).
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			return Polylang_Compat::get_site_default_lang();
		}
		return 'en';
	}

	/**
	 * Built-in visual themes for Popup Studio.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_themes(): array {
		return array(
			'obsidian_gold'   => array(
				'label'   => __( 'Obsidian Noir & Molten Gold', 'wsp-elementor-product' ),
				'bg'      => '#0E0E13',
				'text'    => '#F8F5EE',
				'muted'   => '#B5AEA3',
				'accent'  => '#D4AF37',
				'is_dark' => true,
			),
			'champagne_ivory' => array(
				'label'   => __( 'Champagne Ivory & Espresso', 'wsp-elementor-product' ),
				'bg'      => '#FAF8F4',
				'text'    => '#1C1917',
				'muted'   => '#6E6459',
				'accent'  => '#B8965A',
				'is_dark' => false,
			),
			'crimson_flash'   => array(
				'label'   => __( 'Crimson Flash & Velvet', 'wsp-elementor-product' ),
				'bg'      => '#1A0E12',
				'text'    => '#FFF7F8',
				'muted'   => '#D8B4BC',
				'accent'  => '#E11D48',
				'is_dark' => true,
			),
			'emerald_luxe'    => array(
				'label'   => __( 'Royal Emerald & Gold', 'wsp-elementor-product' ),
				'bg'      => '#0D2920',
				'text'    => '#F3FAF7',
				'muted'   => '#A3C4B8',
				'accent'  => '#C5A059',
				'is_dark' => true,
			),
			'rose_atelier'    => array(
				'label'   => __( 'Parisian Rose Atelier', 'wsp-elementor-product' ),
				'bg'      => '#FDF7F8',
				'text'    => '#2E1A1E',
				'muted'   => '#7E5E65',
				'accent'  => '#B85D6E',
				'is_dark' => false,
			),
			'glass_frost'     => array(
				'label'   => __( 'Minimal White Gallery', 'wsp-elementor-product' ),
				'bg'      => '#FFFFFF',
				'text'    => '#0F172A',
				'muted'   => '#64748B',
				'accent'  => '#181715',
				'is_dark' => false,
			),
		);
	}

	/**
	 * 9 Curated 1-Click Templates ready to customize for any store event or campaign.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_templates(): array {
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/' );
		return array(
			'black_friday'     => array(
				'template_key'    => 'black_friday',
				'label'           => __( 'Black Friday / Cyber Vault', 'wsp-elementor-product' ),
				'tag'             => __( 'High Impact', 'wsp-elementor-product' ),
				'desc'            => __( 'Dark gold center modal with live countdown, VIP coupon & featured pieces.', 'wsp-elementor-product' ),
				'name'            => __( 'Black Friday VIP Event', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'obsidian_gold',
				'bg_color'        => '#0E0E13',
				'text_color'      => '#F8F5EE',
				'accent_color'    => '#D4AF37',
				'badge_text'      => __( 'BLACK FRIDAY EVENT', 'wsp-elementor-product' ),
				'headline'        => __( 'Private Access: Up to 35% Off Signature Editions', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Unlock archive-rare deals before public release ends.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'Apply Code & Shop', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => 'BFVIP30',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'yes',
				'countdown_mode'  => 'evergreen_hours',
				'countdown_hours' => 48,
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 3,
				'target_pages'    => 'all',
				'max_width_px'    => 680,
			),
			'flash_sale'       => array(
				'template_key'    => 'flash_sale',
				'label'           => __( '24h Flash Deal', 'wsp-elementor-product' ),
				'tag'             => __( 'Urgency', 'wsp-elementor-product' ),
				'desc'            => __( 'Sleek corner card with evergreen countdown timer & 1-click discount code.', 'wsp-elementor-product' ),
				'name'            => __( '24-Hour Flash Sale', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'corner_slide',
				'position'        => 'bottom_start',
				'visual_theme'    => 'crimson_flash',
				'bg_color'        => '#1A0E12',
				'text_color'      => '#FFF7F8',
				'accent_color'    => '#E11D48',
				'badge_text'      => __( 'FLASH DROP · 24H', 'wsp-elementor-product' ),
				'headline'        => __( 'Extra 20% Off Curated Bestsellers Today', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Limited stock allocated for this flash window.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'Claim 20% Off', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => 'FLASH20',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'yes',
				'countdown_mode'  => 'evergreen_hours',
				'countdown_hours' => 24,
				'trigger_type'    => 'scroll_pct',
				'scroll_pct'      => 30,
				'target_pages'    => 'all',
				'max_width_px'    => 420,
			),
			'holiday_occasion' => array(
				'template_key'    => 'holiday_occasion',
				'label'           => __( 'Seasonal / Occasion Gift', 'wsp-elementor-product' ),
				'tag'             => __( 'Occasions', 'wsp-elementor-product' ),
				'desc'            => __( 'Warm champagne showcase ideal for Eid, Nowruz, Valentine’s, Holiday or Anniversary.', 'wsp-elementor-product' ),
				'name'            => __( 'Seasonal Occasion Campaign', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'champagne_ivory',
				'bg_color'        => '#FAF8F4',
				'text_color'      => '#1C1917',
				'accent_color'    => '#B8965A',
				'badge_text'      => __( 'LIMITED EDITION GIFTING', 'wsp-elementor-product' ),
				'headline'        => __( 'Celebrate the Season With Complimentary Gift Wrapping', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Curated keepsakes & an exclusive 15% privilege for our guests.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'Explore Gift Edit', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => 'GIFT15',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'yes',
				'countdown_mode'  => 'evergreen_hours',
				'countdown_hours' => 72,
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 4,
				'target_pages'    => 'all',
				'max_width_px'    => 660,
			),
			'new_arrival'      => array(
				'template_key'    => 'new_arrival',
				'label'           => __( 'New Collection Spotlight', 'wsp-elementor-product' ),
				'tag'             => __( 'Merchandising', 'wsp-elementor-product' ),
				'desc'            => __( 'Highlight newly launched WooCommerce products with instant Add-to-Cart inside the popup.', 'wsp-elementor-product' ),
				'name'            => __( 'New Collection Launch', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'emerald_luxe',
				'bg_color'        => '#0D2920',
				'text_color'      => '#F3FAF7',
				'accent_color'    => '#C5A059',
				'badge_text'      => __( 'JUST ARRIVED', 'wsp-elementor-product' ),
				'headline'        => __( 'Introducing the Atelier Capsule Collection', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Handpicked new releases available for immediate dispatch.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'View Full Collection', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => '',
				'auto_apply_coupon' => 'no',
				'show_countdown'  => 'no',
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 4,
				'target_pages'    => 'home',
				'max_width_px'    => 700,
			),
			'welcome_coupon'   => array(
				'template_key'    => 'welcome_coupon',
				'label'           => __( 'Welcome Guest Gift', 'wsp-elementor-product' ),
				'tag'             => __( 'Conversion', 'wsp-elementor-product' ),
				'desc'            => __( 'Subtle slide-in welcoming first-time visitors with a 1-click welcome code.', 'wsp-elementor-product' ),
				'name'            => __( 'First-Visit Welcome Code', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'corner_slide',
				'position'        => 'bottom_start',
				'visual_theme'    => 'rose_atelier',
				'bg_color'        => '#FDF7F8',
				'text_color'      => '#2E1A1E',
				'accent_color'    => '#B85D6E',
				'badge_text'      => __( 'WELCOME GIFT', 'wsp-elementor-product' ),
				'headline'        => __( 'Enjoy 10% Off Your First Order', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Tap once to copy and queue your privilege automatically.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'Apply Welcome Gift', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => 'WELCOME10',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'no',
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 5,
				'target_audience' => 'guests',
				'max_width_px'    => 400,
			),
			'announcement_bar' => array(
				'template_key'    => 'announcement_bar',
				'label'           => __( 'Sticky Announcement Bar', 'wsp-elementor-product' ),
				'tag'             => __( 'Top / Bottom Bar', 'wsp-elementor-product' ),
				'desc'            => __( 'Slim sticky promo ribbon with coupon pill, countdown & direct CTA.', 'wsp-elementor-product' ),
				'name'            => __( 'Storewide Announcement Bar', 'wsp-elementor-product' ),
				'content_mode'    => 'announcement_bar',
				'placement'       => 'sticky_bar',
				'position'        => 'top_bar',
				'visual_theme'    => 'obsidian_gold',
				'bg_color'        => '#0E0E13',
				'text_color'      => '#F8F5EE',
				'accent_color'    => '#D4AF37',
				'badge_text'      => __( 'LIMITED', 'wsp-elementor-product' ),
				'headline'        => __( 'Complimentary Express Shipping + 15% Off Orders Over $150', 'wsp-elementor-product' ),
				'subheadline'     => '',
				'cta_label'       => __( 'Shop Now', 'wsp-elementor-product' ),
				'cta_url'         => $shop_url,
				'coupon_code'     => 'EXPRESS15',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'yes',
				'countdown_mode'  => 'evergreen_hours',
				'countdown_hours' => 36,
				'trigger_type'    => 'immediate',
				'delay_sec'       => 0,
				'target_pages'    => 'all',
				'max_width_px'    => 1200,
			),
			'image_poster'     => array(
				'template_key'    => 'image_poster',
				'label'           => __( 'Desktop + Mobile Image Poster', 'wsp-elementor-product' ),
				'tag'             => __( 'Pure Visual', 'wsp-elementor-product' ),
				'desc'            => __( 'Upload separate Desktop & Mobile graphic posters with zero text clutter — ideal for custom artwork.', 'wsp-elementor-product' ),
				'name'            => __( 'Visual Poster Popup (Desktop & Mobile)', 'wsp-elementor-product' ),
				'content_mode'    => 'poster_image',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'obsidian_gold',
				'bg_color'        => '#0E0E13',
				'text_color'      => '#FFFFFF',
				'accent_color'    => '#D4AF37',
				'badge_text'      => '',
				'headline'        => __( 'Seasonal Visual Poster', 'wsp-elementor-product' ),
				'subheadline'     => '',
				'cta_label'       => '',
				'cta_url'         => $shop_url,
				'coupon_code'     => '',
				'auto_apply_coupon' => 'no',
				'show_countdown'  => 'no',
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 2,
				'target_pages'    => 'all',
				'poster_aspect'   => 'auto',
				'max_width_px'    => 720,
			),
			'exit_cart_saver'  => array(
				'template_key'    => 'exit_cart_saver',
				'label'           => __( 'Exit-Intent Cart Rescue', 'wsp-elementor-product' ),
				'tag'             => __( 'Cart Saver', 'wsp-elementor-product' ),
				'desc'            => __( 'Triggers only when shoppers with items in cart move to exit, offering an instant incentive.', 'wsp-elementor-product' ),
				'name'            => __( 'Exit-Intent Cart Rescue', 'wsp-elementor-product' ),
				'content_mode'    => 'rich_card',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'glass_frost',
				'bg_color'        => '#FFFFFF',
				'text_color'      => '#0F172A',
				'accent_color'    => '#181715',
				'badge_text'      => __( 'WAIT — BEFORE YOU GO', 'wsp-elementor-product' ),
				'headline'        => __( 'Complete Your Order Now With 12% Off', 'wsp-elementor-product' ),
				'subheadline'     => __( 'Apply this exclusive code directly to the items waiting in your bag.', 'wsp-elementor-product' ),
				'cta_label'       => __( 'Apply 12% to Cart', 'wsp-elementor-product' ),
				'cta_url'         => function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : $shop_url,
				'coupon_code'     => 'SAVE12NOW',
				'auto_apply_coupon' => 'yes',
				'show_countdown'  => 'yes',
				'countdown_mode'  => 'evergreen_hours',
				'countdown_hours' => 2,
				'trigger_type'    => 'exit_intent',
				'target_audience' => 'cart_non_empty',
				'target_pages'    => 'all',
				'max_width_px'    => 540,
			),
			'custom_elementor' => array(
				'template_key'    => 'custom_elementor',
				'label'           => __( 'Custom Elementor Design', 'wsp-elementor-product' ),
				'tag'             => __( 'Builder', 'wsp-elementor-product' ),
				'desc'            => __( 'Render any saved Elementor template inside a modal, corner slide, sticky bar, or teaser pill.', 'wsp-elementor-product' ),
				'name'            => __( 'Custom Elementor Popup', 'wsp-elementor-product' ),
				'content_mode'    => 'custom_elementor',
				'placement'       => 'center_modal',
				'position'        => 'center',
				'visual_theme'    => 'champagne_ivory',
				'bg_color'        => '#FFFFFF',
				'text_color'      => '#1C1917',
				'accent_color'    => '#B8965A',
				'badge_text'      => '',
				'headline'        => __( 'Custom Elementor Campaign', 'wsp-elementor-product' ),
				'subheadline'     => '',
				'cta_label'       => '',
				'cta_url'         => '',
				'coupon_code'     => '',
				'show_countdown'  => 'no',
				'trigger_type'    => 'time_delay',
				'delay_sec'       => 3,
				'target_pages'    => 'all',
				'max_width_px'    => 760,
			),
		);
	}

	/**
	 * Default single campaign schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_campaign_defaults(): array {
		return array(
			'id'                    => '',
			'name'                  => __( 'New Campaign', 'wsp-elementor-product' ),
			'enabled'               => 'yes',
			'priority'              => 50,
			'template_key'          => 'holiday_occasion',
			'content_mode'          => 'rich_card', // rich_card | poster_image | announcement_bar | custom_elementor.
			'placement'             => 'center_modal', // center_modal | corner_slide | sticky_bar | floating_teaser.
			'position'              => 'center', // center | bottom_start | bottom_end | top_start | top_end | top_bar | bottom_bar.
			'visual_theme'          => 'obsidian_gold',
			'bg_color'              => '#0E0E13',
			'text_color'            => '#F8F5EE',
			'accent_color'          => '#D4AF37',
			'badge_text'            => '',
			'headline'              => '',
			'subheadline'           => '',
			'body_text'             => '',
			'cta_label'             => __( 'Shop Now', 'wsp-elementor-product' ),
			'cta_url'               => '',
			'secondary_label'       => '',
			'secondary_url'         => '',
			'teaser_label'          => '',
			'image_desktop_id'      => 0,
			'image_desktop_url'     => '',
			'image_mobile_id'       => 0,
			'image_mobile_url'      => '',
			'poster_aspect'         => 'auto', // auto | 16/9 | 4/5 | 1/1 | 9/16.
			'max_width_px'          => 640,
			'elementor_template_id' => 0,
			'coupon_code'           => '',
			'auto_apply_coupon'     => 'yes',
			'show_countdown'        => 'no',
			'countdown_mode'        => 'evergreen_hours', // fixed_end | evergreen_hours.
			'countdown_hours'       => 24,
			'start_at'              => '',
			'end_at'                => '',
			'product_ids'           => array(),
			'product_layout'        => 'grid', // hero | grid.
			'show_add_to_cart'      => 'yes',
			'trigger_type'          => 'time_delay', // immediate | time_delay | scroll_pct | exit_intent | idle_sec | click_selector.
			'delay_sec'             => 3,
			'scroll_pct'            => 35,
			'idle_sec'              => 15,
			'trigger_selector'      => '',
			'target_pages'          => 'all', // all | home | shop | product | cart | custom_urls.
			'target_url_patterns'   => '',
			'target_categories'     => array(),
			'target_audience'       => 'all', // all | guests | logged_in | cart_non_empty | cart_empty.
			'device'                => 'all', // all | desktop | mobile.
			'lang'                  => 'all',
			'dismiss_mode'          => 'hours', // hours | days | session | once_ever.
			'cooldown_hours'        => 24,
			'hide_after_convert'    => 'yes',
			'suppress_nudge'        => 'yes',
			'created_at'            => 0,
			'updated_at'            => 0,
		);
	}

	/**
	 * Sanitize one campaign record safely.
	 *
	 * @param array<string, mixed> $raw Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_campaign( array $raw ): array {
		$d   = self::get_campaign_defaults();
		$id  = sanitize_key( (string) ( $raw['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = 'cmp_' . substr( md5( uniqid( 'wsp', true ) ), 0, 10 );
		}

		$content_mode = sanitize_key( (string) ( $raw['content_mode'] ?? $d['content_mode'] ) );
		if ( ! in_array( $content_mode, array( 'rich_card', 'poster_image', 'announcement_bar', 'custom_elementor' ), true ) ) {
			$content_mode = 'rich_card';
		}

		$placement = sanitize_key( (string) ( $raw['placement'] ?? $d['placement'] ) );
		if ( ! in_array( $placement, array( 'center_modal', 'corner_slide', 'sticky_bar', 'floating_teaser' ), true ) ) {
			$placement = 'center_modal';
		}

		$position = sanitize_key( (string) ( $raw['position'] ?? $d['position'] ) );
		if ( ! in_array( $position, array( 'center', 'bottom_start', 'bottom_end', 'top_start', 'top_end', 'top_bar', 'bottom_bar' ), true ) ) {
			$position = ( 'sticky_bar' === $placement ) ? 'top_bar' : ( 'center_modal' === $placement ? 'center' : 'bottom_start' );
		}

		$theme = sanitize_key( (string) ( $raw['visual_theme'] ?? $d['visual_theme'] ) );
		$valid_themes = array_merge( array_keys( self::get_themes() ), array( 'custom' ) );
		if ( ! in_array( $theme, $valid_themes, true ) ) {
			$theme = 'obsidian_gold';
		}

		$bg_color     = sanitize_hex_color( (string) ( $raw['bg_color'] ?? '' ) ) ?: $d['bg_color'];
		$text_color   = sanitize_hex_color( (string) ( $raw['text_color'] ?? '' ) ) ?: $d['text_color'];
		$accent_color = sanitize_hex_color( (string) ( $raw['accent_color'] ?? '' ) ) ?: $d['accent_color'];

		$trig = sanitize_key( (string) ( $raw['trigger_type'] ?? $d['trigger_type'] ) );
		if ( ! in_array( $trig, array( 'immediate', 'time_delay', 'scroll_pct', 'exit_intent', 'idle_sec', 'click_selector' ), true ) ) {
			$trig = 'time_delay';
		}

		$tpages = sanitize_key( (string) ( $raw['target_pages'] ?? $d['target_pages'] ) );
		if ( ! in_array( $tpages, array( 'all', 'home', 'shop', 'product', 'cart', 'custom_urls' ), true ) ) {
			$tpages = 'all';
		}

		$taud = sanitize_key( (string) ( $raw['target_audience'] ?? $d['target_audience'] ) );
		if ( ! in_array( $taud, array( 'all', 'guests', 'logged_in', 'cart_non_empty', 'cart_empty' ), true ) ) {
			$taud = 'all';
		}

		$dev = sanitize_key( (string) ( $raw['device'] ?? 'all' ) );
		if ( ! in_array( $dev, array( 'all', 'desktop', 'mobile' ), true ) ) {
			$dev = 'all';
		}

		$dmode = sanitize_key( (string) ( $raw['dismiss_mode'] ?? 'hours' ) );
		if ( ! in_array( $dmode, array( 'hours', 'days', 'session', 'once_ever' ), true ) ) {
			$dmode = 'hours';
		}

		$aspect = (string) ( $raw['poster_aspect'] ?? 'auto' );
		if ( ! in_array( $aspect, array( 'auto', '16/9', '4/5', '1/1', '9/16' ), true ) ) {
			$aspect = 'auto';
		}

		$cd_mode = sanitize_key( (string) ( $raw['countdown_mode'] ?? 'evergreen_hours' ) );
		if ( ! in_array( $cd_mode, array( 'fixed_end', 'evergreen_hours' ), true ) ) {
			$cd_mode = 'evergreen_hours';
		}

		$raw_pids = $raw['product_ids'] ?? array();
		if ( is_string( $raw_pids ) ) {
			$raw_pids = explode( ',', $raw_pids );
		}
		$pids = array_values( array_unique( array_filter( array_map( 'absint', (array) $raw_pids ) ) ) );
		$pids = array_slice( $pids, 0, 8 );

		$raw_cats = $raw['target_categories'] ?? array();
		if ( is_string( $raw_cats ) ) {
			$raw_cats = explode( ',', $raw_cats );
		}
		$tcats = array_values( array_unique( array_filter( array_map( 'absint', (array) $raw_cats ) ) ) );

		$desk_id  = absint( $raw['image_desktop_id'] ?? 0 );
		$desk_url = esc_url_raw( (string) ( $raw['image_desktop_url'] ?? '' ) );
		if ( $desk_id > 0 && '' === $desk_url ) {
			$u = wp_get_attachment_image_url( $desk_id, 'full' );
			if ( $u ) {
				$desk_url = $u;
			}
		}

		$mob_id  = absint( $raw['image_mobile_id'] ?? 0 );
		$mob_url = esc_url_raw( (string) ( $raw['image_mobile_url'] ?? '' ) );
		if ( $mob_id > 0 && '' === $mob_url ) {
			$u = wp_get_attachment_image_url( $mob_id, 'full' );
			if ( $u ) {
				$mob_url = $u;
			}
		}

		$raw_lang = strtolower( trim( sanitize_key( (string) ( $raw['lang'] ?? 'all' ) ) ) );
		$c_lang   = ( '' === $raw_lang || 'all' === $raw_lang ) ? 'all' : substr( $raw_lang, 0, 2 );
		$now      = time();

		$camp = array(
			'id'                    => $id,
			'name'                  => sanitize_text_field( (string) ( $raw['name'] ?? $d['name'] ) ) ?: $d['name'],
			'enabled'               => ( ! empty( $raw['enabled'] ) && 'no' !== $raw['enabled'] ) ? 'yes' : 'no',
			'priority'              => max( 1, min( 100, (int) ( $raw['priority'] ?? 50 ) ) ),
			'template_key'          => sanitize_key( (string) ( $raw['template_key'] ?? 'holiday_occasion' ) ),
			'content_mode'          => $content_mode,
			'placement'             => $placement,
			'position'              => $position,
			'visual_theme'          => $theme,
			'bg_color'              => $bg_color,
			'text_color'            => $text_color,
			'accent_color'          => $accent_color,
			'badge_text'            => sanitize_text_field( (string) ( $raw['badge_text'] ?? '' ) ),
			'headline'              => sanitize_text_field( (string) ( $raw['headline'] ?? '' ) ),
			'subheadline'           => sanitize_text_field( (string) ( $raw['subheadline'] ?? '' ) ),
			'body_text'             => wp_kses_post( (string) ( $raw['body_text'] ?? '' ) ),
			'cta_label'             => sanitize_text_field( (string) ( $raw['cta_label'] ?? '' ) ),
			'cta_url'               => esc_url_raw( (string) ( $raw['cta_url'] ?? '' ) ),
			'secondary_label'       => sanitize_text_field( (string) ( $raw['secondary_label'] ?? '' ) ),
			'secondary_url'         => esc_url_raw( (string) ( $raw['secondary_url'] ?? '' ) ),
			'teaser_label'          => sanitize_text_field( (string) ( $raw['teaser_label'] ?? '' ) ),
			'image_desktop_id'      => $desk_id,
			'image_desktop_url'     => $desk_url,
			'image_mobile_id'       => $mob_id,
			'image_mobile_url'      => $mob_url,
			'poster_aspect'         => $aspect,
			'max_width_px'          => max( 300, min( 1280, (int) ( $raw['max_width_px'] ?? 640 ) ) ),
			'elementor_template_id' => absint( $raw['elementor_template_id'] ?? 0 ),
			'coupon_code'           => sanitize_text_field( trim( (string) ( $raw['coupon_code'] ?? '' ) ) ),
			'auto_apply_coupon'     => ( ! empty( $raw['auto_apply_coupon'] ) && 'no' !== $raw['auto_apply_coupon'] ) ? 'yes' : 'no',
			'show_countdown'        => ( ! empty( $raw['show_countdown'] ) && 'no' !== $raw['show_countdown'] ) ? 'yes' : 'no',
			'countdown_mode'        => $cd_mode,
			'countdown_hours'       => max( 1, min( 720, (int) ( $raw['countdown_hours'] ?? 24 ) ) ),
			'start_at'              => sanitize_text_field( (string) ( $raw['start_at'] ?? '' ) ),
			'end_at'                => sanitize_text_field( (string) ( $raw['end_at'] ?? '' ) ),
			'product_ids'           => $pids,
			'product_layout'        => in_array( (string) ( $raw['product_layout'] ?? 'grid' ), array( 'hero', 'grid' ), true ) ? (string) $raw['product_layout'] : 'grid',
			'show_add_to_cart'      => ( ! empty( $raw['show_add_to_cart'] ) && 'no' !== $raw['show_add_to_cart'] ) ? 'yes' : 'no',
			'trigger_type'          => $trig,
			'delay_sec'             => max( 0, min( 120, (int) ( $raw['delay_sec'] ?? 3 ) ) ),
			'scroll_pct'            => max( 5, min( 95, (int) ( $raw['scroll_pct'] ?? 35 ) ) ),
			'idle_sec'              => max( 3, min( 300, (int) ( $raw['idle_sec'] ?? 15 ) ) ),
			'trigger_selector'      => sanitize_text_field( (string) ( $raw['trigger_selector'] ?? '' ) ),
			'target_pages'          => $tpages,
			'target_url_patterns'   => sanitize_textarea_field( (string) ( $raw['target_url_patterns'] ?? '' ) ),
			'target_categories'     => $tcats,
			'target_audience'       => $taud,
			'device'                => $dev,
			'lang'                  => $c_lang,
			'dismiss_mode'          => $dmode,
			'cooldown_hours'        => max( 1, min( 720, (int) ( $raw['cooldown_hours'] ?? 24 ) ) ),
			'hide_after_convert'    => ( ! empty( $raw['hide_after_convert'] ) && 'no' !== $raw['hide_after_convert'] ) ? 'yes' : 'no',
			'suppress_nudge'        => ( ! empty( $raw['suppress_nudge'] ) && 'no' !== $raw['suppress_nudge'] ) ? 'yes' : 'no',
			'created_at'            => ! empty( $raw['created_at'] ) ? absint( $raw['created_at'] ) : $now,
			'updated_at'            => $now,
		);

		// Translations written by AI_Copywriter::translate_popup(). Kept here so
		// the storefront can serve real copy instead of guessing from the preset
		// dictionary on every request.
		$copy = array();
		if ( isset( $raw['copy_i18n'] ) && is_array( $raw['copy_i18n'] ) ) {
			foreach ( $raw['copy_i18n'] as $lang => $fields ) {
				$lang = strtolower( substr( sanitize_key( (string) $lang ), 0, 2 ) );
				if ( '' === $lang || ! is_array( $fields ) ) {
					continue;
				}
				$clean = array();
				foreach ( array( 'title', 'headline', 'subtitle', 'cta' ) as $field ) {
					if ( isset( $fields[ $field ] ) && '' !== (string) $fields[ $field ] ) {
						$clean[ $field ] = sanitize_text_field( (string) $fields[ $field ] );
					}
				}
				if ( ! empty( $clean ) ) {
					$copy[ $lang ] = $clean;
				}
			}
		}
		$camp['copy_i18n'] = $copy;
		return $camp;
	}

	/**
	 * Fetch all saved campaigns sorted by priority descending, then updated_at descending.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_campaigns(): array {
		if ( null !== self::$campaigns_cache ) {
			return self::$campaigns_cache;
		}
		$saved = get_option( self::OPTION_CAMPAIGNS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$list = array();
		foreach ( $saved as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$list[] = array_merge( self::get_campaign_defaults(), $item );
			}
		}
		usort(
			$list,
			static function ( array $a, array $b ): int {
				$pa = (int) ( $a['priority'] ?? 50 );
				$pb = (int) ( $b['priority'] ?? 50 );
				if ( $pa !== $pb ) {
					return $pb <=> $pa;
				}
				return (int) ( $b['updated_at'] ?? 0 ) <=> (int) ( $a['updated_at'] ?? 0 );
			}
		);
		self::$campaigns_cache = $list;
		return self::$campaigns_cache;
	}

	/**
	 * Purge page and object caches across popular WordPress cache plugins (LiteSpeed Cache, WP Rocket, etc.)
	 * so newly saved or toggled Popup Studio campaigns appear immediately on cached storefront pages.
	 */
	public static function purge_store_caches(): void {
		try {
			if ( has_action( 'litespeed_purge_all' ) ) {
				do_action( 'litespeed_purge_all', 'Veltron Popup Studio campaign updated' );
			}
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
			}
			if ( function_exists( 'w3tc_flush_posts' ) ) {
				w3tc_flush_posts();
			}
			if ( function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
			}
			if ( function_exists( 'wpfc_clear_all_cache' ) ) {
				wpfc_clear_all_cache( true );
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache();
			}
			if ( class_exists( '\\Breeze_PurgeCache' ) && method_exists( '\\Breeze_PurgeCache', 'breeze_cache_flush' ) ) {
				\Breeze_PurgeCache::breeze_cache_flush();
			}
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
		} catch ( \Throwable $e ) {
			// Best-effort cache purge; never block admin saves.
		}
	}

	/**
	 * Persist campaigns cleanly and flush page caches.
	 *
	 * @param array<int, array<string, mixed>> $campaigns Campaign list.
	 */
	public static function save_campaigns( array $campaigns ): void {
		update_option( self::OPTION_CAMPAIGNS, array_values( $campaigns ), false );
		self::$campaigns_cache = null;
		self::purge_store_caches();
	}

	/**
	 * Format human-readable WordPress store timezone label (e.g. `Europe/Berlin (UTC+01:00)`).
	 */
	public static function get_store_timezone_label(): string {
		try {
			$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			$dt     = new \DateTimeImmutable( 'now', $tz );
			$offset = $dt->getOffset();
			$sign   = $offset >= 0 ? '+' : '-';
			$abs    = abs( $offset );
			$hrs    = (int) floor( $abs / 3600 );
			$mins   = (int) floor( ( $abs % 3600 ) / 60 );
			$utc_str = sprintf( 'UTC%s%02d:%02d', $sign, $hrs, $mins );
			$tz_name = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : $tz->getName();
			if ( '' === $tz_name || false !== strpos( $tz_name, $sign ) || 'UTC' === $tz_name ) {
				return 'UTC' === $tz_name ? 'UTC+00:00' : $utc_str;
			}
			return $tz_name . ' (' . $utc_str . ')';
		} catch ( \Throwable $e ) {
			return 'UTC';
		}
	}

	/**
	 * Compute accurate live/scheduled/expired/paused state for a campaign against store timezone.
	 *
	 * @param array<string, mixed> $c Campaign data.
	 * @return array<string, mixed>
	 */
	public static function get_campaign_status( array $c ): array {
		$now      = time();
		$enabled  = ( 'yes' === ( $c['enabled'] ?? 'no' ) );
		$start_ts = self::parse_schedule_ts( (string) ( $c['start_at'] ?? '' ) );
		$end_ts   = self::parse_schedule_ts( (string) ( $c['end_at'] ?? '' ) );
		$tz_lbl   = self::get_store_timezone_label();

		if ( ! $enabled ) {
			return array(
				'state'    => 'paused',
				'label'    => __( 'Paused', 'wsp-elementor-product' ),
				'detail'   => __( 'Disabled — toggle Activate to publish.', 'wsp-elementor-product' ),
				'start_ts' => $start_ts,
				'end_ts'   => $end_ts,
			);
		}
		if ( $start_ts > 0 && $now < $start_ts ) {
			$diff  = $start_ts - $now;
			$days  = (int) floor( $diff / 86400 );
			$hours = (int) floor( ( $diff % 86400 ) / 3600 );
			$mins  = max( 1, (int) floor( ( $diff % 3600 ) / 60 ) );
			$wait  = $days > 0
				? sprintf( '%dd %dh', $days, $hours )
				: ( $hours > 0 ? sprintf( '%dh %dm', $hours, $mins ) : sprintf( '%dm', $mins ) );
			$start_fmt = function_exists( 'wp_date' ) ? wp_date( 'M j, H:i', $start_ts ) : gmdate( 'M j, H:i', $start_ts );
			return array(
				'state'    => 'scheduled',
				'label'    => __( 'Scheduled', 'wsp-elementor-product' ),
				'detail'   => sprintf(
					/* translators: 1: countdown wait string, 2: formatted start date, 3: store timezone */
					__( 'Starts in %1$s (%2$s · %3$s)', 'wsp-elementor-product' ),
					$wait,
					$start_fmt,
					$tz_lbl
				),
				'start_ts' => $start_ts,
				'end_ts'   => $end_ts,
			);
		}
		if ( $end_ts > 0 && $now >= $end_ts ) {
			$end_fmt = function_exists( 'wp_date' ) ? wp_date( 'M j, H:i', $end_ts ) : gmdate( 'M j, H:i', $end_ts );
			return array(
				'state'    => 'expired',
				'label'    => __( 'Expired', 'wsp-elementor-product' ),
				'detail'   => sprintf(
					/* translators: 1: formatted end date, 2: store timezone */
					__( 'Ended %1$s (%2$s)', 'wsp-elementor-product' ),
					$end_fmt,
					$tz_lbl
				),
				'start_ts' => $start_ts,
				'end_ts'   => $end_ts,
			);
		}
		return array(
			'state'    => 'live',
			'label'    => __( 'Live', 'wsp-elementor-product' ),
			'detail'   => __( 'Active on storefront now', 'wsp-elementor-product' ),
			'start_ts' => $start_ts,
			'end_ts'   => $end_ts,
		);
	}

	/**
	 * Return true when at least one campaign is live now (or within optional lookahead window for page caches).
	 *
	 * @param int $lookahead_sec Optional lookahead window in seconds (0 = live right now only).
	 */
	public static function has_active_campaigns( int $lookahead_sec = 0 ): bool {
		$now = time();
		foreach ( self::get_campaigns() as $c ) {
			if ( 'yes' !== ( $c['enabled'] ?? 'no' ) ) {
				continue;
			}
			$start = self::parse_schedule_ts( (string) ( $c['start_at'] ?? '' ) );
			$end   = self::parse_schedule_ts( (string) ( $c['end_at'] ?? '' ) );
			if ( $end > 0 && $now >= $end ) {
				continue;
			}
			if ( $start > 0 && ( $now + max( 0, $lookahead_sec ) ) < $start ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * Return true when storefront should load deferred Popup Studio watcher (live campaigns, <24h scheduled, or admin live preview).
	 */
	public static function should_load_storefront_runtime(): bool {
		if ( ! empty( $_GET['wsp_preview_popup'] ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		return self::has_active_campaigns( DAY_IN_SECONDS );
	}

	/**
	 * Count active campaigns.
	 */
	public static function count_active_campaigns(): int {
		$count = 0;
		foreach ( self::get_campaigns() as $c ) {
			$st = self::get_campaign_status( $c );
			if ( 'live' === $st['state'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Count currently scheduled campaigns waiting for a future start time.
	 */
	public static function count_scheduled_campaigns(): int {
		$count = 0;
		foreach ( self::get_campaigns() as $c ) {
			$st = self::get_campaign_status( $c );
			if ( 'scheduled' === $st['state'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Parse `YYYY-MM-DDTHH:MM` schedule string in WordPress site timezone to UTC Unix timestamp.
	 */
	public static function parse_schedule_ts( string $val ): int {
		$val = trim( $val );
		if ( '' === $val ) {
			return 0;
		}
		try {
			$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			foreach ( array( 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i' ) as $fmt ) {
				$dt = \DateTimeImmutable::createFromFormat( $fmt, $val, $tz );
				if ( $dt instanceof \DateTimeImmutable ) {
					return $dt->getTimestamp();
				}
			}
			$dt_any = new \DateTimeImmutable( $val, $tz );
			return $dt_any->getTimestamp();
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * Check whether a storefront URL matches any active site homepage (supports Polylang `/de/`, `/en/`, WPML, and trailing slashes).
	 */
	private static function is_matching_home_url( string $cur_url ): bool {
		if ( '' === $cur_url ) {
			return false;
		}
		$cur_parts = wp_parse_url( $cur_url );
		if ( ! is_array( $cur_parts ) ) {
			return false;
		}
		$cur_path = '/' . trim( (string) ( $cur_parts['path'] ?? '/' ), '/' );
		$homes    = array( home_url( '/' ) );
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$homes[] = Polylang_Compat::home_url();
		}
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
			foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
				$h = pll_home_url( (string) $slug );
				if ( is_string( $h ) && '' !== $h ) {
					$homes[] = $h;
				}
			}
		}
		foreach ( array_unique( $homes ) as $hurl ) {
			$hp = wp_parse_url( (string) $hurl );
			if ( is_array( $hp ) ) {
				$hpath = '/' . trim( (string) ( $hp['path'] ?? '/' ), '/' );
				if ( $cur_path === $hpath ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Fetch aggregate campaign analytics.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function get_stats(): array {
		$s = get_option( self::OPTION_STATS, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Increment one campaign metric cleanly.
	 */
	public static function increment_stat( string $campaign_id, string $event ): void {
		$campaign_id = sanitize_key( $campaign_id );
		if ( '' === $campaign_id || ! in_array( $event, array( 'impressions', 'clicks', 'conversions', 'closes' ), true ) ) {
			return;
		}
		$stats = self::get_stats();
		if ( ! isset( $stats[ $campaign_id ] ) || ! is_array( $stats[ $campaign_id ] ) ) {
			$stats[ $campaign_id ] = array( 'impressions' => 0, 'clicks' => 0, 'conversions' => 0, 'closes' => 0 );
		}
		$stats[ $campaign_id ][ $event ] = (int) ( $stats[ $campaign_id ][ $event ] ?? 0 ) + 1;
		update_option( self::OPTION_STATS, $stats, false );
	}

	/**
	 * Evaluate & return eligible popup/announcement campaigns for current page/visitor context (lazy AJAX).
	 */
	public static function ajax_get_active_popups(): void {
		$ob_level = ob_get_level();
		ob_start();
		try {
			Polylang_Compat::maybe_reload_domain();
			$campaigns = self::get_campaigns();
			if ( empty( $campaigns ) ) {
				while ( ob_get_level() > $ob_level ) {
					ob_end_clean();
				}
				wp_send_json_success( array( 'campaigns' => array() ) );
			}

			$now        = time();
			$cur_url    = isset( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['current_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$page_lang  = isset( $_POST['page_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['page_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cfg_lang   = isset( $_POST['cfg_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['cfg_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$lang       = self::resolve_storefront_lang( $cur_url, $page_lang, $cfg_lang );
			$is_front   = ( ! empty( $_POST['is_front'] ) && '1' === (string) wp_unslash( $_POST['is_front'] ) ) || self::is_matching_home_url( $cur_url ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$is_shop    = ! empty( $_POST['is_shop'] ) && '1' === (string) wp_unslash( $_POST['is_shop'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$is_prod    = ! empty( $_POST['is_product'] ) && '1' === (string) wp_unslash( $_POST['is_product'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$is_cat     = ! empty( $_POST['is_category'] ) && '1' === (string) wp_unslash( $_POST['is_category'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$is_cart    = ! empty( $_POST['is_cart'] ) && '1' === (string) wp_unslash( $_POST['is_cart'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cat_csv    = isset( $_POST['cat_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$page_cats  = array_filter( array_map( 'absint', explode( ',', $cat_csv ) ) );
			$logged_in  = is_user_logged_in();
			$preview_id = '';
			if ( ! empty( $_POST['preview_id'] ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$preview_id = sanitize_key( wp_unslash( (string) $_POST['preview_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}

			// Live WooCommerce cart count check (prefer real session if loaded, fallback to client-reported count).
			$cart_count = isset( $_POST['cart_count'] ) ? absint( wp_unslash( $_POST['cart_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$cart_count = (int) WC()->cart->get_cart_contents_count();
			}

			$eligible = array();
			foreach ( $campaigns as $c ) {
				$is_preview_match = ( '' !== $preview_id && $preview_id === (string) ( $c['id'] ?? '' ) );
				$c_lang_raw       = strtolower( trim( (string) ( $c['lang'] ?? 'all' ) ) );
				$c_lang           = ( '' !== $c_lang_raw && 'all' !== $c_lang_raw ) ? substr( $c_lang_raw, 0, 2 ) : 'all';
				$ui_lang          = ( 'all' !== $c_lang ) ? $c_lang : $lang;

				if ( ! $is_preview_match ) {
					if ( 'yes' !== ( $c['enabled'] ?? 'no' ) ) {
						continue;
					}
					// Schedule check.
					$start_ts = self::parse_schedule_ts( (string) ( $c['start_at'] ?? '' ) );
					$end_ts   = self::parse_schedule_ts( (string) ( $c['end_at'] ?? '' ) );
					if ( $start_ts > 0 && $now < $start_ts ) {
						continue;
					}
					if ( $end_ts > 0 && $now >= $end_ts ) {
						continue;
					}

					// Language targeting.
					if ( 'all' !== $c_lang && strtolower( substr( $lang, 0, 2 ) ) !== $c_lang ) {
						continue;
					}

					// Audience targeting.
					$aud = (string) ( $c['target_audience'] ?? 'all' );
					if ( 'guests' === $aud && $logged_in ) {
						continue;
					}
					if ( 'logged_in' === $aud && ! $logged_in ) {
						continue;
					}
					if ( 'cart_non_empty' === $aud && $cart_count <= 0 ) {
						continue;
					}
					if ( 'cart_empty' === $aud && $cart_count > 0 ) {
						continue;
					}

					// Page targeting.
					$tpage = (string) ( $c['target_pages'] ?? 'all' );
					if ( 'home' === $tpage && ! $is_front ) {
						continue;
					}
					if ( 'shop' === $tpage && ! ( $is_shop || $is_cat ) ) {
						continue;
					}
					if ( 'product' === $tpage && ! $is_prod ) {
						continue;
					}
					if ( 'cart' === $tpage && ! $is_cart ) {
						continue;
					}
					if ( 'custom_urls' === $tpage ) {
						$patterns = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $c['target_url_patterns'] ?? '' ) ) ) );
						$matched  = false;
						foreach ( $patterns as $pat ) {
							if ( '' !== $pat && false !== stripos( $cur_url, $pat ) ) {
								$matched = true;
								break;
							}
						}
						if ( ! $matched ) {
							continue;
						}
					}

					// Optional category targeting (applies on product/category pages when categories configured).
					$tcats = array_filter( array_map( 'absint', (array) ( $c['target_categories'] ?? array() ) ) );
					if ( ! empty( $tcats ) ) {
						if ( empty( $page_cats ) || ! array_intersect( $tcats, $page_cats ) ) {
							continue;
						}
					}
				} else {
					$end_ts = self::parse_schedule_ts( (string) ( $c['end_at'] ?? '' ) );
				}

				// Resolve fresh media URLs.
				$desk_id  = absint( $c['image_desktop_id'] ?? 0 );
				$desk_url = (string) ( $c['image_desktop_url'] ?? '' );
				if ( $desk_id > 0 ) {
					$u = wp_get_attachment_image_url( $desk_id, 'full' );
					if ( $u ) {
						$desk_url = (string) $u;
					}
				}
				$mob_id  = absint( $c['image_mobile_id'] ?? 0 );
				$mob_url = (string) ( $c['image_mobile_url'] ?? '' );
				if ( $mob_id > 0 ) {
					$u = wp_get_attachment_image_url( $mob_id, 'full' );
					if ( $u ) {
						$mob_url = (string) $u;
					}
				}

				// Skip poster campaigns with zero artwork so broken empty popups never show.
				if ( 'poster_image' === $c['content_mode'] && '' === $desk_url && '' === $mob_url ) {
					continue;
				}

				// Linked WooCommerce product payloads.
				$products_payload = array();
				foreach ( (array) ( $c['product_ids'] ?? array() ) as $raw_pid ) {
					$pid = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( absint( $raw_pid ), $ui_lang ) : absint( $raw_pid );
					if ( $pid <= 0 || ! function_exists( 'wc_get_product' ) ) {
						continue;
					}
					$prod = wc_get_product( $pid );
					if ( ! ( $prod instanceof \WC_Product ) || 'publish' !== $prod->get_status() || ! $prod->is_visible() ) {
						continue;
					}
					$img_id    = $prod->get_image_id();
					$price_txt = html_entity_decode( Plugin::clean_price_text( (string) $prod->get_price_html() ), ENT_QUOTES, 'UTF-8' );
					$reg_txt   = '';
					if ( $prod->is_on_sale() && $prod->is_type( 'simple' ) && '' !== (string) $prod->get_regular_price() ) {
						$cur_disp = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $prod ) : (float) $prod->get_price();
						$reg_disp = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $prod, array( 'price' => $prod->get_regular_price() ) ) : (float) $prod->get_regular_price();
						$price_txt = html_entity_decode( Plugin::clean_price_text( (string) wc_price( $cur_disp ) ), ENT_QUOTES, 'UTF-8' );
						if ( $reg_disp > $cur_disp ) {
							$reg_txt = html_entity_decode( Plugin::clean_price_text( (string) wc_price( $reg_disp ) ), ENT_QUOTES, 'UTF-8' );
						}
					}
					$can_atc = ( 'yes' === ( $c['show_add_to_cart'] ?? 'yes' ) )
						&& $prod->is_type( 'simple' )
						&& $prod->is_purchasable()
						&& $prod->is_in_stock();

					$products_payload[] = array(
						'id'           => (int) $prod->get_id(),
						'title'        => $prod->get_name(),
						'url'          => $prod->get_permalink(),
						'image'        => $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : (string) wc_placeholder_img_src( 'medium' ),
						'price'        => $price_txt,
						'regularPrice' => $reg_txt,
						'canAtc'       => $can_atc,
						'atcUrl'       => $can_atc ? (string) $prod->add_to_cart_url() : $prod->get_permalink(),
						'sku'          => (string) $prod->get_sku(),
					);
				}

				// Custom Elementor template rendering if selected.
				$custom_html = '';
				$tpl_css_url = '';
				if ( 'custom_elementor' === $c['content_mode'] && ! empty( $c['elementor_template_id'] ) ) {
					$tpl_id         = absint( $c['elementor_template_id'] );
					$translated_tpl = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( $tpl_id, $ui_lang ) : $tpl_id;
					$tpl_post       = get_post( $translated_tpl );
					if ( $tpl_post instanceof \WP_Post && 'elementor_library' === $tpl_post->post_type && 'publish' === $tpl_post->post_status ) {
						// Expose first linked product for `[wsp_nudge_product_*]` shortcodes inside Elementor template.
						if ( ! empty( $c['product_ids'][0] ) && function_exists( 'wc_get_product' ) ) {
							$hp_id = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( absint( $c['product_ids'][0] ), $ui_lang ) : absint( $c['product_ids'][0] );
							$hp    = wc_get_product( $hp_id );
							if ( $hp instanceof \WC_Product ) {
								$GLOBALS['wsp_nudge_product'] = $hp;
							}
						}
						if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->frontend ) ) {
							$custom_html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $translated_tpl, true );
							if ( class_exists( '\\Elementor\\Core\\Files\\CSS\\Post' ) ) {
								$css_file = \Elementor\Core\Files\CSS\Post::create( $translated_tpl );
								if ( $css_file && method_exists( $css_file, 'get_url' ) ) {
									$tpl_css_url = (string) $css_file->get_url();
								}
							}
						} else {
							$custom_html = apply_filters( 'the_content', $tpl_post->post_content );
						}
						unset( $GLOBALS['wsp_nudge_product'] );
					}
					if ( '' === trim( $custom_html ) ) {
						continue;
					}
				}

				$themes = self::get_themes();
				$t_def  = $themes[ $c['visual_theme'] ] ?? array();
				$bg     = ( 'custom' === $c['visual_theme'] || empty( $t_def['bg'] ) ) ? (string) $c['bg_color'] : (string) $t_def['bg'];
				$txt    = ( 'custom' === $c['visual_theme'] || empty( $t_def['text'] ) ) ? (string) $c['text_color'] : (string) $t_def['text'];
				$acc    = ( 'custom' === $c['visual_theme'] || empty( $t_def['accent'] ) ) ? (string) $c['accent_color'] : (string) $t_def['accent'];
				$muted  = ! empty( $t_def['muted'] ) ? (string) $t_def['muted'] : ( Industry_Presets::is_dark( $bg ) ? '#B5AEA3' : '#6E6459' );
				$btn_tx = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::best_text_contrast( $acc ) : '#FFFFFF';
				// A saved translation always beats the preset guess: it was written
				// deliberately for this campaign, in this language.
				$saved_copy = array();
				if ( isset( $c['copy_i18n'][ $ui_lang ] ) && is_array( $c['copy_i18n'][ $ui_lang ] ) ) {
					$saved_copy = $c['copy_i18n'][ $ui_lang ];
				}
				$badge_out  = self::smart_localize_preset_text( (string) $c['badge_text'], $ui_lang );
				$head_out   = ! empty( $saved_copy['headline'] ) ? (string) $saved_copy['headline'] : self::smart_localize_preset_text( (string) $c['headline'], $ui_lang );
				$sub_out    = ! empty( $saved_copy['subheadline'] ) ? (string) $saved_copy['subheadline'] : self::smart_localize_preset_text( (string) $c['subheadline'], $ui_lang );
				$cta_out    = ! empty( $saved_copy['cta_label'] ) ? (string) $saved_copy['cta_label'] : self::smart_localize_preset_text( (string) $c['cta_label'], $ui_lang );
				$teaser_raw = (string) $c['teaser_label'] ?: $badge_out;
				$teaser_out = $teaser_raw ? self::smart_localize_preset_text( $teaser_raw, $ui_lang ) : self::i18n( 'teaser_default', $ui_lang );

				$eligible[] = array(
					'id'                => (string) $c['id'],
					'name'              => (string) $c['name'],
					'priority'          => (int) $c['priority'],
					'uiLang'            => $ui_lang,
					'isRtl'             => in_array( $ui_lang, array( 'fa', 'ar' ), true ),
					'i18n'              => self::get_frontend_i18n( $ui_lang ),
					'contentMode'       => (string) $c['content_mode'],
					'placement'         => (string) $c['placement'],
					'position'          => (string) $c['position'],
					'bgColor'           => $bg,
					'textColor'         => $txt,
					'mutedColor'        => $muted,
					'accentColor'       => $acc,
					'btnTextColor'      => $btn_tx,
					'isDark'            => class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::is_dark( $bg ) : false,
					'badgeText'         => $badge_out,
					'headline'          => $head_out,
					'subheadline'       => $sub_out,
					'bodyText'          => (string) $c['body_text'],
					'ctaLabel'          => $cta_out,
					'ctaUrl'            => (string) $c['cta_url'],
					'secondaryLabel'    => (string) $c['secondary_label'],
					'secondaryUrl'      => (string) $c['secondary_url'],
					'teaserLabel'       => $teaser_out,
					'imageDesktopUrl'   => $desk_url,
					'imageMobileUrl'    => $mob_url,
					'posterAspect'      => (string) $c['poster_aspect'],
					'maxWidthPx'        => (int) $c['max_width_px'],
					'customHtml'        => $custom_html,
					'templateCssUrl'    => $tpl_css_url,
					'couponCode'        => (string) $c['coupon_code'],
					'autoApplyCoupon'   => ( 'yes' === ( $c['auto_apply_coupon'] ?? 'yes' ) ),
					'showCountdown'     => ( 'yes' === ( $c['show_countdown'] ?? 'no' ) ),
					'countdownMode'     => (string) $c['countdown_mode'],
					'countdownHours'    => (int) $c['countdown_hours'],
					'endTs'             => $end_ts,
					'updatedAt'         => (int) ( $c['updated_at'] ?? 0 ),
					'isPreview'         => $is_preview_match,
					'products'          => $products_payload,
					'productLayout'     => (string) $c['product_layout'],
					'triggerType'       => $is_preview_match ? 'immediate' : (string) $c['trigger_type'],
					'delaySec'          => (int) $c['delay_sec'],
					'scrollPct'         => (int) $c['scroll_pct'],
					'idleSec'           => (int) $c['idle_sec'],
					'triggerSelector'   => (string) $c['trigger_selector'],
					'device'            => $is_preview_match ? 'all' : (string) $c['device'],
					'dismissMode'       => (string) $c['dismiss_mode'],
					'cooldownHours'     => (int) $c['cooldown_hours'],
					'hideAfterConvert'  => ( 'yes' === ( $c['hide_after_convert'] ?? 'yes' ) ),
					'suppressNudge'     => ( 'yes' === ( $c['suppress_nudge'] ?? 'yes' ) ),
				);
			}

			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_success(
				array(
					'campaigns'    => $eligible,
					'serverTs'     => $now,
					'detectedLang' => $lang,
					'popupI18n'    => self::get_frontend_i18n( $lang ),
				)
			);
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Popup_Studio::ajax_get_active_popups' );
			}
			wp_send_json_success( array( 'campaigns' => array() ) );
		}
	}

	/**
	 * Track popup impression, click, conversion, or close cleanly via lightweight AJAX.
	 */
	public static function ajax_track_popup_event(): void {
		$cid = isset( $_POST['campaign_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['campaign_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$evt = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( (string) $_POST['event'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$map = array(
			'impression' => 'impressions',
			'click'      => 'clicks',
			'convert'    => 'conversions',
			'close'      => 'closes',
		);
		if ( '' !== $cid && isset( $map[ $evt ] ) ) {
			self::increment_stat( $cid, $map[ $evt ] );
		}
		wp_send_json_success( array( 'ok' => true ) );
	}

	/**
	 * Validate & apply popup coupon directly to WooCommerce cart (or queue in WC session/cookie if cart is empty).
	 */
	public static function ajax_apply_coupon(): void {
		try {
			Polylang_Compat::maybe_reload_domain();
			$code      = isset( $_POST['coupon_code'] ) ? sanitize_text_field( trim( wp_unslash( (string) $_POST['coupon_code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cid       = isset( $_POST['campaign_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['campaign_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$page_lang = isset( $_POST['page_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['page_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cfg_lang  = isset( $_POST['cfg_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['cfg_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cur_url   = isset( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['current_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$lang      = self::resolve_storefront_lang( $cur_url, $page_lang, $cfg_lang );
			if ( '' !== $cid ) {
				foreach ( self::get_campaigns() as $cmp ) {
					if ( (string) ( $cmp['id'] ?? '' ) === $cid ) {
						$cl = strtolower( trim( (string) ( $cmp['lang'] ?? 'all' ) ) );
						if ( '' !== $cl && 'all' !== $cl ) {
							$lang = substr( $cl, 0, 2 );
						}
						break;
					}
				}
			}

			if ( '' === $code || ! class_exists( '\\WC_Coupon' ) ) {
				wp_send_json_error( array( 'message' => self::i18n( 'invalid_coupon', $lang ) ) );
			}

			$coupon = new \WC_Coupon( $code );
			if ( ! $coupon->get_id() ) {
				wp_send_json_error( array( 'message' => self::i18n( 'invalid_coupon', $lang ) ) );
			}

			$expiry = $coupon->get_date_expires();
			if ( $expiry instanceof \WC_DateTime && $expiry->getTimestamp() > 0 && $expiry->getTimestamp() < time() ) {
				wp_send_json_error( array( 'message' => self::i18n( 'invalid_coupon', $lang ) ) );
			}

			if ( function_exists( 'wc_load_cart' ) && ( ! function_exists( 'WC' ) || ! WC()->cart ) ) {
				wc_load_cart();
			}

			if ( '' !== $cid ) {
				self::increment_stat( $cid, 'conversions' );
			}

			if ( function_exists( 'WC' ) && WC()->cart && WC()->cart->get_cart_contents_count() > 0 ) {
				$norm = wc_format_coupon_code( $code );
				if ( ! WC()->cart->has_discount( $norm ) ) {
					WC()->cart->apply_coupon( $norm );
					WC()->cart->calculate_totals();
				}
				if ( WC()->session ) {
					WC()->session->set( self::PENDING_COUPON_KEY, null );
				}
				if ( ! headers_sent() ) {
					setcookie( self::PENDING_COUPON_KEY, '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), false );
				}
				wp_send_json_success(
					array(
						'status'  => 'applied_to_cart',
						'code'    => $coupon->get_code(),
						'message' => self::i18n( 'applied_cart', $lang ),
					)
				);
			}

			// Empty cart: queue in session + cookie so it applies cleanly on first Add-to-Cart.
			if ( function_exists( 'WC' ) && WC()->session ) {
				WC()->session->set_customer_session_cookie( true );
				WC()->session->set( self::PENDING_COUPON_KEY, $coupon->get_code() );
			}
			if ( ! headers_sent() ) {
				setcookie( self::PENDING_COUPON_KEY, $coupon->get_code(), time() + DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), false );
			}

			wp_send_json_success(
				array(
					'status'  => 'saved_for_cart',
					'code'    => $coupon->get_code(),
					'message' => self::i18n( 'queued_cart', $lang ),
				)
			);
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Popup_Studio::ajax_apply_coupon' );
			}
			wp_send_json_error( array( 'message' => self::i18n( 'invalid_coupon' ) ) );
		}
	}

	/**
	 * Auto-apply pending popup coupon as soon as customer adds an item to WooCommerce cart.
	 */
	public static function maybe_apply_pending_coupon_on_atc(): void {
		try {
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return;
			}
			$code = '';
			if ( WC()->session ) {
				$code = (string) WC()->session->get( self::PENDING_COUPON_KEY, '' );
			}
			if ( '' === $code && ! empty( $_COOKIE[ self::PENDING_COUPON_KEY ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$code = sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::PENDING_COUPON_KEY ] ) );
			}
			$code = trim( $code );
			if ( '' === $code || ! class_exists( '\\WC_Coupon' ) ) {
				return;
			}
			$coupon = new \WC_Coupon( $code );
			if ( $coupon->get_id() ) {
				$norm = wc_format_coupon_code( $coupon->get_code() );
				if ( ! WC()->cart->has_discount( $norm ) ) {
					WC()->cart->apply_coupon( $norm );
				}
			}
			if ( WC()->session ) {
				WC()->session->set( self::PENDING_COUPON_KEY, null );
			}
			if ( ! headers_sent() ) {
				setcookie( self::PENDING_COUPON_KEY, '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), false );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Popup_Studio::maybe_apply_pending_coupon_on_atc' );
			}
		}
	}

	/**
	 * Admin AJAX product search for Popup Studio linked product selector.
	 */
	public static function ajax_search_products(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		check_ajax_referer( self::NONCE_STUDIO, 'nonce' );

		$term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! function_exists( 'wc_get_products' ) ) {
			wp_send_json_success( array( 'items' => array() ) );
		}

		$args = array(
			'status'  => 'publish',
			'limit'   => 14,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		);
		if ( '' !== $term ) {
			if ( is_numeric( $term ) ) {
				$args['include'] = array( absint( $term ) );
			} else {
				$args['s'] = $term;
			}
		}

		$items = array();
		foreach ( (array) wc_get_products( $args ) as $p ) {
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$img_id  = $p->get_image_id();
			$items[] = array(
				'id'    => (int) $p->get_id(),
				'title' => $p->get_name(),
				'price' => html_entity_decode( wp_strip_all_tags( (string) $p->get_price_html() ), ENT_QUOTES, 'UTF-8' ),
				'image' => $img_id ? (string) wp_get_attachment_image_url( $img_id, 'thumbnail' ) : (string) wc_placeholder_img_src( 'thumbnail' ),
			);
		}
		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * Handle admin POST actions (save, toggle, duplicate, delete, reset stats).
	 */
	public static function handle_admin_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_STUDIO );

		$op        = sanitize_key( wp_unslash( (string) ( $_POST['studio_op'] ?? 'save' ) ) );
		$campaigns = self::get_campaigns();
		$base_url  = admin_url( 'admin.php?page=' . Smart_Recommendations::MENU_SLUG . '&tab=studio' );

		if ( 'run_now' === $op ) {
			$cid = sanitize_key( wp_unslash( (string) ( $_POST['campaign_id'] ?? '' ) ) );
			foreach ( $campaigns as &$c ) {
				if ( $c['id'] === $cid ) {
					$c['enabled']    = 'yes';
					$c['start_at']   = '';
					$c['updated_at'] = time();
					break;
				}
			}
			unset( $c );
			self::save_campaigns( $campaigns );
			wp_safe_redirect( add_query_arg( 'popup_msg', 'running_now', $base_url ) );
			exit;
		}

		if ( 'purge_cache' === $op ) {
			self::purge_store_caches();
			wp_safe_redirect( add_query_arg( 'popup_msg', 'cache_purged', $base_url ) );
			exit;
		}

		if ( 'toggle' === $op ) {
			$cid = sanitize_key( wp_unslash( (string) ( $_POST['campaign_id'] ?? '' ) ) );
			foreach ( $campaigns as &$c ) {
				if ( $c['id'] === $cid ) {
					$c['enabled']    = ( 'yes' === ( $c['enabled'] ?? 'no' ) ) ? 'no' : 'yes';
					$c['updated_at'] = time();
					break;
				}
			}
			unset( $c );
			self::save_campaigns( $campaigns );
			wp_safe_redirect( add_query_arg( 'popup_msg', 'toggled', $base_url ) );
			exit;
		}

		if ( 'duplicate' === $op ) {
			$cid = sanitize_key( wp_unslash( (string) ( $_POST['campaign_id'] ?? '' ) ) );
			foreach ( $campaigns as $c ) {
				if ( $c['id'] === $cid ) {
					$copy               = $c;
					$copy['id']         = 'cmp_' . substr( md5( uniqid( 'dup', true ) ), 0, 10 );
					$copy['name']       = (string) $c['name'] . ' ' . __( '(Copy)', 'wsp-elementor-product' );
					$copy['enabled']    = 'no';
					$copy['created_at'] = time();
					$copy['updated_at'] = time();
					$campaigns[]        = $copy;
					break;
				}
			}
			self::save_campaigns( $campaigns );
			wp_safe_redirect( add_query_arg( 'popup_msg', 'duplicated', $base_url ) );
			exit;
		}

		if ( 'delete' === $op ) {
			$cid       = sanitize_key( wp_unslash( (string) ( $_POST['campaign_id'] ?? '' ) ) );
			$campaigns = array_values(
				array_filter(
					$campaigns,
					static function ( array $c ) use ( $cid ): bool {
						return $c['id'] !== $cid;
					}
				)
			);
			self::save_campaigns( $campaigns );
			$stats = self::get_stats();
			unset( $stats[ $cid ] );
			update_option( self::OPTION_STATS, $stats, false );
			wp_safe_redirect( add_query_arg( 'popup_msg', 'deleted', $base_url ) );
			exit;
		}

		if ( 'reset_stats' === $op ) {
			$cid   = sanitize_key( wp_unslash( (string) ( $_POST['campaign_id'] ?? '' ) ) );
			$stats = self::get_stats();
			if ( '' !== $cid ) {
				$stats[ $cid ] = array( 'impressions' => 0, 'clicks' => 0, 'conversions' => 0, 'closes' => 0 );
			}
			update_option( self::OPTION_STATS, $stats, false );
			wp_safe_redirect( add_query_arg( 'popup_msg', 'stats_reset', $base_url ) );
			exit;
		}

		// Save or Create Campaign.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['campaign'] ) && is_array( $_POST['campaign'] ) ? wp_unslash( $_POST['campaign'] ) : array();
		if ( empty( $raw['enabled'] ) ) {
			$raw['enabled'] = 'no';
		}
		if ( empty( $raw['auto_apply_coupon'] ) ) {
			$raw['auto_apply_coupon'] = 'no';
		}
		if ( empty( $raw['show_countdown'] ) ) {
			$raw['show_countdown'] = 'no';
		}
		if ( empty( $raw['show_add_to_cart'] ) ) {
			$raw['show_add_to_cart'] = 'no';
		}
		if ( empty( $raw['hide_after_convert'] ) ) {
			$raw['hide_after_convert'] = 'no';
		}
		if ( empty( $raw['suppress_nudge'] ) ) {
			$raw['suppress_nudge'] = 'no';
		}

		$clean   = self::sanitize_campaign( $raw );
		$updated = false;
		foreach ( $campaigns as $idx => $existing ) {
			if ( $existing['id'] === $clean['id'] ) {
				$clean['created_at'] = ! empty( $existing['created_at'] ) ? (int) $existing['created_at'] : $clean['created_at'];
				$campaigns[ $idx ]   = $clean;
				$updated             = true;
				break;
			}
		}
		if ( ! $updated ) {
			$campaigns[] = $clean;
		}
		self::save_campaigns( $campaigns );

		wp_safe_redirect(
			add_query_arg(
				array(
					'popup_msg' => 'saved',
					'edit'      => $clean['id'],
				),
				$base_url
			)
		);
		exit;
	}

	/**
	 * Fetch WooCommerce coupons list for quick admin autocomplete datalist.
	 *
	 * @return string[]
	 */
	private static function get_wc_coupon_codes(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$codes = array();
		foreach ( $posts as $p ) {
			if ( $p instanceof \WP_Post && '' !== $p->post_title ) {
				$codes[] = strtoupper( $p->post_title );
			}
		}
		return array_values( array_unique( $codes ) );
	}

	/**
	 * Fetch Elementor templates list.
	 *
	 * @return array<int, string>
	 */
	private static function get_elementor_templates(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $p ) {
			if ( $p instanceof \WP_Post ) {
				$out[ (int) $p->ID ] = $p->post_title . ' (#' . $p->ID . ')';
			}
		}
		return $out;
	}

	/**
	 * Render the Occasion, Announcement & Product Popup Studio inside Admin Hub.
	 */
	public static function render_studio_view(): void {
		$campaigns  = self::get_campaigns();
		$stats      = self::get_stats();
		$templates  = self::get_templates();
		$themes     = self::get_themes();
		$el_tpls    = self::get_elementor_templates();
		$coupons    = self::get_wc_coupon_codes();
		$edit_id    = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( (string) $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tpl_pick   = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( (string) $_GET['template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$create_new = isset( $_GET['new'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg_code   = isset( $_GET['popup_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['popup_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$total_imp  = 0;
		$total_clk  = 0;
		$total_conv = 0;
		foreach ( $stats as $st ) {
			$total_imp  += (int) ( $st['impressions'] ?? 0 );
			$total_clk  += (int) ( $st['clicks'] ?? 0 );
			$total_conv += (int) ( $st['conversions'] ?? 0 );
		}
		$ctr = $total_imp > 0 ? round( ( $total_clk / $total_imp ) * 100, 1 ) : 0.0;

		// Determine if editing/creating a campaign.
		$editing_campaign = null;
		if ( '' !== $edit_id ) {
			foreach ( $campaigns as $c ) {
				if ( $c['id'] === $edit_id ) {
					$editing_campaign = $c;
					break;
				}
			}
		}
		if ( null === $editing_campaign && ( $create_new || '' !== $tpl_pick ) ) {
			$base = self::get_campaign_defaults();
			if ( '' !== $tpl_pick && isset( $templates[ $tpl_pick ] ) ) {
				$base = array_merge( $base, $templates[ $tpl_pick ] );
			}
			$seed_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
			foreach ( array( 'name', 'badge_text', 'headline', 'subheadline', 'cta_label', 'teaser_label' ) as $pf ) {
				if ( ! empty( $base[ $pf ] ) ) {
					$base[ $pf ] = self::smart_localize_preset_text( (string) $base[ $pf ], $seed_lang );
				}
			}
			$editing_campaign = $base;
		}

		$base_studio_url = admin_url( 'admin.php?page=' . Smart_Recommendations::MENU_SLUG . '&tab=studio' );
		$store_tz_label  = self::get_store_timezone_label();
		$store_now_str   = function_exists( 'wp_date' ) ? wp_date( 'M j, Y H:i', time() ) : gmdate( 'M j, Y H:i', time() );
		$sched_count     = self::count_scheduled_campaigns();
		$notice_map      = array(
			'saved'        => __( 'Popup campaign saved and store page caches flushed.', 'wsp-elementor-product' ),
			'toggled'      => __( 'Campaign active status updated and store caches refreshed.', 'wsp-elementor-product' ),
			'running_now'  => __( 'Start schedule cleared — campaign is now Live immediately on the storefront!', 'wsp-elementor-product' ),
			'cache_purged' => __( 'Storefront page & object caches purged cleanly.', 'wsp-elementor-product' ),
			'duplicated'   => __( 'Campaign duplicated (saved paused so you can customize safely).', 'wsp-elementor-product' ),
			'deleted'      => __( 'Campaign deleted permanently.', 'wsp-elementor-product' ),
			'stats_reset'  => __( 'Campaign analytics reset to zero.', 'wsp-elementor-product' ),
		);
		if ( '' !== $msg_code && isset( $notice_map[ $msg_code ] ) ) :
			?>
			<div class="wsp-hub-notice is-success"><?php echo esc_html( $notice_map[ $msg_code ] ); ?></div>
		<?php endif; ?>

		<style>
			.wsp-ps-tpl-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:14px}
			.wsp-ps-tpl-card{border:1px solid #e5e7eb;border-radius:14px;padding:15px;background:#fff;display:flex;flex-direction:column;gap:8px;transition:border-color .18s,box-shadow .18s}
			.wsp-ps-tpl-card:hover{border-color:#b8965a;box-shadow:0 8px 24px rgba(17,24,39,.06)}
			.wsp-ps-tpl-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
			.wsp-ps-tpl-swatch{width:28px;height:28px;border-radius:8px;border:1px solid rgba(0,0,0,.1);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
			.wsp-ps-tag{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;padding:3px 8px;border-radius:999px;background:#faf8f4;color:#8a6b32;border:1px solid #eadfcd}
			.wsp-ps-tpl-title{font-size:14px;font-weight:700;color:#111827;margin:0}
			.wsp-ps-tpl-desc{font-size:12px;color:#64748b;line-height:1.45;margin:0;flex:1 1 auto}
			.wsp-ps-builder-shell{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(320px,.9fr);gap:20px;align-items:start}
			.wsp-ps-preview-sticky{position:sticky;top:42px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:16px}
			.wsp-ps-preview-stage{min-height:280px;background:repeating-linear-gradient(45deg,#f1f5f9,#f1f5f9 12px,#f8fafc 12px,#f8fafc 24px);border-radius:12px;padding:18px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
			.wsp-ps-prev-card{width:100%;max-width:420px;border-radius:16px;padding:0;background:transparent;box-shadow:none;position:relative;transition:all .2s ease}
			.wsp-ps-prev-card.is-poster{padding:0;overflow:visible}
			.wsp-ps-prev-poster-img{width:100%;height:auto;max-height:280px;object-fit:contain;display:block}
			.wsp-ps-media-box{border:1px dashed #cbd5e1;border-radius:12px;padding:12px;background:#f8fafc;display:flex;align-items:center;gap:12px}
			.wsp-ps-media-thumb{width:76px;height:56px;border-radius:8px;object-fit:cover;background:#e2e8f0;border:1px solid #cbd5e1;flex-shrink:0}
			.wsp-ps-prod-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
			.wsp-ps-prod-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:#faf8f4;border:1px solid #dfd3bd;font-size:12px;font-weight:600;color:#1c1917}
			.wsp-ps-prod-chip button{border:0;background:transparent;color:#991b1b;font-weight:700;cursor:pointer;padding:0 2px}
			.wsp-ps-search-drop{border:1px solid #cbd5e1;border-radius:10px;background:#fff;max-height:210px;overflow-y:auto;margin-top:6px;box-shadow:0 8px 20px rgba(0,0,0,.08)}
			.wsp-ps-search-row{display:flex;align-items:center;gap:10px;padding:8px 12px;border-bottom:1px solid #f1f5f9;cursor:pointer}
			.wsp-ps-search-row:hover{background:#faf8f4}
			.wsp-ps-search-row img{width:34px;height:34px;border-radius:6px;object-fit:contain;background:#fff;border:1px solid #e5e7eb}
			.wsp-ps-section-title{grid-column:1 / -1;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#475569;padding-top:12px;border-top:1px solid #e5e7eb;margin-top:6px}
			.wsp-ps-table{width:100%;border-collapse:collapse}
			.wsp-ps-table th,.wsp-ps-table td{padding:11px 12px;border-bottom:1px solid #e5e7eb;text-align:start;font-size:13px;vertical-align:middle}
			.wsp-ps-table th{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#64748b;font-weight:700}
			.wsp-ps-pill{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700}
			.wsp-ps-pill.is-on{background:#dcfce7;color:#166534}
			.wsp-ps-pill.is-sched{background:#fef3c7;color:#92400e}
			.wsp-ps-pill.is-exp{background:#fee2e2;color:#991b1b}
			.wsp-ps-pill.is-off{background:#f1f5f9;color:#475569}
			.wsp-ps-sched-alert{border:1px solid #f59e0b;background:#fffbeb;color:#78350f;border-radius:12px;padding:12px 14px;margin-bottom:14px;font-size:13px;line-height:1.5}
			.wsp-ps-sched-alert.is-exp{border-color:#ef4444;background:#fef2f2;color:#7f1d1d}
			.wsp-ps-tz-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:14px;font-size:12.5px;color:#334155}
			@media(max-width:1100px){.wsp-ps-tpl-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.wsp-ps-builder-shell{grid-template-columns:1fr}}
			@media(max-width:640px){.wsp-ps-tpl-grid{grid-template-columns:1fr}}
		</style>

		<div class="wsp-ps-tz-bar">
			<div>
				<strong><?php esc_html_e( 'Store Clock:', 'wsp-elementor-product' ); ?></strong>
				<span><?php echo esc_html( $store_now_str . ' · ' . $store_tz_label ); ?></span>
				<span style="color:#64748b;margin-inline-start:8px;"><?php esc_html_e( '(Campaign Start/End schedules evaluate against this WordPress Store Timezone.)', 'wsp-elementor-product' ); ?></span>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
				<input type="hidden" name="studio_op" value="purge_cache" />
				<?php wp_nonce_field( self::NONCE_STUDIO ); ?>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Purge Store Page Cache', 'wsp-elementor-product' ); ?></button>
			</form>
		</div>

		<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Live Popup Campaigns', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val"><?php echo esc_html( (string) self::count_active_campaigns() ); ?> / <?php echo esc_html( (string) count( $campaigns ) ); ?></strong>
				<span class="wsp-hub-kpi-sub">
					<?php
					echo $sched_count > 0
						? esc_html( sprintf( __( '%d scheduled (waiting start time)', 'wsp-elementor-product' ), $sched_count ) )
						: esc_html__( 'Priority-sorted · zero overlap', 'wsp-elementor-product' );
					?>
				</span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Total Impressions', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $total_imp ) ); ?></strong>
				<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Deferred lazy load (0ms TTFB)', 'wsp-elementor-product' ); ?></span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'CTA Clicks / CTR', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $total_clk ) ); ?> (<?php echo esc_html( (string) $ctr ); ?>%)</strong>
				<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Clicks across modals, bars & posters', 'wsp-elementor-product' ); ?></span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Coupon & Cart Conversions', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $total_conv ) ); ?></strong>
				<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Auto-applied coupons & ATC actions', 'wsp-elementor-product' ); ?></span>
			</div>
		</div>

		<?php if ( null !== $editing_campaign ) : ?>
			<?php self::render_campaign_builder( $editing_campaign, $templates, $themes, $el_tpls, $coupons, $base_studio_url ); ?>
		<?php else : ?>
			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Active & Scheduled Popups, Posters & Announcements', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Run unlimited seasonal campaigns, announcement bars, desktop+mobile graphic posters, exit-intent cart savers, and product showcases simultaneously with priority rules.', 'wsp-elementor-product' ); ?></p>
					</div>
					<a href="<?php echo esc_url( add_query_arg( 'new', '1', $base_studio_url ) ); ?>" class="button button-primary"><?php esc_html_e( '+ Create Custom Popup', 'wsp-elementor-product' ); ?></a>
				</div>

				<?php if ( empty( $campaigns ) ) : ?>
					<p style="color:#64748b;margin:8px 0 4px;"><?php esc_html_e( 'No popup campaigns created yet. Pick any 1-click occasion template below or click "+ Create Custom Popup" to launch your first campaign in 60 seconds.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<div style="overflow-x:auto;">
						<table class="wsp-ps-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Campaign', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Mode & Placement', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Trigger & Targeting', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Priority', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Performance', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Status', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $campaigns as $c ) : ?>
									<?php
									$cid     = (string) $c['id'];
									$st      = $stats[ $cid ] ?? array( 'impressions' => 0, 'clicks' => 0, 'conversions' => 0 );
									$is_on   = ( 'yes' === ( $c['enabled'] ?? 'no' ) );
									$cstatus = self::get_campaign_status( $c );
									$pill_cls = 'is-off';
									if ( 'live' === $cstatus['state'] ) {
										$pill_cls = 'is-on';
									} elseif ( 'scheduled' === $cstatus['state'] ) {
										$pill_cls = 'is-sched';
									} elseif ( 'expired' === $cstatus['state'] ) {
										$pill_cls = 'is-exp';
									}
									$c_lang_lbl   = strtoupper( (string) ( $c['lang'] ?? 'all' ) );
									$preview_base = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::home_url_for_lang( (string) ( $c['lang'] ?? 'all' ) ) : home_url( '/' );
									$preview_url  = add_query_arg( 'wsp_preview_popup', $cid, $preview_base );
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( (string) $c['name'] ); ?></strong>
											<?php if ( ! empty( $c['coupon_code'] ) ) : ?>
												<div style="font-size:11.5px;color:#8a6b32;font-weight:700;margin-top:2px;"><?php echo esc_html( 'Code: ' . $c['coupon_code'] ); ?></div>
											<?php endif; ?>
										</td>
										<td>
											<div><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $c['content_mode'] ) ) ); ?></div>
											<small style="color:#64748b;"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $c['placement'] ) ) . ' · ' . ucwords( str_replace( '_', ' ', (string) $c['position'] ) ) ); ?></small>
										</td>
										<td>
											<div><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $c['trigger_type'] ) ) ); ?></div>
											<small style="color:#64748b;"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $c['target_pages'] ) ) . ' · ' . ucwords( str_replace( '_', ' ', (string) $c['target_audience'] ) ) . ' · ' . $c_lang_lbl ); ?></small>
										</td>
										<td><strong><?php echo esc_html( (string) $c['priority'] ); ?></strong></td>
										<td>
											<small>
												<?php echo esc_html( number_format_i18n( (int) ( $st['impressions'] ?? 0 ) ) ); ?> <?php esc_html_e( 'views', 'wsp-elementor-product' ); ?> ·
												<?php echo esc_html( number_format_i18n( (int) ( $st['clicks'] ?? 0 ) ) ); ?> <?php esc_html_e( 'clicks', 'wsp-elementor-product' ); ?> ·
												<?php echo esc_html( number_format_i18n( (int) ( $st['conversions'] ?? 0 ) ) ); ?> <?php esc_html_e( 'conv', 'wsp-elementor-product' ); ?>
											</small>
										</td>
										<td>
											<span class="wsp-ps-pill <?php echo esc_attr( $pill_cls ); ?>">
												<?php echo esc_html( (string) $cstatus['label'] ); ?>
											</span>
											<div style="font-size:11px;color:#64748b;margin-top:3px;line-height:1.35;"><?php echo esc_html( (string) $cstatus['detail'] ); ?></div>
										</td>
										<td>
											<div style="display:flex;gap:6px;flex-wrap:wrap;">
												<a class="button button-small button-primary" href="<?php echo esc_url( add_query_arg( 'edit', $cid, $base_studio_url ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
												<a class="button button-small" href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Test Live', 'wsp-elementor-product' ); ?></a>
												<?php if ( 'scheduled' === $cstatus['state'] ) : ?>
													<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
														<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
														<input type="hidden" name="studio_op" value="run_now" />
														<input type="hidden" name="campaign_id" value="<?php echo esc_attr( $cid ); ?>" />
														<?php wp_nonce_field( self::NONCE_STUDIO ); ?>
														<button type="submit" class="button button-small"><?php esc_html_e( 'Run Now', 'wsp-elementor-product' ); ?></button>
													</form>
												<?php endif; ?>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
													<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
													<input type="hidden" name="studio_op" value="toggle" />
													<input type="hidden" name="campaign_id" value="<?php echo esc_attr( $cid ); ?>" />
													<?php wp_nonce_field( self::NONCE_STUDIO ); ?>
													<button type="submit" class="button button-small"><?php echo $is_on ? esc_html__( 'Pause', 'wsp-elementor-product' ) : esc_html__( 'Activate', 'wsp-elementor-product' ); ?></button>
												</form>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
													<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
													<input type="hidden" name="studio_op" value="duplicate" />
													<input type="hidden" name="campaign_id" value="<?php echo esc_attr( $cid ); ?>" />
													<?php wp_nonce_field( self::NONCE_STUDIO ); ?>
													<button type="submit" class="button button-small"><?php esc_html_e( 'Duplicate', 'wsp-elementor-product' ); ?></button>
												</form>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this campaign permanently?', 'wsp-elementor-product' ) ); ?>');">
													<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
													<input type="hidden" name="studio_op" value="delete" />
													<input type="hidden" name="campaign_id" value="<?php echo esc_attr( $cid ); ?>" />
													<?php wp_nonce_field( self::NONCE_STUDIO ); ?>
													<button type="submit" class="button button-small" style="color:#b91c1c;"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></button>
												</form>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( '1-Click Occasion, Visual Poster & Promotion Templates', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Start instantly with a designer template tailored for seasonal sales, graphic desktop/mobile posters, announcement bars, product drops, or Elementor layouts.', 'wsp-elementor-product' ); ?></p>
					</div>
				</div>
				<div class="wsp-ps-tpl-grid">
					<?php foreach ( $templates as $tkey => $tpl ) : ?>
						<div class="wsp-ps-tpl-card">
							<div class="wsp-ps-tpl-top">
								<span class="wsp-ps-tpl-swatch" style="background:<?php echo esc_attr( (string) $tpl['bg_color'] ); ?>;color:<?php echo esc_attr( (string) $tpl['accent_color'] ); ?>;">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="7"/></svg>
								</span>
								<span class="wsp-ps-tag"><?php echo esc_html( (string) $tpl['tag'] ); ?></span>
							</div>
							<h3 class="wsp-ps-tpl-title"><?php echo esc_html( (string) $tpl['label'] ); ?></h3>
							<p class="wsp-ps-tpl-desc"><?php echo esc_html( (string) $tpl['desc'] ); ?></p>
							<a href="<?php echo esc_url( add_query_arg( 'template', $tkey, $base_studio_url ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Use Template', 'wsp-elementor-product' ); ?></a>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render Campaign Editor + Live Visual Preview + WP Media Library Poster Pickers + WooCommerce Product Picker.
	 *
	 * @param array<string, mixed>               $c               Campaign being edited.
	 * @param array<string, array<string,mixed>> $templates       Built-in templates.
	 * @param array<string, array<string,mixed>> $themes          Visual themes.
	 * @param array<int, string>                 $el_tpls         Elementor templates.
	 * @param string[]                           $coupons         Existing WC coupon codes.
	 * @param string                             $base_studio_url Return URL.
	 */
	private static function render_campaign_builder( array $c, array $templates, array $themes, array $el_tpls, array $coupons, string $base_studio_url ): void {
		$is_existing = ! empty( $c['id'] );
		$cats        = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 100,
			)
		);
		$linked_prods = array();
		if ( function_exists( 'wc_get_product' ) ) {
			foreach ( (array) ( $c['product_ids'] ?? array() ) as $pid ) {
				$p = wc_get_product( absint( $pid ) );
				if ( $p instanceof \WC_Product ) {
					$linked_prods[] = array(
						'id'    => (int) $p->get_id(),
						'title' => $p->get_name(),
					);
				}
			}
		}
		$cstatus      = self::get_campaign_status( $c );
		$store_tz_lbl = self::get_store_timezone_label();
		$store_now_dt = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d\TH:i', time() ) : gmdate( 'Y-m-d\TH:i', time() );
		$store_now_hr = function_exists( 'wp_date' ) ? wp_date( 'M j, Y H:i', time() ) : gmdate( 'M j, Y H:i', time() );
		$def_site_lang  = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
		$admin_hub_lang = ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( Admin_Hub::class, 'get_effective_hub_lang' ) )
			? (string) Admin_Hub::get_effective_hub_lang()
			: '';
		if ( '' === $admin_hub_lang ) {
			$admin_hub_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : $def_site_lang;
		}
		$lang_choices   = array(
			'all' => __( 'All Languages (Auto-Adapt)', 'wsp-elementor-product' ),
			'de'  => 'Deutsch (de)',
			'en'  => 'English (en)',
			'fr'  => 'Français (fr)',
			'fa'  => 'فارسی (fa)',
			'ar'  => 'العربية (ar)',
		);
		$lang_home_map = array(
			'all' => class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::home_url_for_lang( 'all' ) : home_url( '/' ),
		);
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			foreach ( Polylang_Compat::get_site_frontend_languages() as $sl ) {
				if ( '' !== $sl && ! isset( $lang_choices[ $sl ] ) ) {
					$lang_choices[ $sl ] = Polylang_Compat::get_language_display( $sl );
				}
			}
			foreach ( array_keys( $lang_choices ) as $lk ) {
				$lang_home_map[ $lk ] = Polylang_Compat::home_url_for_lang( (string) $lk );
			}
		}
		$preview_url  = $is_existing
			? add_query_arg( 'wsp_preview_popup', (string) $c['id'], class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::home_url_for_lang( (string) ( $c['lang'] ?? 'all' ) ) : home_url( '/' ) )
			: '';
		?>
		<div style="margin-bottom:12px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
			<a href="<?php echo esc_url( $base_studio_url ); ?>" class="button">&larr; <?php esc_html_e( 'Back to All Campaigns', 'wsp-elementor-product' ); ?></a>
			<?php if ( '' !== $preview_url ) : ?>
				<a href="<?php echo esc_url( $preview_url ); ?>" id="wsp-ps-test-live" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Test Live Popup on Storefront', 'wsp-elementor-product' ); ?> &nearr;</a>
			<?php endif; ?>
		</div>

		<?php if ( $is_existing && in_array( $cstatus['state'], array( 'scheduled', 'expired' ), true ) ) : ?>
			<div class="wsp-ps-sched-alert <?php echo 'expired' === $cstatus['state'] ? 'is-exp' : ''; ?>">
				<strong><?php echo esc_html( (string) $cstatus['label'] ); ?>:</strong>
				<?php echo esc_html( (string) $cstatus['detail'] ); ?> —
				<?php if ( 'scheduled' === $cstatus['state'] ) : ?>
					<?php esc_html_e( 'This popup is currently waiting for its Schedule Start time in the WordPress Store Timezone and will NOT display to visitors yet unless you clear Schedule Start below.', 'wsp-elementor-product' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'This campaign passed its Schedule End time and will not display until you clear or extend Schedule End.', 'wsp-elementor-product' ); ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-ps-builder-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_STUDIO ); ?>" />
			<input type="hidden" name="studio_op" value="save" />
			<input type="hidden" name="campaign[id]" value="<?php echo esc_attr( (string) $c['id'] ); ?>" />
			<input type="hidden" name="campaign[template_key]" value="<?php echo esc_attr( (string) $c['template_key'] ); ?>" />
			<?php wp_nonce_field( self::NONCE_STUDIO ); ?>

			<div class="wsp-ps-builder-shell">
				<div class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php echo $is_existing ? esc_html__( 'Edit Popup Campaign', 'wsp-elementor-product' ) : esc_html__( 'Create Popup / Announcement Campaign', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Configure visual mode, desktop & mobile posters, WooCommerce products, coupon code auto-apply, schedule & targeting rules.', 'wsp-elementor-product' ); ?></p>
						</div>
						<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save Campaign', 'wsp-elementor-product' ); ?></button>
					</div>

					<div class="wsp-hub-form-grid">
						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Campaign Name (Internal)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[name]" id="wsp-ps-name" value="<?php echo esc_attr( (string) $c['name'] ); ?>" required />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Priority (1–100, Higher Wins Slot)', 'wsp-elementor-product' ); ?></span>
							<input type="number" min="1" max="100" name="campaign[priority]" value="<?php echo esc_attr( (string) $c['priority'] ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Campaign Language (Auto-localizes UI & targeting)', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[lang]" id="wsp-ps-lang">
								<?php foreach ( $lang_choices as $l_slug => $l_label ) : ?>
									<option value="<?php echo esc_attr( (string) $l_slug ); ?>" <?php selected( (string) $l_slug, (string) ( $c['lang'] ?? 'all' ) ); ?>>
										<?php echo esc_html( (string) $l_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>

						<label class="wsp-hub-check" style="align-self:end;">
							<input type="checkbox" name="campaign[enabled]" value="yes" <?php checked( 'yes', $c['enabled'] ); ?> />
							<span><strong><?php esc_html_e( 'Campaign Enabled (Live on Storefront)', 'wsp-elementor-product' ); ?></strong></span>
						</label>

						<div class="wsp-ps-section-title"><?php esc_html_e( '1. Content Mode, Placement & Visual Style', 'wsp-elementor-product' ); ?></div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Content Format', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[content_mode]" id="wsp-ps-content-mode">
								<option value="rich_card" <?php selected( 'rich_card', $c['content_mode'] ); ?>><?php esc_html_e( 'Rich Promo Card (Headline, Coupon, Countdown, Products)', 'wsp-elementor-product' ); ?></option>
								<option value="poster_image" <?php selected( 'poster_image', $c['content_mode'] ); ?>><?php esc_html_e( 'Image-Only Visual Poster (Separate Desktop & Mobile Artwork)', 'wsp-elementor-product' ); ?></option>
								<option value="announcement_bar" <?php selected( 'announcement_bar', $c['content_mode'] ); ?>><?php esc_html_e( 'Slim Sticky Announcement Ribbon', 'wsp-elementor-product' ); ?></option>
								<option value="custom_elementor" <?php selected( 'custom_elementor', $c['content_mode'] ); ?>><?php esc_html_e( 'Saved Elementor Template', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Container Placement', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[placement]" id="wsp-ps-placement">
								<option value="center_modal" <?php selected( 'center_modal', $c['placement'] ); ?>><?php esc_html_e( 'Center Spotlight Modal (With Backdrop)', 'wsp-elementor-product' ); ?></option>
								<option value="corner_slide" <?php selected( 'corner_slide', $c['placement'] ); ?>><?php esc_html_e( 'Floating Corner Slide-In', 'wsp-elementor-product' ); ?></option>
								<option value="sticky_bar" <?php selected( 'sticky_bar', $c['placement'] ); ?>><?php esc_html_e( 'Full-Width Top / Bottom Sticky Bar', 'wsp-elementor-product' ); ?></option>
								<option value="floating_teaser" <?php selected( 'floating_teaser', $c['placement'] ); ?>><?php esc_html_e( 'Floating Teaser Pill (Opens Modal on Click)', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Screen Position', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[position]">
								<option value="center" <?php selected( 'center', $c['position'] ); ?>><?php esc_html_e( 'Center Screen', 'wsp-elementor-product' ); ?></option>
								<option value="bottom_start" <?php selected( 'bottom_start', $c['position'] ); ?>><?php esc_html_e( 'Bottom Start (Left LTR / Right RTL)', 'wsp-elementor-product' ); ?></option>
								<option value="bottom_end" <?php selected( 'bottom_end', $c['position'] ); ?>><?php esc_html_e( 'Bottom End (Right LTR / Left RTL)', 'wsp-elementor-product' ); ?></option>
								<option value="top_start" <?php selected( 'top_start', $c['position'] ); ?>><?php esc_html_e( 'Top Start', 'wsp-elementor-product' ); ?></option>
								<option value="top_end" <?php selected( 'top_end', $c['position'] ); ?>><?php esc_html_e( 'Top End', 'wsp-elementor-product' ); ?></option>
								<option value="top_bar" <?php selected( 'top_bar', $c['position'] ); ?>><?php esc_html_e( 'Sticky Top Bar', 'wsp-elementor-product' ); ?></option>
								<option value="bottom_bar" <?php selected( 'bottom_bar', $c['position'] ); ?>><?php esc_html_e( 'Sticky Bottom Bar', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Max Width (px)', 'wsp-elementor-product' ); ?></span>
							<input type="number" min="300" max="1280" name="campaign[max_width_px]" value="<?php echo esc_attr( (string) $c['max_width_px'] ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Curated Palette Theme', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[visual_theme]" id="wsp-ps-theme">
								<?php foreach ( $themes as $th_key => $th_def ) : ?>
									<option value="<?php echo esc_attr( $th_key ); ?>"
										data-bg="<?php echo esc_attr( (string) $th_def['bg'] ); ?>"
										data-text="<?php echo esc_attr( (string) $th_def['text'] ); ?>"
										data-accent="<?php echo esc_attr( (string) $th_def['accent'] ); ?>"
										<?php selected( $th_key, $c['visual_theme'] ); ?>>
										<?php echo esc_html( (string) $th_def['label'] ); ?>
									</option>
								<?php endforeach; ?>
								<option value="custom" <?php selected( 'custom', $c['visual_theme'] ); ?>><?php esc_html_e( 'Custom Brand Colors Below', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<div class="wsp-hub-field" style="display:flex;gap:12px;flex-direction:row;align-items:flex-end;">
							<label style="flex:1;"><span style="display:block;font-size:11px;margin-bottom:4px;"><?php esc_html_e( 'Surface', 'wsp-elementor-product' ); ?></span><input type="color" name="campaign[bg_color]" id="wsp-ps-bg" value="<?php echo esc_attr( (string) $c['bg_color'] ); ?>" /></label>
							<label style="flex:1;"><span style="display:block;font-size:11px;margin-bottom:4px;"><?php esc_html_e( 'Text', 'wsp-elementor-product' ); ?></span><input type="color" name="campaign[text_color]" id="wsp-ps-text" value="<?php echo esc_attr( (string) $c['text_color'] ); ?>" /></label>
							<label style="flex:1;"><span style="display:block;font-size:11px;margin-bottom:4px;"><?php esc_html_e( 'Accent', 'wsp-elementor-product' ); ?></span><input type="color" name="campaign[accent_color]" id="wsp-ps-accent" value="<?php echo esc_attr( (string) $c['accent_color'] ); ?>" /></label>
						</div>

						<div class="wsp-ps-section-title"><?php esc_html_e( '2. Desktop & Mobile Poster Artwork (Media Library)', 'wsp-elementor-product' ); ?></div>

						<div class="wsp-hub-field">
							<span><?php esc_html_e( 'Desktop Image / Poster (Landscape or Banner)', 'wsp-elementor-product' ); ?></span>
							<div class="wsp-ps-media-box">
								<img class="wsp-ps-media-thumb" id="wsp-ps-desk-thumb" src="<?php echo esc_url( (string) ( $c['image_desktop_url'] ?: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ) ); ?>" alt="" />
								<div style="flex:1;min-width:0;">
									<input type="hidden" name="campaign[image_desktop_id]" id="wsp-ps-desk-id" value="<?php echo esc_attr( (string) $c['image_desktop_id'] ); ?>" />
									<input type="url" name="campaign[image_desktop_url]" id="wsp-ps-desk-url" value="<?php echo esc_attr( (string) $c['image_desktop_url'] ); ?>" placeholder="https://..." style="width:100%;margin-bottom:6px;" />
									<div style="display:flex;gap:6px;">
										<button type="button" class="button button-small wsp-ps-pick-media" data-target="desk"><?php esc_html_e( 'Upload / Choose Desktop Image', 'wsp-elementor-product' ); ?></button>
										<button type="button" class="button button-small wsp-ps-clear-media" data-target="desk"><?php esc_html_e( 'Clear', 'wsp-elementor-product' ); ?></button>
									</div>
								</div>
							</div>
						</div>

						<div class="wsp-hub-field">
							<span><?php esc_html_e( 'Mobile Image / Poster (Portrait 9:16 or 4:5 — Auto-used on <=768px)', 'wsp-elementor-product' ); ?></span>
							<div class="wsp-ps-media-box">
								<img class="wsp-ps-media-thumb" id="wsp-ps-mob-thumb" src="<?php echo esc_url( (string) ( $c['image_mobile_url'] ?: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ) ); ?>" alt="" />
								<div style="flex:1;min-width:0;">
									<input type="hidden" name="campaign[image_mobile_id]" id="wsp-ps-mob-id" value="<?php echo esc_attr( (string) $c['image_mobile_id'] ); ?>" />
									<input type="url" name="campaign[image_mobile_url]" id="wsp-ps-mob-url" value="<?php echo esc_attr( (string) $c['image_mobile_url'] ); ?>" placeholder="https://..." style="width:100%;margin-bottom:6px;" />
									<div style="display:flex;gap:6px;">
										<button type="button" class="button button-small wsp-ps-pick-media" data-target="mob"><?php esc_html_e( 'Upload / Choose Mobile Image', 'wsp-elementor-product' ); ?></button>
										<button type="button" class="button button-small wsp-ps-clear-media" data-target="mob"><?php esc_html_e( 'Clear', 'wsp-elementor-product' ); ?></button>
									</div>
								</div>
							</div>
						</div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Poster Aspect Frame (Poster Mode)', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[poster_aspect]" id="wsp-ps-aspect">
								<option value="auto" <?php selected( 'auto', $c['poster_aspect'] ); ?>><?php esc_html_e( 'Natural Image Proportions (No Cropping)', 'wsp-elementor-product' ); ?></option>
								<option value="16/9" <?php selected( '16/9', $c['poster_aspect'] ); ?>>16:9 Widescreen Banner</option>
								<option value="4/5" <?php selected( '4/5', $c['poster_aspect'] ); ?>>4:5 Editorial Portrait</option>
								<option value="1/1" <?php selected( '1/1', $c['poster_aspect'] ); ?>>1:1 Square</option>
								<option value="9/16" <?php selected( '9/16', $c['poster_aspect'] ); ?>>9:16 Vertical Poster</option>
							</select>
						</label>

						<label class="wsp-hub-field" id="wsp-ps-el-wrap">
							<span><?php esc_html_e( 'Saved Elementor Template (When Using Elementor Mode)', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[elementor_template_id]">
								<option value="0"><?php esc_html_e( '— Select Elementor Template —', 'wsp-elementor-product' ); ?></option>
								<?php foreach ( $el_tpls as $tid => $tlabel ) : ?>
									<option value="<?php echo esc_attr( (string) $tid ); ?>" <?php selected( (int) $c['elementor_template_id'], (int) $tid ); ?>><?php echo esc_html( $tlabel ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>

						<div class="wsp-ps-section-title"><?php esc_html_e( '3. Copy, Messaging & Actions', 'wsp-elementor-product' ); ?></div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Eyebrow / Occasion Badge', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[badge_text]" id="wsp-ps-badge" value="<?php echo esc_attr( (string) $c['badge_text'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. BLACK FRIDAY VIP', 'wsp-elementor-product' ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Floating Teaser Label (For Teaser Pill Placement)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[teaser_label]" id="wsp-ps-teaser" value="<?php echo esc_attr( (string) $c['teaser_label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Unlock 20% Off', 'wsp-elementor-product' ); ?>" />
						</label>

						<label class="wsp-hub-field" style="grid-column:1 / -1;">
							<span><?php esc_html_e( 'Headline', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[headline]" id="wsp-ps-headline" value="<?php echo esc_attr( (string) $c['headline'] ); ?>" />
						</label>

						<label class="wsp-hub-field" style="grid-column:1 / -1;">
							<span><?php esc_html_e( 'Subheadline / Description', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[subheadline]" id="wsp-ps-sub" value="<?php echo esc_attr( (string) $c['subheadline'] ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Primary CTA Button Label', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[cta_label]" id="wsp-ps-cta" value="<?php echo esc_attr( (string) $c['cta_label'] ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Destination / Poster Link URL', 'wsp-elementor-product' ); ?></span>
							<input type="url" name="campaign[cta_url]" value="<?php echo esc_attr( (string) $c['cta_url'] ); ?>" placeholder="https://..." />
						</label>

						<div class="wsp-ps-section-title"><?php esc_html_e( '4. Coupon Auto-Apply, Schedule & Live Countdown', 'wsp-elementor-product' ); ?></div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'WooCommerce Coupon Code (Optional)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[coupon_code]" id="wsp-ps-coupon" list="wsp-ps-coupons-list" value="<?php echo esc_attr( (string) $c['coupon_code'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. BLACKFRIDAY30', 'wsp-elementor-product' ); ?>" />
							<datalist id="wsp-ps-coupons-list">
								<?php foreach ( $coupons as $code ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" />
								<?php endforeach; ?>
							</datalist>
						</label>

						<label class="wsp-hub-check" style="align-self:end;">
							<input type="checkbox" name="campaign[auto_apply_coupon]" value="yes" <?php checked( 'yes', $c['auto_apply_coupon'] ); ?> />
							<span><?php esc_html_e( 'Copy & Auto-Apply Coupon on Click (Queues even if cart is empty)', 'wsp-elementor-product' ); ?></span>
						</label>

						<label class="wsp-hub-check">
							<input type="checkbox" name="campaign[show_countdown]" id="wsp-ps-cd-on" value="yes" <?php checked( 'yes', $c['show_countdown'] ); ?> />
							<span><?php esc_html_e( 'Display Live Urgency Countdown Timer', 'wsp-elementor-product' ); ?></span>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Countdown Mode', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[countdown_mode]">
								<option value="evergreen_hours" <?php selected( 'evergreen_hours', $c['countdown_mode'] ); ?>><?php esc_html_e( 'Evergreen Visitor Timer (Hours from first view)', 'wsp-elementor-product' ); ?></option>
								<option value="fixed_end" <?php selected( 'fixed_end', $c['countdown_mode'] ); ?>><?php esc_html_e( 'Fixed Campaign End Date & Time Below', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Evergreen Duration (Hours)', 'wsp-elementor-product' ); ?></span>
							<input type="number" min="1" max="720" name="campaign[countdown_hours]" value="<?php echo esc_attr( (string) $c['countdown_hours'] ); ?>" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Schedule Start (Store Timezone)', 'wsp-elementor-product' ); ?></span>
							<input type="datetime-local" name="campaign[start_at]" id="wsp-ps-start-at" value="<?php echo esc_attr( (string) $c['start_at'] ); ?>" />
							<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
								<button type="button" class="button button-small" id="wsp-ps-clear-start"><?php esc_html_e( 'Start Immediately (Clear)', 'wsp-elementor-product' ); ?></button>
								<button type="button" class="button button-small" id="wsp-ps-now-start"><?php esc_html_e( 'Set Store Now', 'wsp-elementor-product' ); ?></button>
							</div>
							<small id="wsp-ps-sched-hint" style="color:#64748b;line-height:1.4;">
								<?php echo esc_html( sprintf( __( 'Store Time now: %1$s (%2$s)', 'wsp-elementor-product' ), $store_now_hr, $store_tz_lbl ) ); ?>
							</small>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Schedule End (Store Timezone)', 'wsp-elementor-product' ); ?></span>
							<input type="datetime-local" name="campaign[end_at]" id="wsp-ps-end-at" value="<?php echo esc_attr( (string) $c['end_at'] ); ?>" />
							<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
								<button type="button" class="button button-small" id="wsp-ps-clear-end"><?php esc_html_e( 'No End Date', 'wsp-elementor-product' ); ?></button>
							</div>
						</label>

						<div class="wsp-ps-section-title"><?php esc_html_e( '5. Featured WooCommerce Products Inside Popup', 'wsp-elementor-product' ); ?></div>

						<div class="wsp-hub-field" style="grid-column:1 / -1;">
							<span><?php esc_html_e( 'Search & Attach Products (Up to 8 — Live Price, Thumbnail & Quick Add-to-Cart)', 'wsp-elementor-product' ); ?></span>
							<input type="text" id="wsp-ps-prod-search" placeholder="<?php esc_attr_e( 'Type product name or ID to attach...', 'wsp-elementor-product' ); ?>" autocomplete="off" />
							<div id="wsp-ps-search-results" class="wsp-ps-search-drop" hidden></div>
							<input type="hidden" name="campaign[product_ids]" id="wsp-ps-prod-ids" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $c['product_ids'] ) ) ); ?>" />
							<div class="wsp-ps-prod-chips" id="wsp-ps-prod-chips">
								<?php foreach ( $linked_prods as $lp ) : ?>
									<span class="wsp-ps-prod-chip" data-pid="<?php echo esc_attr( (string) $lp['id'] ); ?>">
										<span><?php echo esc_html( $lp['title'] . ' (#' . $lp['id'] . ')' ); ?></span>
										<button type="button" class="wsp-ps-rm-prod" aria-label="Remove">&times;</button>
									</span>
								<?php endforeach; ?>
							</div>
						</div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Product Display Layout', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[product_layout]">
								<option value="grid" <?php selected( 'grid', $c['product_layout'] ); ?>><?php esc_html_e( 'Compact Multi-Product Showcase Grid', 'wsp-elementor-product' ); ?></option>
								<option value="hero" <?php selected( 'hero', $c['product_layout'] ); ?>><?php esc_html_e( 'Hero Product Spotlight Card', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-check" style="align-self:end;">
							<input type="checkbox" name="campaign[show_add_to_cart]" value="yes" <?php checked( 'yes', $c['show_add_to_cart'] ); ?> />
							<span><?php esc_html_e( 'Show AJAX Add-to-Cart Button on Simple Products', 'wsp-elementor-product' ); ?></span>
						</label>

						<div class="wsp-ps-section-title"><?php esc_html_e( '6. Triggers, Page/Audience Targeting & Frequency Rules', 'wsp-elementor-product' ); ?></div>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Trigger Condition', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[trigger_type]">
								<option value="immediate" <?php selected( 'immediate', $c['trigger_type'] ); ?>><?php esc_html_e( 'Immediate on Page Load (Best for Sticky Bars)', 'wsp-elementor-product' ); ?></option>
								<option value="time_delay" <?php selected( 'time_delay', $c['trigger_type'] ); ?>><?php esc_html_e( 'Time Delay (Seconds)', 'wsp-elementor-product' ); ?></option>
								<option value="scroll_pct" <?php selected( 'scroll_pct', $c['trigger_type'] ); ?>><?php esc_html_e( 'Scroll Depth (%)', 'wsp-elementor-product' ); ?></option>
								<option value="exit_intent" <?php selected( 'exit_intent', $c['trigger_type'] ); ?>><?php esc_html_e( 'Exit Intent (Mouse Leave Viewport Top)', 'wsp-elementor-product' ); ?></option>
								<option value="idle_sec" <?php selected( 'idle_sec', $c['trigger_type'] ); ?>><?php esc_html_e( 'Visitor Inactivity / Idle (Seconds)', 'wsp-elementor-product' ); ?></option>
								<option value="click_selector" <?php selected( 'click_selector', $c['trigger_type'] ); ?>><?php esc_html_e( 'On Click of CSS Selector / Button', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Delay (s) / Scroll (%) / Idle (s)', 'wsp-elementor-product' ); ?></span>
							<div style="display:flex;gap:6px;">
								<input type="number" min="0" max="120" name="campaign[delay_sec]" value="<?php echo esc_attr( (string) $c['delay_sec'] ); ?>" title="Delay sec" style="width:33%;" />
								<input type="number" min="5" max="95" name="campaign[scroll_pct]" value="<?php echo esc_attr( (string) $c['scroll_pct'] ); ?>" title="Scroll %" style="width:33%;" />
								<input type="number" min="3" max="300" name="campaign[idle_sec]" value="<?php echo esc_attr( (string) $c['idle_sec'] ); ?>" title="Idle sec" style="width:34%;" />
							</div>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Click Trigger CSS Selector (If Selected Above)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="campaign[trigger_selector]" value="<?php echo esc_attr( (string) $c['trigger_selector'] ); ?>" placeholder=".promo-btn, #vip-trigger" />
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Target Pages', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[target_pages]">
								<option value="all" <?php selected( 'all', $c['target_pages'] ); ?>><?php esc_html_e( 'All Storefront Pages (Checkout Protected)', 'wsp-elementor-product' ); ?></option>
								<option value="home" <?php selected( 'home', $c['target_pages'] ); ?>><?php esc_html_e( 'Homepage Only', 'wsp-elementor-product' ); ?></option>
								<option value="shop" <?php selected( 'shop', $c['target_pages'] ); ?>><?php esc_html_e( 'Shop & Category Archives', 'wsp-elementor-product' ); ?></option>
								<option value="product" <?php selected( 'product', $c['target_pages'] ); ?>><?php esc_html_e( 'Single Product Pages', 'wsp-elementor-product' ); ?></option>
								<option value="cart" <?php selected( 'cart', $c['target_pages'] ); ?>><?php esc_html_e( 'Cart Page', 'wsp-elementor-product' ); ?></option>
								<option value="custom_urls" <?php selected( 'custom_urls', $c['target_pages'] ); ?>><?php esc_html_e( 'Custom URL Contains Rules', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Target Audience & Cart State', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[target_audience]">
								<option value="all" <?php selected( 'all', $c['target_audience'] ); ?>><?php esc_html_e( 'Everyone', 'wsp-elementor-product' ); ?></option>
								<option value="guests" <?php selected( 'guests', $c['target_audience'] ); ?>><?php esc_html_e( 'Guest Visitors Only', 'wsp-elementor-product' ); ?></option>
								<option value="logged_in" <?php selected( 'logged_in', $c['target_audience'] ); ?>><?php esc_html_e( 'Logged-In Customers Only', 'wsp-elementor-product' ); ?></option>
								<option value="cart_non_empty" <?php selected( 'cart_non_empty', $c['target_audience'] ); ?>><?php esc_html_e( 'Shoppers With Items in Cart', 'wsp-elementor-product' ); ?></option>
								<option value="cart_empty" <?php selected( 'cart_empty', $c['target_audience'] ); ?>><?php esc_html_e( 'Shoppers With Empty Cart', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Device Visibility', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[device]">
								<option value="all" <?php selected( 'all', $c['device'] ); ?>><?php esc_html_e( 'Desktop & Mobile', 'wsp-elementor-product' ); ?></option>
								<option value="desktop" <?php selected( 'desktop', $c['device'] ); ?>><?php esc_html_e( 'Desktop Only (>768px)', 'wsp-elementor-product' ); ?></option>
								<option value="mobile" <?php selected( 'mobile', $c['device'] ); ?>><?php esc_html_e( 'Mobile Only (<=768px)', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Frequency / Dismiss Cooldown', 'wsp-elementor-product' ); ?></span>
							<div style="display:flex;gap:6px;">
								<select name="campaign[dismiss_mode]" style="flex:1;">
									<option value="hours" <?php selected( 'hours', $c['dismiss_mode'] ); ?>><?php esc_html_e( 'Cooldown (Hours)', 'wsp-elementor-product' ); ?></option>
									<option value="days" <?php selected( 'days', $c['dismiss_mode'] ); ?>><?php esc_html_e( 'Cooldown (Days × Hours)', 'wsp-elementor-product' ); ?></option>
									<option value="session" <?php selected( 'session', $c['dismiss_mode'] ); ?>><?php esc_html_e( 'Once Per Browser Session', 'wsp-elementor-product' ); ?></option>
									<option value="once_ever" <?php selected( 'once_ever', $c['dismiss_mode'] ); ?>><?php esc_html_e( 'Show Only Once Ever', 'wsp-elementor-product' ); ?></option>
								</select>
								<input type="number" min="1" max="720" name="campaign[cooldown_hours]" value="<?php echo esc_attr( (string) $c['cooldown_hours'] ); ?>" style="width:76px;" />
							</div>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Custom URL Substrings (One per line, for Custom URLs target)', 'wsp-elementor-product' ); ?></span>
							<textarea name="campaign[target_url_patterns]" rows="2" placeholder="/black-friday&#10;/collections/rings"><?php echo esc_textarea( (string) $c['target_url_patterns'] ); ?></textarea>
						</label>

						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Restrict to Product Categories (Optional)', 'wsp-elementor-product' ); ?></span>
							<select name="campaign[target_categories][]" multiple size="3" style="height:auto;">
								<?php if ( is_array( $cats ) ) : ?>
									<?php foreach ( $cats as $ct ) : ?>
										<?php if ( $ct instanceof \WP_Term ) : ?>
											<option value="<?php echo esc_attr( (string) $ct->term_id ); ?>" <?php echo in_array( (int) $ct->term_id, (array) $c['target_categories'], true ) ? 'selected' : ''; ?>>
												<?php echo esc_html( $ct->name ); ?>
											</option>
										<?php endif; ?>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</label>

						<label class="wsp-hub-check">
							<input type="checkbox" name="campaign[hide_after_convert]" value="yes" <?php checked( 'yes', $c['hide_after_convert'] ); ?> />
							<span><?php esc_html_e( 'Stop showing to visitors after they apply coupon or click CTA', 'wsp-elementor-product' ); ?></span>
						</label>

						<label class="wsp-hub-check">
							<input type="checkbox" name="campaign[suppress_nudge]" value="yes" <?php checked( 'yes', $c['suppress_nudge'] ); ?> />
							<span><?php esc_html_e( 'Coordinate with Similar Product Nudge (Prevent simultaneous popups)', 'wsp-elementor-product' ); ?></span>
						</label>
					</div>
				</div>

				<aside class="wsp-ps-preview-sticky">
					<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
						<strong style="font-size:13px;color:#0f172a;"><?php esc_html_e( 'Live Campaign Preview', 'wsp-elementor-product' ); ?></strong>
						<span style="font-size:11px;color:#64748b;" id="wsp-ps-prev-mode-lbl"></span>
					</div>
					<div class="wsp-ps-preview-stage">
						<div class="wsp-ps-prev-card" id="wsp-ps-prev-card"></div>
					</div>
					<p style="font-size:11.5px;color:#64748b;margin:10px 0 0;line-height:1.45;">
						<?php esc_html_e( 'Mobile artwork automatically activates below 768px viewport width. When both Desktop and Mobile images are omitted in Poster mode, no empty popup renders.', 'wsp-elementor-product' ); ?>
					</p>
				</aside>
			</div>
		</form>

		<script>
		(function(){
			var searchNonce = <?php echo wp_json_encode( wp_create_nonce( self::NONCE_STUDIO ) ); ?>;
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var deskTitle = <?php echo wp_json_encode( __( 'Select Desktop Poster Image', 'wsp-elementor-product' ) ); ?>;
			var mobTitle = <?php echo wp_json_encode( __( 'Select Mobile Poster Image', 'wsp-elementor-product' ) ); ?>;
			var useText = <?php echo wp_json_encode( __( 'Use Selected Image', 'wsp-elementor-product' ) ); ?>;
			var i18nMap = <?php echo wp_json_encode( self::get_all_frontend_i18n_bundles() ); ?>;
			var presetGroups = <?php echo wp_json_encode( self::get_preset_translations() ); ?>;
			var defaultSiteLang = <?php echo wp_json_encode( $def_site_lang ); ?>;
			var adminHubLang = <?php echo wp_json_encode( $admin_hub_lang ); ?>;
			var langHomeMap = <?php echo wp_json_encode( $lang_home_map ); ?>;
			var campaignId = <?php echo wp_json_encode( (string) $c['id'] ); ?>;

			var langSel = document.getElementById('wsp-ps-lang');
			var nameInp = document.getElementById('wsp-ps-name');
			var testLiveEl = document.getElementById('wsp-ps-test-live');
			var themeSel = document.getElementById('wsp-ps-theme');
			var bgInp = document.getElementById('wsp-ps-bg');
			var txtInp = document.getElementById('wsp-ps-text');
			var accInp = document.getElementById('wsp-ps-accent');
			var modeSel = document.getElementById('wsp-ps-content-mode');
			var badgeInp = document.getElementById('wsp-ps-badge');
			var teaserInp = document.getElementById('wsp-ps-teaser');
			var headInp = document.getElementById('wsp-ps-headline');
			var subInp = document.getElementById('wsp-ps-sub');
			var ctaInp = document.getElementById('wsp-ps-cta');
			var cpnInp = document.getElementById('wsp-ps-coupon');
			var cdCheck = document.getElementById('wsp-ps-cd-on');
			var deskUrl = document.getElementById('wsp-ps-desk-url');
			var mobUrl = document.getElementById('wsp-ps-mob-url');
			var prevCard = document.getElementById('wsp-ps-prev-card');
			var prevModeLbl = document.getElementById('wsp-ps-prev-mode-lbl');

			function esc(s) {
				var d = document.createElement('div');
				d.textContent = String(s || '');
				return d.innerHTML;
			}

			function resolvePreviewLang() {
				var raw = langSel ? String(langSel.value || 'all').toLowerCase() : 'all';
				if (!raw || raw === 'all') {
					raw = (defaultSiteLang && defaultSiteLang !== 'en') ? defaultSiteLang : (adminHubLang || defaultSiteLang || 'en');
				}
				raw = raw.slice(0, 2);
				return i18nMap[raw] ? raw : 'en';
			}

			function localizePresetField(inp, targetLang) {
				if (!inp || !inp.value) return;
				var cur = inp.value.trim();
				if (!cur) return;
				for (var i = 0; i < presetGroups.length; i++) {
					var grp = presetGroups[i];
					var matched = false;
					Object.keys(grp).forEach(function(k){
						if (grp[k] === cur) matched = true;
					});
					if (matched) {
						inp.value = grp[targetLang] || grp.en || cur;
						return;
					}
				}
			}

			function syncTestLiveHref() {
				if (!testLiveEl || !campaignId) return;
				var raw = langSel ? String(langSel.value || 'all').toLowerCase() : 'all';
				var base = langHomeMap[raw] || langHomeMap.all || '';
				if (!base) return;
				var sep = base.indexOf('?') !== -1 ? '&' : '?';
				testLiveEl.href = base + sep + 'wsp_preview_popup=' + encodeURIComponent(campaignId);
			}

			function renderPreview() {
				if (!prevCard) return;
				var pLang = resolvePreviewLang();
				var dict = i18nMap[pLang] || i18nMap.en || {};
				var isRtlPrev = (pLang === 'fa' || pLang === 'ar');
				var mode = modeSel ? modeSel.value : 'rich_card';
				var bg = bgInp ? bgInp.value : '#0E0E13';
				var tx = txtInp ? txtInp.value : '#F8F5EE';
				var ac = accInp ? accInp.value : '#D4AF37';
				var img = (deskUrl && deskUrl.value) ? deskUrl.value : (mobUrl ? mobUrl.value : '');
				if (prevModeLbl) prevModeLbl.textContent = mode.replace(/_/g, ' ').toUpperCase() + ' · ' + pLang.toUpperCase();

				prevCard.dir = isRtlPrev ? 'rtl' : 'ltr';
				var dLbl = dict.days || 'Days', hLbl = dict.hours || 'Hours', mLbl = dict.mins || 'Min', sLbl = dict.secs || 'Sec';
				var endsRaw = dict.endsIn || 'Ends in';
				var endsLbl = endsRaw;
				var endsLetterSp = isRtlPrev ? '0' : '.03em';
				var closePillHtml = '<div style="display:flex;justify-content:flex-end;width:100%;margin-bottom:8px;"><span style="width:30px;height:30px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(145deg,#1f2029,#0e0e13);color:#fff;border:1px solid ' + esc(ac) + ';box-shadow:0 8px 18px rgba(0,0,0,.28);"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></span></div>';

				if (mode === 'poster_image') {
					prevCard.className = 'wsp-ps-prev-card is-poster';
					prevCard.style.background = 'transparent';
					prevCard.style.border = 'none';
					prevCard.style.boxShadow = 'none';
					var hasCdPoster = cdCheck && cdCheck.checked;
					var posterFrame = img
						? '<div style="border-radius:16px;overflow:hidden;box-shadow:0 18px 40px rgba(15,23,42,.24);background:' + esc(bg) + ';"><img class="wsp-ps-prev-poster-img" src="' + esc(img) + '" alt="Poster Preview" /></div>'
						: '<div style="padding:40px 20px;text-align:center;opacity:0.75;font-size:13px;background:' + esc(bg) + ';border-radius:16px;">Upload Desktop or Mobile Poster artwork on the left to preview edge-to-edge poster mode.</div>';
					var dockHtml = hasCdPoster
						? '<div dir="' + (isRtlPrev ? 'rtl' : 'ltr') + '" style="margin:10px auto 0;display:inline-flex;align-items:center;flex-wrap:wrap;justify-content:center;gap:8px;padding:8px 14px;border-radius:14px;background:' + esc(bg) + ';color:' + esc(tx) + ';border:1px solid ' + esc(ac) + ';box-shadow:0 12px 28px rgba(0,0,0,.3);font-size:11px;font-weight:800;"><span style="color:' + esc(ac) + ';letter-spacing:' + endsLetterSp + ';">' + esc(endsLbl) + '</span><span dir="ltr" style="display:inline-flex;align-items:center;gap:6px;"><span style="padding:4px 7px;border-radius:8px;background:rgba(255,255,255,.1);border-bottom:2px solid ' + esc(ac) + ';">06 <small style="color:' + esc(ac) + ';">' + esc(dLbl) + '</small></span>:<span style="padding:4px 7px;border-radius:8px;background:rgba(255,255,255,.1);border-bottom:2px solid ' + esc(ac) + ';">01 <small style="color:' + esc(ac) + ';">' + esc(hLbl) + '</small></span>:<span style="padding:4px 7px;border-radius:8px;background:rgba(255,255,255,.1);border-bottom:2px solid ' + esc(ac) + ';">25 <small style="color:' + esc(ac) + ';">' + esc(mLbl) + '</small></span>:<span style="padding:4px 7px;border-radius:8px;background:rgba(255,255,255,.1);border-bottom:2px solid ' + esc(ac) + ';">36 <small style="color:' + esc(ac) + ';">' + esc(sLbl) + '</small></span></span></div>'
						: '';
					var cpnHint = cpnInp && cpnInp.value ? ('<div style="margin-top:8px;font-size:11px;color:#475569;font-weight:600;">' + esc(dict.tapPosterHint || 'Tap poster to copy & apply:') + ' <strong>' + esc(cpnInp.value) + '</strong></div>') : '';
					prevCard.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;">' + closePillHtml + posterFrame + dockHtml + cpnHint + '</div>';
					return;
				}
				if (mode === 'custom_elementor') {
					prevCard.className = 'wsp-ps-prev-card';
					prevCard.style.background = 'transparent';
					prevCard.style.border = 'none';
					prevCard.style.boxShadow = 'none';
					prevCard.innerHTML = closePillHtml + '<div style="padding:28px 16px;text-align:center;font-size:13px;border-radius:16px;background:' + esc(bg) + ';color:' + esc(tx) + ';border:1px solid rgba(255,255,255,0.14);box-shadow:0 16px 36px rgba(15,23,42,.2);"><strong>' + esc(dict.customElTitle || 'Custom Elementor Template') + '</strong><br><span style="opacity:.75;">' + esc(dict.customElDesc || '') + '</span></div>';
					return;
				}
				if (mode === 'announcement_bar') {
					prevCard.className = 'wsp-ps-prev-card';
					prevCard.style.background = 'transparent';
					prevCard.style.border = 'none';
					prevCard.style.boxShadow = 'none';
					var bBadge = badgeInp ? badgeInp.value : '';
					var bHl = headInp ? headInp.value : '';
					var bCta = ctaInp ? ctaInp.value : '';
					var bCpn = cpnInp ? cpnInp.value : '';
					var bHasCd = cdCheck && cdCheck.checked;
					var barHtml = '<div style="padding:12px 14px;border-radius:14px;background:' + esc(bg) + ';color:' + esc(tx) + ';border:1px solid ' + esc(ac) + ';box-shadow:0 14px 30px rgba(15,23,42,.22);display:flex;flex-direction:column;gap:10px;">';
					barHtml += '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">';
					if (bBadge) barHtml += '<span style="padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;background:' + esc(ac) + ';color:#fff;">' + esc(bBadge) + '</span>';
					if (bHasCd) barHtml += '<span dir="ltr" style="display:inline-flex;gap:4px;font-size:10.5px;font-weight:800;"><span style="padding:3px 6px;border-radius:6px;background:rgba(128,128,128,.22);">06 ' + esc(dLbl) + '</span><span style="padding:3px 6px;border-radius:6px;background:rgba(128,128,128,.22);">01 ' + esc(hLbl) + '</span><span style="padding:3px 6px;border-radius:6px;background:rgba(128,128,128,.22);">25 ' + esc(mLbl) + '</span><span style="padding:3px 6px;border-radius:6px;background:rgba(128,128,128,.22);">36 ' + esc(sLbl) + '</span></span>';
					barHtml += '<span style="width:24px;height:24px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:rgba(128,128,128,.22);"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></span>';
					barHtml += '</div>';
					if (bHl) barHtml += '<div style="font-size:13px;font-weight:700;line-height:1.4;">' + esc(bHl) + '</div>';
					barHtml += '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">';
					if (bCpn) barHtml += '<span style="padding:4px 10px;border-radius:8px;border:1px dashed ' + esc(ac) + ';font-size:11px;font-weight:800;color:' + esc(ac) + ';">' + esc(bCpn) + ' · ' + esc(dict.copyCode || 'Copy Code') + '</span>';
					if (bCta) barHtml += '<span style="padding:6px 12px;border-radius:8px;background:' + esc(ac) + ';color:#fff;font-size:11.5px;font-weight:700;">' + esc(bCta) + '</span>';
					barHtml += '</div></div>';
					prevCard.innerHTML = barHtml;
					return;
				}
				prevCard.className = 'wsp-ps-prev-card';
				prevCard.style.background = 'transparent';
				prevCard.style.border = 'none';
				prevCard.style.boxShadow = 'none';
				var badge = badgeInp ? badgeInp.value : '';
				var hl = headInp ? headInp.value : '';
				var sb = subInp ? subInp.value : '';
				var cta = ctaInp ? ctaInp.value : '';
				var cpn = cpnInp ? cpnInp.value : '';
				var hasCd = cdCheck && cdCheck.checked;
				var out = '';
				if (badge) out += '<div style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:10px;font-weight:800;letter-spacing:' + (isRtlPrev ? '0' : '.08em') + ';background:' + esc(ac) + ';color:#fff;margin-bottom:10px;">' + esc(badge) + '</div>';
				if (img && mode === 'rich_card') out += '<div style="margin-bottom:12px;"><img src="' + esc(img) + '" style="width:100%;max-height:130px;object-fit:cover;border-radius:10px;" alt="" /></div>';
				if (hl) out += '<div style="font-size:19px;font-weight:800;line-height:1.25;margin-bottom:6px;">' + esc(hl) + '</div>';
				if (sb) out += '<div style="font-size:13px;opacity:.82;line-height:1.45;margin-bottom:12px;">' + esc(sb) + '</div>';
				if (hasCd) out += '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;"><span style="font-size:11px;font-weight:700;opacity:.85;">' + esc(endsRaw) + ':</span><div dir="ltr" style="display:inline-flex;gap:5px;font-size:11px;font-weight:700;"><span style="padding:5px 8px;border-radius:7px;background:rgba(128,128,128,.18);">06 ' + esc(dLbl) + '</span><span style="padding:5px 8px;border-radius:7px;background:rgba(128,128,128,.18);">01 ' + esc(hLbl) + '</span><span style="padding:5px 8px;border-radius:7px;background:rgba(128,128,128,.18);">25 ' + esc(mLbl) + '</span><span style="padding:5px 8px;border-radius:7px;background:rgba(128,128,128,.18);">36 ' + esc(sLbl) + '</span></div></div>';
				if (cpn) out += '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border:1px dashed ' + esc(ac) + ';border-radius:10px;margin-bottom:12px;font-weight:800;letter-spacing:.06em;"><span>' + esc(cpn) + '</span><span style="font-size:11px;color:' + esc(ac) + ';">' + esc(dict.copyApplyShort || 'COPY & APPLY') + '</span></div>';
				if (cta) out += '<div><span style="display:inline-block;padding:10px 18px;border-radius:10px;background:' + esc(ac) + ';color:#fff;font-size:13px;font-weight:700;">' + esc(cta) + '</span></div>';
				prevCard.innerHTML = closePillHtml + '<div style="padding:20px;border-radius:16px;background:' + esc(bg) + ';color:' + esc(tx) + ';border:1px solid rgba(255,255,255,0.14);box-shadow:0 18px 40px rgba(15,23,42,.22);">' + out + '</div>';
			}

			if (langSel) {
				langSel.addEventListener('change', function(){
					var tLang = resolvePreviewLang();
					[nameInp, badgeInp, teaserInp, headInp, subInp, ctaInp].forEach(function(inp){
						localizePresetField(inp, tLang);
					});
					syncTestLiveHref();
					renderPreview();
				});
			}

			if (themeSel) {
				themeSel.addEventListener('change', function(){
					var opt = themeSel.options[themeSel.selectedIndex];
					if (opt && opt.getAttribute('data-bg')) {
						if (bgInp) bgInp.value = opt.getAttribute('data-bg');
						if (txtInp) txtInp.value = opt.getAttribute('data-text');
						if (accInp) accInp.value = opt.getAttribute('data-accent');
					}
					renderPreview();
				});
			}
			[bgInp, txtInp, accInp].forEach(function(inp){
				if (inp) inp.addEventListener('input', function(){
					if (themeSel) themeSel.value = 'custom';
					renderPreview();
				});
			});
			[modeSel, badgeInp, headInp, subInp, ctaInp, cpnInp, cdCheck, deskUrl, mobUrl].forEach(function(el){
				if (el) {
					el.addEventListener('input', renderPreview);
					el.addEventListener('change', renderPreview);
				}
			});
			renderPreview();

			// WordPress Media Library integration for Desktop & Mobile Posters.
			document.querySelectorAll('.wsp-ps-pick-media').forEach(function(btn){
				btn.addEventListener('click', function(){
					if (!window.wp || !window.wp.media) return;
					var target = btn.getAttribute('data-target');
					var frame = window.wp.media({
						title: target === 'mob' ? mobTitle : deskTitle,
						button: { text: useText },
						multiple: false
					});
					frame.on('select', function(){
						var att = frame.state().get('selection').first().toJSON();
						var idEl = document.getElementById('wsp-ps-' + target + '-id');
						var urlEl = document.getElementById('wsp-ps-' + target + '-url');
						var thEl = document.getElementById('wsp-ps-' + target + '-thumb');
						if (idEl) idEl.value = att.id || 0;
						if (urlEl) urlEl.value = att.url || '';
						if (thEl && att.url) thEl.src = att.url;
						renderPreview();
					});
					frame.open();
				});
			});
			document.querySelectorAll('.wsp-ps-clear-media').forEach(function(btn){
				btn.addEventListener('click', function(){
					var target = btn.getAttribute('data-target');
					var idEl = document.getElementById('wsp-ps-' + target + '-id');
					var urlEl = document.getElementById('wsp-ps-' + target + '-url');
					var thEl = document.getElementById('wsp-ps-' + target + '-thumb');
					if (idEl) idEl.value = 0;
					if (urlEl) urlEl.value = '';
					if (thEl) thEl.src = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
					renderPreview();
				});
			});

			// Live WooCommerce Product Search Picker.
			var pSearch = document.getElementById('wsp-ps-prod-search');
			var pResults = document.getElementById('wsp-ps-search-results');
			var pIdsInp = document.getElementById('wsp-ps-prod-ids');
			var pChips = document.getElementById('wsp-ps-prod-chips');
			var searchTimer = null;

			function getPidList() {
				if (!pIdsInp || !pIdsInp.value) return [];
				return pIdsInp.value.split(',').map(function(v){ return parseInt(v, 10); }).filter(function(n){ return n > 0; });
			}
			function setPidList(arr) {
				if (pIdsInp) pIdsInp.value = arr.slice(0, 8).join(',');
			}
			if (pChips) {
				pChips.addEventListener('click', function(ev){
					var rm = ev.target.closest('.wsp-ps-rm-prod');
					if (!rm) return;
					var chip = rm.closest('.wsp-ps-prod-chip');
					var pid = parseInt(chip.getAttribute('data-pid') || '0', 10);
					chip.remove();
					setPidList(getPidList().filter(function(x){ return x !== pid; }));
				});
			}
			if (pSearch && pResults) {
				pSearch.addEventListener('input', function(){
					clearTimeout(searchTimer);
					var q = pSearch.value.trim();
					searchTimer = setTimeout(function(){
						fetch(ajaxUrl + '?action=<?php echo esc_js( self::AJAX_SEARCH_PRODS ); ?>&nonce=' + encodeURIComponent(searchNonce) + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
							.then(function(r){ return r.json(); })
							.then(function(res){
								if (!res || !res.success || !res.data || !Array.isArray(res.data.items) || !res.data.items.length) {
									pResults.hidden = true;
									pResults.innerHTML = '';
									return;
								}
								pResults.innerHTML = res.data.items.map(function(it){
									return '<div class="wsp-ps-search-row" data-pid="' + it.id + '" data-title="' + esc(it.title) + '">' +
										'<img src="' + esc(it.image) + '" alt="" />' +
										'<div style="flex:1;min-width:0;"><strong>' + esc(it.title) + '</strong><div style="font-size:11.5px;color:#64748b;">' + esc(it.price) + ' · #' + it.id + '</div></div>' +
									'</div>';
								}).join('');
								pResults.hidden = false;
							})
							.catch(function(){ pResults.hidden = true; });
					}, 220);
				});
				pResults.addEventListener('click', function(ev){
					var row = ev.target.closest('.wsp-ps-search-row');
					if (!row) return;
					var pid = parseInt(row.getAttribute('data-pid') || '0', 10);
					var title = row.getAttribute('data-title') || ('#' + pid);
					var list = getPidList();
					if (pid > 0 && list.indexOf(pid) === -1 && list.length < 8) {
						list.push(pid);
						setPidList(list);
						var chip = document.createElement('span');
						chip.className = 'wsp-ps-prod-chip';
						chip.setAttribute('data-pid', String(pid));
						chip.innerHTML = '<span>' + esc(title + ' (#' + pid + ')') + '</span><button type="button" class="wsp-ps-rm-prod" aria-label="Remove">&times;</button>';
						pChips.appendChild(chip);
					}
					pSearch.value = '';
					pResults.hidden = true;
				});
			}

			// Schedule quick actions & live Store Timezone offset check.
			var startAtInp = document.getElementById('wsp-ps-start-at');
			var endAtInp = document.getElementById('wsp-ps-end-at');
			var schedHint = document.getElementById('wsp-ps-sched-hint');
			var storeNowIso = <?php echo wp_json_encode( $store_now_dt ); ?>;
			var storeTzLbl = <?php echo wp_json_encode( $store_tz_lbl ); ?>;
			var clearStartBtn = document.getElementById('wsp-ps-clear-start');
			var nowStartBtn = document.getElementById('wsp-ps-now-start');
			var clearEndBtn = document.getElementById('wsp-ps-clear-end');

			function checkScheduleHint() {
				if (!schedHint || !startAtInp) return;
				var sv = (startAtInp.value || '').trim();
				if (!sv) {
					schedHint.style.color = '#166534';
					schedHint.textContent = 'No Start Delay — displays immediately when Enabled. (Store Time: ' + storeNowIso.replace('T', ' ') + ' ' + storeTzLbl + ')';
					return;
				}
				if (sv > storeNowIso) {
					schedHint.style.color = '#b45309';
					schedHint.textContent = 'Warning: Start time (' + sv.replace('T', ' ') + ') is AFTER Store Time (' + storeNowIso.replace('T', ' ') + ' ' + storeTzLbl + ') — popup will stay Scheduled/hidden until then!';
				} else {
					schedHint.style.color = '#166534';
					schedHint.textContent = 'Active window started (Store Time: ' + storeNowIso.replace('T', ' ') + ' ' + storeTzLbl + ').';
				}
			}
			if (clearStartBtn && startAtInp) {
				clearStartBtn.addEventListener('click', function(){
					startAtInp.value = '';
					checkScheduleHint();
				});
			}
			if (nowStartBtn && startAtInp) {
				nowStartBtn.addEventListener('click', function(){
					startAtInp.value = storeNowIso;
					checkScheduleHint();
				});
			}
			if (clearEndBtn && endAtInp) {
				clearEndBtn.addEventListener('click', function(){
					endAtInp.value = '';
				});
			}
			if (startAtInp) {
				startAtInp.addEventListener('input', checkScheduleHint);
				startAtInp.addEventListener('change', checkScheduleHint);
				checkScheduleHint();
			}
		})();
		</script>
		<?php
	}
}
