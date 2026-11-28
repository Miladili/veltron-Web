<?php
/**
 * Checkout Conversion Engine & Visual Checkout Studio:
 *  - Modern Atelier Gold / Minimal / Obsidian / Nordic Glass Checkout Themes
 *  - Fast 2-Step Express, Luxury 3-Step Guided, 1-Page Modern Split, or Theme Default
 *  - WoodMart / Classic Theme / Elementor Flexbox Bulletproof Grid Compatibility
 *  - Full Polylang Multilingual Per-Language UI & Field Labels (Zero Cross-Language Leakage)
 *  - Full Visual Checkout Field Manager (toggle, reorder, resize 50%/100%, rename, & Custom Fields HPOS-safe)
 *  - Smart One-Click Order Bump, Compact Quantity Controls in Summary, Broken Payment Icon Healer & Trust Strip
 *  - High-converting Thank-You Loyalty & Referral Card
 *  - Interactive Real-Time Live Studio Preview inside WP Admin
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Checkout_Conversion {

	const OPTION_KEY       = 'wsp_checkout_conversion_settings';
	const MENU_SLUG        = 'wsp-checkout-bump';
	const NONCE_ADMIN      = 'wsp_co_admin_save';
	const AJAX_ORDER_BUMP  = 'wsp_toggle_order_bump';
	const AJAX_QTY_UPDATE  = 'wsp_co_update_item_qty';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Guard against duplicate bump / script rendering on the same request.
	 *
	 * @var bool
	 */
	private static $bump_rendered          = false;
	private static $script_printed         = false;
	private static $pll_registered         = false;
	private static $shell_rendered         = false;
	private static $vars_printed           = false;
	private static $next_printed           = false;
	private static $recap_printed          = false;
	private static $thankyou_tpl_rendered  = false;

	/**
	 * Check if module is enabled.
	 */
	public static function is_enabled(): bool {
		return ! class_exists( Admin_Hub::class ) || Admin_Hub::is_feature_enabled( 'checkout_conversion' );
	}

	/**
	 * Check if Veltron's custom high-converting Thank-You page template is enabled.
	 */
	public static function is_thankyou_page_enabled(): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enable_thankyou_page'] ?? 'yes' );
	}

	/**
	 * Mark that our dedicated templates/checkout/thankyou.php rendered so fallback hook card skips duplication.
	 */
	public static function mark_thankyou_template_rendered(): void {
		self::$thankyou_tpl_rendered = true;
	}

	/**
	 * Built-in multilingual copy catalog for WooCommerce payment gateways (`cod`, `bacs`, `cheque`).
	 * Prevents saved single-language strings (e.g. French "Paiement à la livraison") from leaking into German/English/Persian pages.
	 *
	 * @return array<string, array<string, array<string, string>>>
	 */
	public static function get_gateway_localized_catalog(): array {
		return array(
			'en' => array(
				'cod'    => array(
					'title'       => 'Cash on delivery',
					'description' => 'Pay with cash upon delivery.',
				),
				'bacs'   => array(
					'title'       => 'Direct bank transfer',
					'description' => 'Make your payment directly into our bank account. Please use your Order ID as the payment reference.',
				),
				'cheque' => array(
					'title'       => 'Check payments',
					'description' => 'Please send a check to our store address.',
				),
			),
			'de' => array(
				'cod'    => array(
					'title'       => 'Nachnahme',
					'description' => 'Bei Lieferung bar bezahlen.',
				),
				'bacs'   => array(
					'title'       => 'Direkte Banküberweisung',
					'description' => 'Überweisen Sie direkt an unsere Bankverbindung. Bitte geben Sie die Bestellnummer als Verwendungszweck an.',
				),
				'cheque' => array(
					'title'       => 'Zahlung per Scheck',
					'description' => 'Bitte senden Sie einen Scheck an unsere Geschäftsadresse.',
				),
			),
			'fr' => array(
				'cod'    => array(
					'title'       => 'Paiement à la livraison',
					'description' => 'Paiement en espèces à la livraison.',
				),
				'bacs'   => array(
					'title'       => 'Virement bancaire',
					'description' => 'Effectuez le paiement directement depuis votre compte bancaire. Veuillez utiliser l’ID de votre commande comme référence.',
				),
				'cheque' => array(
					'title'       => 'Paiement par chèque',
					'description' => 'Veuillez envoyer un chèque à l’adresse de notre boutique.',
				),
			),
			'fa' => array(
				'cod'    => array(
					'title'       => 'پرداخت هنگام تحویل (در محل)',
					'description' => 'هزینه سفارش را هنگام تحویل به‌صورت نقدی یا کارت‌خوان پرداخت کنید.',
				),
				'bacs'   => array(
					'title'       => 'انتقال مستقیم بانکی',
					'description' => 'مبلغ سفارش را مستقیماً به حساب بانکی ما واریز کرده و شماره سفارش را به عنوان شناسه واریز ثبت کنید.',
				),
				'cheque' => array(
					'title'       => 'پرداخت با چک',
					'description' => 'لطفاً چک خود را به آدرس فروشگاه ارسال نمایید.',
				),
			),
			'ar' => array(
				'cod'    => array(
					'title'       => 'الدفع عند الاستلام',
					'description' => 'ادفع نقداً عند استلام طلبك.',
				),
				'bacs'   => array(
					'title'       => 'تحويل بنكي مباشر',
					'description' => 'قم بتحويل المبلغ مباشرة إلى حسابنا البنكي مع استخدام رقم الطلب كمرجع للدفع.',
				),
				'cheque' => array(
					'title'       => 'الدفع بشيك',
					'description' => 'يرجى إرسال شيك إلى عنوان المتجر.',
				),
			),
			'es' => array(
				'cod'    => array(
					'title'       => 'Contra reembolso',
					'description' => 'Paga en efectivo al recibir tu pedido.',
				),
				'bacs'   => array(
					'title'       => 'Transferencia bancaria directa',
					'description' => 'Realiza el pago directamente en nuestra cuenta bancaria usando el número de pedido como referencia.',
				),
				'cheque' => array(
					'title'       => 'Pago con cheque',
					'description' => 'Envía un cheque a la dirección de nuestra tienda.',
				),
			),
			'it' => array(
				'cod'    => array(
					'title'       => 'Pagamento alla consegna',
					'description' => 'Paga in contanti al momento della consegna.',
				),
				'bacs'   => array(
					'title'       => 'Bonifico bancario diretto',
					'description' => 'Effettua il pagamento direttamente sul nostro conto bancario indicando l’ID ordine come causale.',
				),
				'cheque' => array(
					'title'       => 'Pagamento con assegno',
					'description' => 'Invia un assegno all’indirizzo del nostro negozio.',
				),
			),
			'nl' => array(
				'cod'    => array(
					'title'       => 'Onder rembours',
					'description' => 'Betaal contant bij levering.',
				),
				'bacs'   => array(
					'title'       => 'Directe bankoverschrijving',
					'description' => 'Maak het bedrag rechtstreeks over naar onze bankrekening met uw bestelnummer als referentie.',
				),
				'cheque' => array(
					'title'       => 'Betaling per cheque',
					'description' => 'Stuur een cheque naar ons winkeladres.',
				),
			),
		);
	}

	/**
	 * Built-in high-converting, warm, native Thank-You Page copy catalog for every supported language.
	 * Powers both live context-aware rendering and 1-click Auto-Generate Best Copy inside Admin Studio.
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, string>
	 */
	public static function get_thankyou_copy_catalog( string $lang = 'en' ): array {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$all   = array(
			'en' => array(
				'ty_badge'             => 'ORDER CONFIRMED',
				'ty_headline'          => 'Thank you for your order, {first_name}!',
				'ty_subtitle'          => 'We’ve sent your confirmation and receipt to {email}. Our atelier team is preparing your parcel with care.',
				'ty_steps_title'       => 'Order Progress',
				'ty_step_1'            => 'Order Confirmed',
				'ty_step_2'            => 'Careful Preparation',
				'ty_step_3'            => 'Insured Dispatch',
				'ty_next_title'        => 'What happens next?',
				'ty_next_note_default' => 'Our fulfillment team is preparing your items for quality inspection. You will receive tracking details via email as soon as your package ships.',
				'ty_next_note_cod'     => 'Your parcel is being prepared for immediate dispatch. Please have {total} ready in cash upon delivery.',
				'ty_next_note_bacs'    => 'Please transfer {total} to the bank details below using #{order_number} as your reference so we can ship immediately.',
				'ty_next_note_paid'    => 'Your payment of {total} has been confirmed. Our specialists are inspecting and packing your order right now.',
				'ty_promo_title'       => 'A gift for your next visit',
				'ty_promo_desc'        => 'Use this exclusive code on your next order as a thank-you from {site_name}.',
				'ty_support_title'     => 'Need help with your order?',
				'ty_support_body'      => 'Have a question about delivery timing or sizing? Our concierge team is happy to assist.',
				'ty_support_btn'       => 'Contact Concierge',
				'ty_shop_btn'          => 'Continue Shopping',
				'ty_orders_btn'        => 'View My Orders',
				'ty_print_btn'         => 'Print Receipt',
				'ty_items_title'       => 'Items in Your Order',
				'ty_summary_title'     => 'Order Totals',
				'ty_billing_title'     => 'Billing Address',
				'ty_shipping_title'    => 'Shipping Address',
				'ty_order_num_lbl'     => 'Order',
				'ty_date_lbl'          => 'Date',
				'ty_total_lbl'         => 'Total',
				'ty_payment_lbl'       => 'Payment Method',
				'ty_copy_btn'          => 'Copy',
				'ty_copied_btn'        => 'Copied',
				'ty_loyalty_kicker'    => 'VIP REWARDS CREDITED',
				'ty_loyalty_title'     => '+{points} loyalty points earned',
				'ty_loyalty_desc'      => 'Points are added to your account wallet and can be redeemed for exclusive discounts on future purchases.',
				'ty_ref_label'         => 'Share your personal invite link & earn bonus rewards:',
				'ty_recs_title'        => 'Picked to pair with your order',
			),
			'de' => array(
				'ty_badge'             => 'BESTELLUNG BESTÄTIGT',
				'ty_headline'          => 'Vielen Dank für Ihre Bestellung, {first_name}!',
				'ty_subtitle'          => 'Wir haben Ihre Bestellbestätigung an {email} gesendet. Unser Team bereitet Ihr Paket jetzt sorgfältig für Sie vor.',
				'ty_steps_title'       => 'Bestellstatus',
				'ty_step_1'            => 'Bestellung bestätigt',
				'ty_step_2'            => 'Qualitätsprüfung & Verpackung',
				'ty_step_3'            => 'Versicherter Versand',
				'ty_next_title'        => 'Wie geht es weiter?',
				'ty_next_note_default' => 'Unser Versandteam prüft und verpackt Ihre Artikel mit größter Sorgfalt. Sobald Ihr Paket unterwegs ist, erhalten Sie automatisch Ihre Sendungsverfolgung per E-Mail.',
				'ty_next_note_cod'     => 'Ihre Bestellung wird umgehend versandfertig gemacht. Bitte halten Sie den Betrag von {total} bei der Zustellung bar bereit.',
				'ty_next_note_bacs'    => 'Bitte überweisen Sie {total} unter Angabe Ihrer Bestellnummer #{order_number} auf die untenstehende Bankverbindung, damit wir sofort versenden können.',
				'ty_next_note_paid'    => 'Ihre Zahlung über {total} ist eingegangen. Unser Atelier bereitet Ihre Artikel ab sofort für den schnellen Versand vor.',
				'ty_promo_title'       => 'Ein Geschenk für Ihren nächsten Besuch',
				'ty_promo_desc'        => 'Nutzen Sie diesen persönlichen Gutscheincode bei Ihrer nächsten Bestellung bei {site_name}.',
				'ty_support_title'     => 'Fragen zu Ihrer Bestellung?',
				'ty_support_body'      => 'Möchten Sie etwas zur Lieferung oder einem Artikel klären? Unser Kundenservice hilft Ihnen jederzeit gerne weiter.',
				'ty_support_btn'       => 'Kundenservice kontaktieren',
				'ty_shop_btn'          => 'Weiter einkaufen',
				'ty_orders_btn'        => 'Meine Bestellungen',
				'ty_print_btn'         => 'Beleg drucken',
				'ty_items_title'       => 'Bestellte Artikel',
				'ty_summary_title'     => 'Kostenübersicht',
				'ty_billing_title'     => 'Rechnungsadresse',
				'ty_shipping_title'    => 'Lieferadresse',
				'ty_order_num_lbl'     => 'Bestellung',
				'ty_date_lbl'          => 'Datum',
				'ty_total_lbl'         => 'Gesamtsumme',
				'ty_payment_lbl'       => 'Zahlungsart',
				'ty_copy_btn'          => 'Kopieren',
				'ty_copied_btn'        => 'Kopiert',
				'ty_loyalty_kicker'    => 'VIP-TREUEPUNKTE',
				'ty_loyalty_title'     => '+{points} Treuepunkte gesammelt',
				'ty_loyalty_desc'      => 'Ihre Punkte werden Ihrem Konto gutgeschrieben und lassen sich beim nächsten Einkauf direkt gegen Rabatte einlösen.',
				'ty_ref_label'         => 'Freunde einladen & Bonuspunkte sichern:',
				'ty_recs_title'        => 'Passend zu Ihrer Bestellung',
			),
			'fr' => array(
				'ty_badge'             => 'COMMANDE CONFIRMÉE',
				'ty_headline'          => 'Merci pour votre commande, {first_name} !',
				'ty_subtitle'          => 'Votre confirmation et votre reçu ont été envoyés à {email}. Notre équipe prépare votre colis avec le plus grand soin.',
				'ty_steps_title'       => 'Suivi de préparation',
				'ty_step_1'            => 'Commande confirmée',
				'ty_step_2'            => 'Préparation soignée',
				'ty_step_3'            => 'Expédition assurée',
				'ty_next_title'        => 'Prochaines étapes',
				'ty_next_note_default' => 'Notre équipe prépare et contrôle vos articles. Vous recevrez votre lien de suivi par e-mail dès l’expédition du colis.',
				'ty_next_note_cod'     => 'Votre colis est en cours de préparation. Merci de préparer la somme de {total} en espèces lors de la livraison.',
				'ty_next_note_bacs'    => 'Veuillez effectuer le virement de {total} vers les coordonnées ci-dessous en indiquant la référence #{order_number}.',
				'ty_next_note_paid'    => 'Votre paiement de {total} est confirmé. Notre équipe prépare votre commande dès maintenant.',
				'ty_promo_title'       => 'Un cadeau pour votre prochaine visite',
				'ty_promo_desc'        => 'Profitez de ce code privilège lors de votre prochaine commande sur {site_name}.',
				'ty_support_title'     => 'Besoin d’assistance ?',
				'ty_support_body'      => 'Une question sur la livraison ou un article ? Notre service client vous répond avec plaisir.',
				'ty_support_btn'       => 'Contacter le support',
				'ty_shop_btn'          => 'Continuer vos achats',
				'ty_orders_btn'        => 'Mes commandes',
				'ty_print_btn'         => 'Imprimer le reçu',
				'ty_items_title'       => 'Articles commandés',
				'ty_summary_title'     => 'Récapitulatif financier',
				'ty_billing_title'     => 'Adresse de facturation',
				'ty_shipping_title'    => 'Adresse de livraison',
				'ty_order_num_lbl'     => 'Commande',
				'ty_date_lbl'          => 'Date',
				'ty_total_lbl'         => 'Total',
				'ty_payment_lbl'       => 'Moyen de paiement',
				'ty_copy_btn'          => 'Copier',
				'ty_copied_btn'        => 'Copié',
				'ty_loyalty_kicker'    => 'AVANTAGES VIP',
				'ty_loyalty_title'     => '+{points} points fidélité gagnés',
				'ty_loyalty_desc'      => 'Vos points sont crédités sur votre compte et convertibles en remises sur vos prochains achats.',
				'ty_ref_label'         => 'Parrainez vos proches et gagnez des points bonus :',
				'ty_recs_title'        => 'Sélectionnés pour accompagner votre commande',
			),
			'fa' => array(
				'ty_badge'             => 'سفارش شما با موفقیت ثبت شد',
				'ty_headline'          => '{first_name} عزیز، از خرید شما سپاسگزاریم!',
				'ty_subtitle'          => 'تاییدیه و فاکتور سفارش به نشانی {email} ارسال شد. همکاران ما سفارش شما را با دقت آماده ارسال می‌کنند.',
				'ty_steps_title'       => 'روند آماده‌سازی سفارش',
				'ty_step_1'            => 'ثبت و تایید سفارش',
				'ty_step_2'            => 'کنترل کیفیت و بسته‌بندی',
				'ty_step_3'            => 'ارسال بیمه‌شده',
				'ty_next_title'        => 'گام بعدی چیست؟',
				'ty_next_note_default' => 'سفارش شما در صف بررسی و بسته‌بندی قرار گرفت. به محض تحویل بسته به پست یا پیک، کد رهگیری برای شما ارسال خواهد شد.',
				'ty_next_note_cod'     => 'سفارش شما آماده ارسال است. لطفاً هنگام دریافت مرسوله مبلغ {total} را آماده داشته باشید.',
				'ty_next_note_bacs'    => 'لطفاً مبلغ {total} را با ذکر شماره سفارش #{order_number} به حساب بانکی زیر واریز کنید تا سفارش بلافاصله ارسال شود.',
				'ty_next_note_paid'    => 'پرداخت شما به مبلغ {total} تایید شد. بسته‌بندی تخصصی سفارش شما همین الان آغاز شده است.',
				'ty_promo_title'       => 'هدیه ویژه برای خرید بعدی شما',
				'ty_promo_desc'        => 'از این کد تخفیف اختصاصی می‌توانید در سفارش بعدی خود در {site_name} استفاده کنید.',
				'ty_support_title'     => 'نیاز به راهنمایی دارید؟',
				'ty_support_body'      => 'اگر پرسشی درباره زمان ارسال یا جزئیات سفارش دارید، تیم پشتیبانی همراه شماست.',
				'ty_support_btn'       => 'ارتباط با پشتیبانی',
				'ty_shop_btn'          => 'بازگشت به فروشگاه',
				'ty_orders_btn'        => 'مشاهده سفارش‌های من',
				'ty_print_btn'         => 'چاپ رسید',
				'ty_items_title'       => 'اقلام سفارش شما',
				'ty_summary_title'     => 'جزئیات مالی',
				'ty_billing_title'     => 'نشانی صورت‌حساب',
				'ty_shipping_title'    => 'نشانی تحویل',
				'ty_order_num_lbl'     => 'شماره سفارش',
				'ty_date_lbl'          => 'تاریخ',
				'ty_total_lbl'         => 'مبلغ کل',
				'ty_payment_lbl'       => 'روش پرداخت',
				'ty_copy_btn'          => 'کپی',
				'ty_copied_btn'        => 'کپی شد',
				'ty_loyalty_kicker'    => 'امتیاز باشگاه مشتریان',
				'ty_loyalty_title'     => '+{points} امتیاز وفاداری دریافت کردید',
				'ty_loyalty_desc'      => 'امتیاز این سفارش به کیف پول حساب شما افزوده می‌شود و در خریدهای بعدی قابل تبدیل به تخفیف است.',
				'ty_ref_label'         => 'لینک دعوت اختصاصی خود را با دوستان به اشتراک بگذارید:',
				'ty_recs_title'        => 'پیشنهادهای مکمل برای خرید شما',
			),
			'ar' => array(
				'ty_badge'             => 'تم تأكيد الطلب',
				'ty_headline'          => 'شكراً لطلبك، {first_name}!',
				'ty_subtitle'          => 'تم إرسال تأكيد الطلب إلى {email}. يقوم فريقنا الآن بتجهيز شحنتك بعناية فائقة.',
				'ty_steps_title'       => 'مراحل تجهيز الطلب',
				'ty_step_1'            => 'تأكيد الطلب',
				'ty_step_2'            => 'الفحص والتغليف',
				'ty_step_3'            => 'الشحن المؤمّن',
				'ty_next_title'        => 'ماذا سيحدث الآن؟',
				'ty_next_note_default' => 'يقوم فريقنا بتجهيز طلبك وفحصه. ستصلك تفاصيل التتبع عبر البريد الإلكتروني فور شحن الطرد.',
				'ty_next_note_cod'     => 'يتم تجهيز طلبك للشحن الفوري. يرجى تجهيز مبلغ {total} نقداً عند الاستلام.',
				'ty_next_note_bacs'    => 'يرجى تحويل {total} إلى الحساب البنكي أدناه مع ذكر رقم الطلب #{order_number} كمرجع.',
				'ty_next_note_paid'    => 'تم تأكيد دفعتك بقيمة {total}. فريقنا يقوم بتجهيز طلبك الآن.',
				'ty_promo_title'       => 'هدية لزيارتك القادمة',
				'ty_promo_desc'        => 'استخدم هذا الرمز الحصري في طلبك القادم من {site_name}.',
				'ty_support_title'     => 'هل تحتاج إلى مساعدة؟',
				'ty_support_body'      => 'هل لديك استفسار حول الشحن أو طلبك؟ يسعد فريق خدمة العملاء بمساعدتك.',
				'ty_support_btn'       => 'التواصل مع الدعم',
				'ty_shop_btn'          => 'متابعة التسوق',
				'ty_orders_btn'        => 'عرض طلباتي',
				'ty_print_btn'         => 'طباعة الإيصال',
				'ty_items_title'       => 'المنتجات في طلبك',
				'ty_summary_title'     => 'ملخص الفاتورة',
				'ty_billing_title'     => 'عنوان الفوترة',
				'ty_shipping_title'    => 'عنوان الشحن',
				'ty_order_num_lbl'     => 'الطلب',
				'ty_date_lbl'          => 'التاريخ',
				'ty_total_lbl'         => 'الإجمالي',
				'ty_payment_lbl'       => 'طريقة الدفع',
				'ty_copy_btn'          => 'نسخ',
				'ty_copied_btn'        => 'تم النسخ',
				'ty_loyalty_kicker'    => 'نقاط الولاء VIP',
				'ty_loyalty_title'     => 'ربحت +{points} نقطة ولاء',
				'ty_loyalty_desc'      => 'تُضاف النقاط إلى محفظة حسابك ويمكن استبدالها بخصومات في طلباتك القادمة.',
				'ty_ref_label'         => 'شارك رابط الدعوة الخاص بك واكسب مكافآت إضافية:',
				'ty_recs_title'        => 'منتجات مختارة لتكمل طلبك',
			),
			'es' => array(
				'ty_badge'             => 'PEDIDO CONFIRMADO',
				'ty_headline'          => '¡Gracias por tu pedido, {first_name}!',
				'ty_subtitle'          => 'Hemos enviado la confirmación y el recibo a {email}. Nuestro equipo está preparando tu paquete con todo cuidado.',
				'ty_steps_title'       => 'Estado del pedido',
				'ty_step_1'            => 'Pedido confirmado',
				'ty_step_2'            => 'Preparación y control',
				'ty_step_3'            => 'Envío asegurado',
				'ty_next_title'        => '¿Qué sigue ahora?',
				'ty_next_note_default' => 'Estamos preparando tus artículos. Recibirás el número de seguimiento por correo en cuanto salga el envío.',
				'ty_next_note_cod'     => 'Estamos preparando tu envío. Ten preparados {total} en efectivo para el momento de la entrega.',
				'ty_next_note_bacs'    => 'Realiza la transferencia de {total} a los datos bancarios inferiores indicando la referencia #{order_number}.',
				'ty_next_note_paid'    => 'Tu pago de {total} ha sido confirmado. Nuestro equipo está empaquetando tu pedido ahora mismo.',
				'ty_promo_title'       => 'Un regalo para tu próxima compra',
				'ty_promo_desc'        => 'Utiliza este código exclusivo en tu próximo pedido en {site_name}.',
				'ty_support_title'     => '¿Necesitas ayuda?',
				'ty_support_body'      => '¿Alguna duda sobre el envío o tu compra? Nuestro equipo está encantado de ayudarte.',
				'ty_support_btn'       => 'Contactar soporte',
				'ty_shop_btn'          => 'Seguir comprando',
				'ty_orders_btn'        => 'Ver mis pedidos',
				'ty_print_btn'         => 'Imprimir recibo',
				'ty_items_title'       => 'Artículos de tu pedido',
				'ty_summary_title'     => 'Resumen de totales',
				'ty_billing_title'     => 'Dirección de facturación',
				'ty_shipping_title'    => 'Dirección de envío',
				'ty_order_num_lbl'     => 'Pedido',
				'ty_date_lbl'          => 'Fecha',
				'ty_total_lbl'         => 'Total',
				'ty_payment_lbl'       => 'Método de pago',
				'ty_copy_btn'          => 'Copiar',
				'ty_copied_btn'        => 'Copiado',
				'ty_loyalty_kicker'    => 'PUNTOS VIP',
				'ty_loyalty_title'     => '+{points} puntos acumulados',
				'ty_loyalty_desc'      => 'Los puntos se acreditan en tu cuenta para canjearlos por descuentos en futuras compras.',
				'ty_ref_label'         => 'Comparte tu enlace de invitación y gana puntos extra:',
				'ty_recs_title'        => 'Seleccionados para combinar con tu pedido',
			),
			'it' => array(
				'ty_badge'             => 'ORDINE CONFERMATO',
				'ty_headline'          => 'Grazie per il tuo ordine, {first_name}!',
				'ty_subtitle'          => 'Abbiamo inviato la conferma e la ricevuta a {email}. Il nostro team sta preparando il tuo pacco con cura.',
				'ty_steps_title'       => 'Avanzamento ordine',
				'ty_step_1'            => 'Ordine confermato',
				'ty_step_2'            => 'Preparazione accurata',
				'ty_step_3'            => 'Spedizione assicurata',
				'ty_next_title'        => 'Cosa succede ora?',
				'ty_next_note_default' => 'Il nostro team sta controllando e imballando i tuoi articoli. Riceverai il tracking via email appena spedito.',
				'ty_next_note_cod'     => 'Il tuo pacco è in preparazione. Tieni pronti {total} in contanti al momento della consegna.',
				'ty_next_note_bacs'    => 'Effettua il bonifico di {total} utilizzando #{order_number} come causale per accelerare la spedizione.',
				'ty_next_note_paid'    => 'Il tuo pagamento di {total} è confermato. Il nostro team sta già preparando il tuo ordine.',
				'ty_promo_title'       => 'Un regalo per il tuo prossimo acquisto',
				'ty_promo_desc'        => 'Usa questo codice esclusivo sul tuo prossimo ordine su {site_name}.',
				'ty_support_title'     => 'Hai bisogno di aiuto?',
				'ty_support_body'      => 'Domande sulla spedizione o sul tuo ordine? Il nostro servizio clienti è a tua disposizione.',
				'ty_support_btn'       => 'Contatta il supporto',
				'ty_shop_btn'          => 'Continua lo shopping',
				'ty_orders_btn'        => 'I miei ordini',
				'ty_print_btn'         => 'Stampa ricevuta',
				'ty_items_title'       => 'Articoli ordinati',
				'ty_summary_title'     => 'Riepilogo importi',
				'ty_billing_title'     => 'Indirizzo di fatturazione',
				'ty_shipping_title'    => 'Indirizzo di spedizione',
				'ty_order_num_lbl'     => 'Ordine',
				'ty_date_lbl'          => 'Data',
				'ty_total_lbl'         => 'Totale',
				'ty_payment_lbl'       => 'Metodo di pagamento',
				'ty_copy_btn'          => 'Copia',
				'ty_copied_btn'        => 'Copiato',
				'ty_loyalty_kicker'    => 'PUNTI VIP',
				'ty_loyalty_title'     => '+{points} punti fedeltà guadagnati',
				'ty_loyalty_desc'      => 'I punti verranno accreditati sul tuo account per ottenere sconti sui prossimi acquisti.',
				'ty_ref_label'         => 'Condividi il tuo link invito e ottieni bonus:',
				'ty_recs_title'        => 'Consigliati con il tuo ordine',
			),
			'nl' => array(
				'ty_badge'             => 'BESTELLING BEVESTIGD',
				'ty_headline'          => 'Bedankt voor je bestelling, {first_name}!',
				'ty_subtitle'          => 'We hebben je bevestiging gestuurd naar {email}. Ons team maakt je pakket met zorg gereed.',
				'ty_steps_title'       => 'Bestelstatus',
				'ty_step_1'            => 'Bestelling bevestigd',
				'ty_step_2'            => 'Zorgvuldige verpakking',
				'ty_step_3'            => 'Verzekerde verzending',
				'ty_next_title'        => 'Wat gebeurt er nu?',
				'ty_next_note_default' => 'Ons team inspecteert en verpakt je artikelen. Zodra je pakket onderweg is ontvang je automatisch de track & trace.',
				'ty_next_note_cod'     => 'Je bestelling wordt direct verzendklaar gemaakt. Houd {total} contant gereed bij bezorging.',
				'ty_next_note_bacs'    => 'Maak {total} over met bestelnummer #{order_number} als referentie zodat wij direct kunnen verzenden.',
				'ty_next_note_paid'    => 'Je betaling van {total} is bevestigd. Ons team maakt je bestelling direct gereed.',
				'ty_promo_title'       => 'Een cadeau voor je volgende bezoek',
				'ty_promo_desc'        => 'Gebruik deze exclusieve kortingscode bij je volgende bestelling bij {site_name}.',
				'ty_support_title'     => 'Hulp nodig bij je bestelling?',
				'ty_support_body'      => 'Vragen over verzending of artikelen? Onze klantenservice helpt je graag verder.',
				'ty_support_btn'       => 'Contact opnemen',
				'ty_shop_btn'          => 'Verder winkelen',
				'ty_orders_btn'        => 'Mijn bestellingen',
				'ty_print_btn'         => 'Bon afdrukken',
				'ty_items_title'       => 'Bestelde artikelen',
				'ty_summary_title'     => 'Overzicht',
				'ty_billing_title'     => 'Factuuradres',
				'ty_shipping_title'    => 'Verzendadres',
				'ty_order_num_lbl'     => 'Bestelling',
				'ty_date_lbl'          => 'Datum',
				'ty_total_lbl'         => 'Totaal',
				'ty_payment_lbl'       => 'Betaalmethode',
				'ty_copy_btn'          => 'Kopieer',
				'ty_copied_btn'        => 'Gekopieerd',
				'ty_loyalty_kicker'    => 'VIP PUNTEN',
				'ty_loyalty_title'     => '+{points} spaarpunten verdiend',
				'ty_loyalty_desc'      => 'De punten worden toegevoegd aan je account voor korting op toekomstige aankopen.',
				'ty_ref_label'         => 'Deel je uitnodigingslink en verdien extra punten:',
				'ty_recs_title'        => 'Aanbevolen bij jouw bestelling',
			),
		);
		return $all[ $short ] ?? $all['en'];
	}

	/**
	 * Resolve a Thank-You Page string with smart placeholder substitution, per-language override & automatic fallback.
	 *
	 * @param string               $key  Catalog key (`ty_*`).
	 * @param array<string, mixed> $cfg  Saved checkout config.
	 * @param string               $lang Target 2-letter language.
	 * @param array<string, string> $vars Optional placeholder variables.
	 */
	public static function resolve_thankyou_text( string $key, array $cfg = array(), string $lang = '', array $vars = array() ): string {
		if ( empty( $cfg ) ) {
			$cfg = self::get_config();
		}
		$short  = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		$dict   = self::get_thankyou_copy_catalog( $short );
		$en_d   = self::get_thankyou_copy_catalog( 'en' );
		$is_rtl = in_array( $short, array( 'fa', 'ar', 'he' ), true );

		$raw = '';
		if ( isset( $cfg['ty_i18n'][ $short ][ $key ] ) ) {
			$cand = trim( (string) $cfg['ty_i18n'][ $short ][ $key ] );
			if ( '' !== $cand && ( $is_rtl || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $cand ) ) ) {
				$raw = $cand;
			}
		}
		if ( '' === $raw && isset( $cfg[ $key ] ) ) {
			$flat = trim( (string) $cfg[ $key ] );
			if ( '' !== $flat && ( $is_rtl || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $flat ) ) ) {
				$site_def = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
				if ( $short === $site_def ) {
					$raw = $flat;
				}
			}
		}
		if ( '' === $raw ) {
			$raw = $dict[ $key ] ?? ( $en_d[ $key ] ?? '' );
		}

		if ( ! empty( $vars ) && '' !== $raw ) {
			$raw = strtr( $raw, $vars );
		}
		return $raw;
	}

	/**
	 * Localize standard WooCommerce payment gateway titles (e.g. prevent French "Paiement à la livraison" on /de/kasse/).
	 *
	 * @param string $title      Original DB gateway title.
	 * @param string $gateway_id Gateway slug.
	 */
	public static function localize_gateway_title( string $title, string $gateway_id ): string {
		return self::resolve_gateway_localized_value( $title, $gateway_id, 'title' );
	}

	/**
	 * Localize standard WooCommerce payment gateway descriptions for the active storefront language.
	 *
	 * @param string $desc       Original DB gateway description.
	 * @param string $gateway_id Gateway slug.
	 */
	public static function localize_gateway_description( string $desc, string $gateway_id ): string {
		return self::resolve_gateway_localized_value( $desc, $gateway_id, 'description' );
	}

	/**
	 * Localize payment method title displayed on an order (Thank-You page & My Account).
	 *
	 * @param string    $title Original stored order payment method title.
	 * @param \WC_Order $order Order instance.
	 */
	public static function localize_order_payment_method_title( string $title, $order ): string {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $title;
		}
		if ( ! ( $order instanceof \WC_Order ) ) {
			return $title;
		}
		$gw_id = (string) $order->get_payment_method();
		return '' !== $gw_id ? self::resolve_gateway_localized_value( $title, $gw_id, 'title' ) : $title;
	}

	/**
	 * Resolve a localized gateway title/description from Studio overrides, Polylang strings, or built-in gateway catalog.
	 *
	 * @param string $original   Saved gateway DB string.
	 * @param string $gateway_id Gateway ID.
	 * @param string $field      `title` or `description`.
	 */
	private static function resolve_gateway_localized_value( string $original, string $gateway_id, string $field ): string {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $original;
		}
		$cfg   = self::get_config();
		$gw_id = sanitize_key( $gateway_id );
		$lang  = self::current_lang();

		// 1. Explicit per-language override saved in Checkout Studio.
		if ( ! empty( $cfg['gateways_i18n'][ $lang ][ $gw_id ][ $field ] ) ) {
			return (string) $cfg['gateways_i18n'][ $lang ][ $gw_id ][ $field ];
		}

		// 2. Polylang / WPML explicit string translation if merchant translated it.
		if ( '' !== trim( $original ) ) {
			if ( function_exists( 'pll__' ) ) {
				$tr = pll__( $original );
				if ( is_string( $tr ) && '' !== trim( $tr ) && $tr !== $original ) {
					return $tr;
				}
			}
			if ( has_filter( 'wpml_translate_single_string' ) ) {
				$tr_w = apply_filters( 'wpml_translate_single_string', $original, 'WooCommerce', $gw_id . '_gateway_' . $field );
				if ( is_string( $tr_w ) && '' !== trim( $tr_w ) && $tr_w !== $original ) {
					return $tr_w;
				}
			}
		}

		if ( 'yes' !== ( $cfg['auto_localize_gateways'] ?? 'yes' ) ) {
			return $original;
		}

		$cat = self::get_gateway_localized_catalog();
		if ( ! isset( $cat[ $lang ][ $gw_id ][ $field ] ) ) {
			return $original;
		}

		$plain = mb_strtolower( trim( wp_strip_all_tags( html_entity_decode( $original, ENT_QUOTES, 'UTF-8' ) ) ), 'UTF-8' );
		if ( '' === $plain ) {
			return $cat[ $lang ][ $gw_id ][ $field ];
		}

		// Detect when the DB gateway string belongs to a DIFFERENT language's default WooCommerce string (e.g. French on German checkout).
		foreach ( $cat as $other_lang => $gws ) {
			if ( $other_lang === $lang || ! isset( $gws[ $gw_id ][ $field ] ) ) {
				continue;
			}
			$other_plain = mb_strtolower( trim( wp_strip_all_tags( $gws[ $gw_id ][ $field ] ) ), 'UTF-8' );
			if ( $plain === $other_plain || ( '' !== $other_plain && 0 === mb_strpos( $plain, rtrim( $other_plain, '.' ) ) ) ) {
				return $cat[ $lang ][ $gw_id ][ $field ];
			}
		}

		// Also catch Persian/Arabic gateway strings leaking onto non-RTL storefronts.
		if ( ! in_array( $lang, array( 'fa', 'ar', 'he' ), true ) && preg_match( '/[\x{0600}-\x{06FF}]/u', $plain ) ) {
			return $cat[ $lang ][ $gw_id ][ $field ];
		}

		return $original;
	}

	/**
	 * Resolve active frontend language (2-letter slug) safely via Polylang_Compat.
	 */
	public static function current_lang(): string {
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			return Polylang_Compat::clamp_customer_lang( Polylang_Compat::current_lang() );
		}
		return strtolower( substr( get_locale(), 0, 2 ) ) ?: 'en';
	}

	/**
	 * Native localized dictionary for Checkout UI defaults (prevents admin-locale / Persian leakage).
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, string>
	 */
	public static function get_localized_ui_defaults( string $lang = 'en' ): array {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$dicts = array(
			'en' => array(
				'cart_crumb'         => 'Cart',
				'step_1_title'       => 'Customer & Shipping',
				'step_2_delivery'    => 'Delivery & Notes',
				'step_2_payment'     => 'Payment & Complete',
				'step_3_payment'     => 'Payment',
				'order_summary'      => 'Order Summary',
				'show_summary'       => 'Show order summary',
				'hide_summary'       => 'Hide order summary',
				'coupon_placeholder' => 'Discount code or gift card',
				'apply_coupon'       => 'Apply',
				'delivering_to'      => 'Delivering to',
				'details_entered'    => 'Customer details entered',
				'step_next_label'    => 'Continue to Payment',
				'step_back_label'    => 'Change',
				'trust_1'            => '256-Bit SSL Encrypted',
				'trust_2'            => 'Fast Insured Dispatch',
				'trust_3'            => 'Easy Returns Guarantee',
				'bump_badge'         => 'LIMITED CHECKOUT OFFER',
				'bump_title'         => 'Add this recommended essential to your order',
				'bump_desc'          => 'Save {discount}% today when added right here before completing checkout.',
				'bump_item_label'    => 'Checkout Offer',
				'bump_addon'         => 'Special Add-on',
				'qty_dec'            => 'Decrease quantity',
				'qty_inc'            => 'Increase quantity',
				'remove_item'        => 'Remove',
				'select_option'      => 'Select an option...',
				'yes_label'          => 'Yes',
				'required_err'         => '%s is a required field.',
				'coupon_prompt'        => 'Have a coupon? Click to enter your code',
				'items_singular'       => '1 item',
				'items_plural'         => '%d items',
				'edit_cart_link'       => 'Edit cart',
				'privacy_policy_title' => 'Privacy Policy',
				'terms_title'          => 'Terms & Conditions',
				'privacy_notice_tpl'   => 'Your personal data will be used to process your order, support your experience throughout this website, and for other purposes described in our %s.',
				'privacy_checkbox_tpl' => 'I have read and accept the %s.',
				'privacy_required_err' => 'Please read and accept the privacy policy to complete your order.',
			),
			'de' => array(
				'cart_crumb'         => 'Warenkorb',
				'step_1_title'       => 'Kunde & Versand',
				'step_2_delivery'    => 'Lieferung & Hinweise',
				'step_2_payment'     => 'Zahlung & Abschluss',
				'step_3_payment'     => 'Zahlung',
				'order_summary'      => 'Bestellübersicht',
				'show_summary'       => 'Bestellübersicht anzeigen',
				'hide_summary'       => 'Bestellübersicht ausblenden',
				'coupon_placeholder' => 'Gutscheincode eingeben',
				'apply_coupon'       => 'Anwenden',
				'delivering_to'      => 'Lieferung an',
				'details_entered'    => 'Kundendaten eingegeben',
				'step_next_label'    => 'Weiter zur Zahlung',
				'step_back_label'    => 'Ändern',
				'trust_1'            => '256-Bit SSL-verschlüsselt',
				'trust_2'            => 'Schneller versicherter Versand',
				'trust_3'            => 'Einfache Rückgabegarantie',
				'bump_badge'         => 'EXKLUSIVES KASSEN-ANGEBOT',
				'bump_title'         => 'Dieses empfohlene Extra jetzt hinzufügen',
				'bump_desc'          => 'Sparen Sie heute {discount}% direkt vor Abschluss Ihrer Bestellung.',
				'bump_item_label'    => 'Kassen-Angebot',
				'bump_addon'         => 'Sonder-Extra',
				'qty_dec'            => 'Menge verringern',
				'qty_inc'            => 'Menge erhöhen',
				'remove_item'        => 'Entfernen',
				'select_option'      => 'Option auswählen...',
				'yes_label'          => 'Ja',
				'required_err'         => '%s ist ein Pflichtfeld.',
				'coupon_prompt'        => 'Haben Sie einen Gutschein? Code hier eingeben',
				'items_singular'       => '1 Artikel',
				'items_plural'         => '%d Artikel',
				'edit_cart_link'       => 'Ändern',
				'privacy_policy_title' => 'Datenschutzerklärung',
				'terms_title'          => 'Allgemeinen Geschäftsbedingungen',
				'privacy_notice_tpl'   => 'Ihre personenbezogenen Daten werden verwendet, um Ihre Bestellung zu bearbeiten und für weitere in unserer %s beschriebene Zwecke.',
				'privacy_checkbox_tpl' => 'Ich habe die %s gelesen und stimme ihr zu.',
				'privacy_required_err' => 'Bitte akzeptieren Sie die Datenschutzerklärung, um Ihre Bestellung abzuschließen.',
			),
			'fr' => array(
				'cart_crumb'         => 'Panier',
				'step_1_title'       => 'Client & Livraison',
				'step_2_delivery'    => 'Livraison & Notes',
				'step_2_payment'     => 'Paiement & Finalisation',
				'step_3_payment'     => 'Paiement',
				'order_summary'      => 'Récapitulatif de commande',
				'show_summary'       => 'Afficher le récapitulatif',
				'hide_summary'       => 'Masquer le récapitulatif',
				'coupon_placeholder' => 'Code promo',
				'apply_coupon'       => 'Appliquer',
				'delivering_to'      => 'Livraison à',
				'details_entered'    => 'Coordonnées saisies',
				'step_next_label'    => 'Continuer vers le paiement',
				'step_back_label'    => 'Modifier',
				'trust_1'            => 'Paiement crypté SSL 256 bits',
				'trust_2'            => 'Expédition rapide assurée',
				'trust_3'            => 'Retours faciles garantis',
				'bump_badge'         => 'OFFRE SPÉCIALE COMMANDE',
				'bump_title'         => 'Ajoutez cet essentiel recommandé à votre commande',
				'bump_desc'          => 'Économisez {discount}% aujourd’hui en l’ajoutant avant de finaliser.',
				'bump_item_label'    => 'Offre caisse',
				'bump_addon'         => 'Complément spécial',
				'qty_dec'            => 'Diminuer la quantité',
				'qty_inc'            => 'Augmenter la quantité',
				'remove_item'        => 'Supprimer',
				'select_option'      => 'Choisir une option...',
				'yes_label'          => 'Oui',
				'required_err'         => '%s est un champ obligatoire.',
				'coupon_prompt'        => 'Vous avez un code promo ? Cliquez ici',
				'items_singular'       => '1 article',
				'items_plural'         => '%d articles',
				'edit_cart_link'       => 'Modifier',
				'privacy_policy_title' => 'Politique de confidentialité',
				'terms_title'          => 'Conditions générales',
				'privacy_notice_tpl'   => 'Vos données personnelles seront utilisées pour traiter votre commande et aux autres fins décrites dans notre %s.',
				'privacy_checkbox_tpl' => 'J’ai lu et j’accepte la %s.',
				'privacy_required_err' => 'Veuillez lire et accepter la politique de confidentialité pour finaliser votre commande.',
			),
			'fa' => array(
				'cart_crumb'         => 'سبد خرید',
				'step_1_title'       => 'مشخصات و ارسال',
				'step_2_delivery'    => 'زمان ارسال و توضیحات',
				'step_2_payment'     => 'پرداخت و ثبت نهایی',
				'step_3_payment'     => 'پرداخت',
				'order_summary'      => 'خلاصه سفارش',
				'show_summary'       => 'نمایش خلاصه سفارش',
				'hide_summary'       => 'بستن خلاصه سفارش',
				'coupon_placeholder' => 'کد تخفیف یا کارت هدیه',
				'apply_coupon'       => 'اعمال',
				'delivering_to'      => 'ارسال به',
				'details_entered'    => 'اطلاعات مشتری ثبت شد',
				'step_next_label'    => 'ادامه به پرداخت',
				'step_back_label'    => 'ویرایش',
				'trust_1'            => 'رمزنگاری امنیتی ۲۵۶ بیتی SSL',
				'trust_2'            => 'ارسال سریع و بیمه‌شده',
				'trust_3'            => 'ضمانت بازگشت و تعویض آسان',
				'bump_badge'         => 'پیشنهاد ویژه لحظه پرداخت',
				'bump_title'         => 'این محصول مکمل پیشنهادی را به سفارش اضافه کنید',
				'bump_desc'          => 'همین حالا پیش از تکمیل خرید با {discount}٪ تخفیف ویژه اضافه کنید.',
				'bump_item_label'    => 'پیشنهاد ویژه پرداخت',
				'bump_addon'         => 'افزودنی ویژه',
				'qty_dec'            => 'کاهش تعداد',
				'qty_inc'            => 'افزایش تعداد',
				'remove_item'        => 'حذف',
				'select_option'      => 'انتخاب کنید...',
				'yes_label'          => 'بله',
				'required_err'         => 'تکمیل فیلد %s الزامی است.',
				'coupon_prompt'        => 'کد تخفیف دارید؟ برای ثبت کلیک کنید',
				'items_singular'       => '۱ کالا',
				'items_plural'         => '%d کالا',
				'edit_cart_link'       => 'ویرایش سبد',
				'privacy_policy_title' => 'سیاست حفظ حریم خصوصی',
				'terms_title'          => 'قوانین و مقررات',
				'privacy_notice_tpl'   => 'اطلاعات شخصی شما تنها برای پردازش سفارش و اهداف مندرج در %s استفاده می‌شود.',
				'privacy_checkbox_tpl' => '%s را مطالعه کرده و می‌پذیرم.',
				'privacy_required_err' => 'لطفاً برای تکمیل سفارش، سیاست حفظ حریم خصوصی را مطالعه و تایید کنید.',
			),
			'ar' => array(
				'cart_crumb'         => 'السلة',
				'step_1_title'       => 'بيانات العميل والشحن',
				'step_2_delivery'    => 'التوصيل والملاحظات',
				'step_2_payment'     => 'الدفع وإتمام الطلب',
				'step_3_payment'     => 'الدفع',
				'order_summary'      => 'ملخص الطلب',
				'show_summary'       => 'عرض ملخص الطلب',
				'hide_summary'       => 'إخفاء ملخص الطلب',
				'coupon_placeholder' => 'رمز الخصم',
				'apply_coupon'       => 'تطبيق',
				'delivering_to'      => 'التوصيل إلى',
				'details_entered'    => 'تم إدخال بيانات العميل',
				'step_next_label'    => 'المتابعة إلى الدفع',
				'step_back_label'    => 'تعديل',
				'trust_1'            => 'تشفير أمان SSL 256-bit',
				'trust_2'            => 'شحن سريع ومؤمّن',
				'trust_3'            => 'ضمان استرجاع سهل',
				'bump_badge'         => 'عرض حصري عند الدفع',
				'bump_title'         => 'أضف هذا المنتج الموصى به إلى طلبك',
				'bump_desc'          => 'وفّر {discount}% اليوم عند إضافته قبل إتمام الطلب.',
				'bump_item_label'    => 'عرض الدفع',
				'bump_addon'         => 'إضافة خاصة',
				'qty_dec'            => 'تقليل الكمية',
				'qty_inc'            => 'زيادة الكمية',
				'remove_item'        => 'إزالة',
				'select_option'      => 'اختر خياراً...',
				'yes_label'          => 'نعم',
				'required_err'         => 'الحقل %s مطلوب.',
				'coupon_prompt'        => 'هل لديك رمز خصم؟ انقر هنا',
				'items_singular'       => 'منتج واحد',
				'items_plural'         => '%d منتجات',
				'edit_cart_link'       => 'تعديل السلة',
				'privacy_policy_title' => 'سياسة الخصوصية',
				'terms_title'          => 'الشروط والأحكام',
				'privacy_notice_tpl'   => 'تُستخدم بياناتك الشخصية لمعالجة طلبك وللأغراض الموضحة في %s.',
				'privacy_checkbox_tpl' => 'لقد قرأت وأوافق على %s.',
				'privacy_required_err' => 'يرجى قبول سياسة الخصوصية لإتمام طلبك.',
			),
			'es' => array(
				'cart_crumb'         => 'Carrito',
				'step_1_title'       => 'Cliente y Envío',
				'step_2_delivery'    => 'Entrega y Notas',
				'step_2_payment'     => 'Pago y Finalización',
				'step_3_payment'     => 'Pago',
				'order_summary'      => 'Resumen del pedido',
				'show_summary'       => 'Mostrar resumen',
				'hide_summary'       => 'Ocultar resumen',
				'coupon_placeholder' => 'Código de descuento',
				'apply_coupon'       => 'Aplicar',
				'delivering_to'      => 'Enviar a',
				'details_entered'    => 'Datos introducidos',
				'step_next_label'    => 'Continuar al pago',
				'step_back_label'    => 'Cambiar',
				'trust_1'            => 'Cifrado SSL de 256 bits',
				'trust_2'            => 'Envío rápido asegurado',
				'trust_3'            => 'Garantía de devolución',
				'bump_badge'         => 'OFERTA EXCLUSIVA DE COMPRA',
				'bump_title'         => 'Añade este complemento recomendado a tu pedido',
				'bump_desc'          => 'Ahorra un {discount}% hoy añadiéndolo antes de finalizar.',
				'bump_item_label'    => 'Oferta en caja',
				'bump_addon'         => 'Extra especial',
				'qty_dec'            => 'Disminuir cantidad',
				'qty_inc'            => 'Aumentar cantidad',
				'remove_item'        => 'Eliminar',
				'select_option'      => 'Selecciona una opción...',
				'yes_label'          => 'Sí',
				'required_err'         => '%s es un campo obligatorio.',
				'coupon_prompt'        => '¿Tienes un cupón? Haz clic aquí',
				'items_singular'       => '1 artículo',
				'items_plural'         => '%d artículos',
				'edit_cart_link'       => 'Editar',
				'privacy_policy_title' => 'Política de privacidad',
				'terms_title'          => 'Términos y condiciones',
				'privacy_notice_tpl'   => 'Tus datos personales se utilizarán para procesar tu pedido y para los fines descritos en nuestra %s.',
				'privacy_checkbox_tpl' => 'He leído y acepto la %s.',
				'privacy_required_err' => 'Por favor, acepta la política de privacidad para completar tu pedido.',
			),
			'it' => array(
				'cart_crumb'         => 'Carrello',
				'step_1_title'       => 'Cliente e Spedizione',
				'step_2_delivery'    => 'Consegna e Note',
				'step_2_payment'     => 'Pagamento e Conferma',
				'step_3_payment'     => 'Pagamento',
				'order_summary'      => 'Riepilogo ordine',
				'show_summary'       => 'Mostra riepilogo',
				'hide_summary'       => 'Nascondi riepilogo',
				'coupon_placeholder' => 'Codice sconto',
				'apply_coupon'       => 'Applica',
				'delivering_to'      => 'Spedizione a',
				'details_entered'    => 'Dati inseriti',
				'step_next_label'    => 'Continua al pagamento',
				'step_back_label'    => 'Modifica',
				'trust_1'            => 'Crittografia SSL 256-Bit',
				'trust_2'            => 'Spedizione rapida assicurata',
				'trust_3'            => 'Reso facile garantito',
				'bump_badge'         => 'OFFERTA ESCLUSIVA CASSA',
				'bump_title'         => 'Aggiungi questo articolo consigliato al tuo ordine',
				'bump_desc'          => 'Risparmia il {discount}% aggiungendolo ora prima del pagamento.',
				'bump_item_label'    => 'Offerta cassa',
				'bump_addon'         => 'Extra speciale',
				'qty_dec'            => 'Riduci quantità',
				'qty_inc'            => 'Aumenta quantità',
				'remove_item'        => 'Rimuovi',
				'select_option'      => 'Seleziona un’opzione...',
				'yes_label'          => 'Sì',
				'required_err'         => '%s è un campo obbligatorio.',
				'coupon_prompt'        => 'Hai un codice sconto? Clicca qui',
				'items_singular'       => '1 articolo',
				'items_plural'         => '%d articoli',
				'edit_cart_link'       => 'Modifica',
				'privacy_policy_title' => 'Informativa sulla privacy',
				'terms_title'          => 'Termini e condizioni',
				'privacy_notice_tpl'   => 'I tuoi dati personali verranno utilizzati per elaborare il tuo ordine e per gli scopi descritti nella nostra %s.',
				'privacy_checkbox_tpl' => 'Ho letto e accetto la %s.',
				'privacy_required_err' => 'Accetta l’informativa sulla privacy per completare l’ordine.',
			),
			'nl' => array(
				'cart_crumb'         => 'Winkelwagen',
				'step_1_title'       => 'Klant & Verzending',
				'step_2_delivery'    => 'Bezorging & Notities',
				'step_2_payment'     => 'Betaling & Afronden',
				'step_3_payment'     => 'Betaling',
				'order_summary'      => 'Besteloverzicht',
				'show_summary'       => 'Toon besteloverzicht',
				'hide_summary'       => 'Verberg besteloverzicht',
				'coupon_placeholder' => 'Kortingscode',
				'apply_coupon'       => 'Toepassen',
				'delivering_to'      => 'Bezorgen aan',
				'details_entered'    => 'Klantgegevens ingevuld',
				'step_next_label'    => 'Ga verder naar betaling',
				'step_back_label'    => 'Wijzigen',
				'trust_1'            => '256-Bit SSL-versleuteld',
				'trust_2'            => 'Snelle verzekerde verzending',
				'trust_3'            => 'Eenvoudig retourneren',
				'bump_badge'         => 'EXCLUSIEF KASSA-AANBOD',
				'bump_title'         => 'Voeg dit aanbevolen extra toe aan je bestelling',
				'bump_desc'          => 'Bespaar vandaag {discount}% door het hier direct toe te voegen.',
				'bump_item_label'    => 'Kassa-aanbod',
				'bump_addon'         => 'Speciale extra',
				'qty_dec'            => 'Aantal verlagen',
				'qty_inc'            => 'Aantal verhogen',
				'remove_item'        => 'Verwijderen',
				'select_option'      => 'Selecteer een optie...',
				'yes_label'          => 'Ja',
				'required_err'         => '%s is een verplicht veld.',
				'coupon_prompt'        => 'Heb je een kortingscode? Klik hier',
				'items_singular'       => '1 artikel',
				'items_plural'         => '%d artikelen',
				'edit_cart_link'       => 'Wijzigen',
				'privacy_policy_title' => 'Privacybeleid',
				'terms_title'          => 'Algemene voorwaarden',
				'privacy_notice_tpl'   => 'Je persoonsgegevens worden gebruikt om je bestelling te verwerken en voor de doeleinden beschreven in ons %s.',
				'privacy_checkbox_tpl' => 'Ik heb het %s gelezen en ga hiermee akkoord.',
				'privacy_required_err' => 'Accepteer het privacybeleid om je bestelling te voltooien.',
			),
		);
		return $dicts[ $short ] ?? $dicts['en'];
	}

	/**
	 * Localized strings for the redesigned Order-Pay view, Smart Payment Return recovery banner, and Checkout VAT transparency.
	 *
	 * @return array<string, string>
	 */
	public static function get_pay_ui_strings( string $lang = 'en' ): array {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$map   = array(
			'de' => array(
				'pay_title'             => 'Zahlung abschließen',
				'pay_subtitle'          => 'Schließen Sie Ihre Bestellung sicher mit einer Zahlungsart Ihrer Wahl ab.',
				'pay_order_badge'       => 'Bestellung #%s',
				'pay_retry_title'       => 'Ihre Bestellung wartet noch auf Zahlung',
				'pay_retry_desc'        => 'Die vorherige Zahlung wurde abgebrochen — es wurde nichts belastet. Wählen Sie unten eine Zahlungsart, um fortzufahren.',
				'pay_pending_title'     => 'Bereit zur sicheren Bezahlung',
				'pay_pending_desc'      => 'Prüfen Sie Ihre Übersicht rechts und wählen Sie anschließend Ihre bevorzugte Zahlungsmethode.',
				'pay_edit_btn'          => 'Daten oder Warenkorb ändern',
				'pay_billing_heading'   => 'Rechnungs- & Lieferadresse',
				'pay_subtotal'          => 'Zwischensumme',
				'pay_discount'          => 'Rabatt',
				'pay_shipping'          => 'Versand',
				'pay_vat_included'      => 'Darin enthaltene MwSt.',
				'pay_vat_label'         => 'MwSt. / Steuern',
				'pay_total'             => 'Gesamtsumme',
				'pay_empty_gateways'    => 'Derzeit ist keine Zahlungsmethode für diese Bestellung verfügbar. Bitte kontaktieren Sie uns.',
				'pay_now_btn'           => 'Jetzt sicher bezahlen',
				'recovered_notice'      => 'Ihre vorherige Zahlung wurde nicht abgeschlossen und es wurde nichts berechnet. Ihre Artikel und Daten wurden sicher wiederhergestellt.',
			),
			'fr' => array(
				'pay_title'             => 'Finaliser le paiement',
				'pay_subtitle'          => 'Finalisez votre commande en toute sécurité avec le mode de paiement de votre choix.',
				'pay_order_badge'       => 'Commande #%s',
				'pay_retry_title'       => 'Votre commande est en attente de paiement',
				'pay_retry_desc'        => 'Le paiement précédent n’a pas abouti et aucun montant n’a été débité. Choisissez un moyen de paiement ci-dessous.',
				'pay_pending_title'     => 'Prêt pour le paiement sécurisé',
				'pay_pending_desc'      => 'Vérifiez le récapitulatif ci-contre puis sélectionnez votre mode de paiement.',
				'pay_edit_btn'          => 'Modifier mes coordonnées ou le panier',
				'pay_billing_heading'   => 'Facturation & Livraison',
				'pay_subtotal'          => 'Sous-total',
				'pay_discount'          => 'Remise',
				'pay_shipping'          => 'Livraison',
				'pay_vat_included'      => 'Dont TVA incluse',
				'pay_vat_label'         => 'TVA / Taxes',
				'pay_total'             => 'Total à payer',
				'pay_empty_gateways'    => 'Aucun moyen de paiement disponible pour cette commande. Veuillez nous contacter.',
				'pay_now_btn'           => 'Payer en toute sécurité',
				'recovered_notice'      => 'Votre paiement précédent n’a pas été finalisé et aucun montant n’a été prélevé. Votre panier et vos coordonnées ont été restaurés.',
			),
			'fa' => array(
				'pay_title'             => 'تکمیل پرداخت سفارش',
				'pay_subtitle'          => 'سفارش شما ثبت موقت شده است؛ روش پرداخت دلخواه را انتخاب و خرید را نهایی کنید.',
				'pay_order_badge'       => 'سفارش #%s',
				'pay_retry_title'       => 'سفارش شما منتظر تکمیل پرداخت است',
				'pay_retry_desc'        => 'پرداخت قبلی تکمیل نشد و هیچ مبلغی کسر نشده است. می‌توانید همین‌جا روش پرداخت را انتخاب و دوباره امتحان کنید.',
				'pay_pending_title'     => 'آماده پرداخت امن',
				'pay_pending_desc'      => 'جزئیات شفاف صورتحساب و امتیاز وفاداری را بررسی کرده و درگاه پرداخت خود را انتخاب کنید.',
				'pay_edit_btn'          => 'بازگشت و ویرایش اطلاعات یا سبد',
				'pay_billing_heading'   => 'اطلاعات صورتحساب و ارسال',
				'pay_subtotal'          => 'جمع اقلام',
				'pay_discount'          => 'تخفیف اعمال‌شده',
				'pay_shipping'          => 'هزینه ارسال',
				'pay_vat_included'      => 'مالیات بر ارزش افزوده (لحاظ‌شده)',
				'pay_vat_label'         => 'مالیات / عوارض',
				'pay_total'             => 'مبلغ نهایی قابل پرداخت',
				'pay_empty_gateways'    => 'در حال حاضر درگاه فعالی برای پرداخت این سفارش در دسترس نیست. لطفاً با پشتیبانی تماس بگیرید.',
				'pay_now_btn'           => 'پرداخت امن سفارش',
				'recovered_notice'      => 'پرداخت قبلی شما تکمیل نشد و مبلغی از حسابتان کسر نشده است. اقلام سبد و اطلاعات شما به‌طور خودکار بازیابی شدند.',
			),
			'ar' => array(
				'pay_title'             => 'إتمام الدفع',
				'pay_subtitle'          => 'اختر وسيلة الدفع المناسبة لإتمام طلبك بأمان.',
				'pay_order_badge'       => 'الطلب #%s',
				'pay_retry_title'       => 'طلبك بانتظار إتمام الدفع',
				'pay_retry_desc'        => 'لم تكتمل عملية الدفع السابقة ولم يتم خصم أي مبلغ. اختر طريقة الدفع أدناه لإعادة المحاولة.',
				'pay_pending_title'     => 'جاهز للدفع الآمن',
				'pay_pending_desc'      => 'راجع تفاصيل الفاتورة ونقاط الولاء ثم اختر طريقة الدفع المفضلة.',
				'pay_edit_btn'          => 'تعديل البيانات أو السلة',
				'pay_billing_heading'   => 'عنوان الفوترة والتوصيل',
				'pay_subtotal'          => 'المجموع الفرعي',
				'pay_discount'          => 'الخصم',
				'pay_shipping'          => 'الشحن',
				'pay_vat_included'      => 'يشمل ضريبة القيمة المضافة',
				'pay_vat_label'         => 'الضريبة',
				'pay_total'             => 'الإجمالي المطلوب',
				'pay_empty_gateways'    => 'لا تتوفر طرق دفع لهذا الطلب حالياً. يرجى التواصل معنا.',
				'pay_now_btn'           => 'ادفع الآن بأمان',
				'recovered_notice'      => 'لم تكتمل عملية الدفع السابقة ولم يتم سحب أي مبلغ. تمت استعادة منتجاتك وبياناتك تلقائياً.',
			),
			'es' => array(
				'pay_title'             => 'Completar el pago',
				'pay_subtitle'          => 'Finaliza tu pedido de forma segura con el método de pago que prefieras.',
				'pay_order_badge'       => 'Pedido #%s',
				'pay_retry_title'       => 'Tu pedido está pendiente de pago',
				'pay_retry_desc'        => 'El intento de pago anterior no se completó y no se realizó ningún cargo. Elige un método de pago abajo.',
				'pay_pending_title'     => 'Listo para el pago seguro',
				'pay_pending_desc'      => 'Revisa el desglose transparente del pedido y elige cómo deseas pagar.',
				'pay_edit_btn'          => 'Editar datos o carrito',
				'pay_billing_heading'   => 'Dirección de facturación y envío',
				'pay_subtotal'          => 'Subtotal',
				'pay_discount'          => 'Descuento',
				'pay_shipping'          => 'Envío',
				'pay_vat_included'      => 'IVA incluido',
				'pay_vat_label'         => 'Impuestos / IVA',
				'pay_total'             => 'Total a pagar',
				'pay_empty_gateways'    => 'No hay métodos de pago disponibles para este pedido. Contáctanos.',
				'pay_now_btn'           => 'Pagar ahora de forma segura',
				'recovered_notice'      => 'El pago anterior no se completó y no se efectuó ningún cargo. Hemos restaurado tus productos y datos automáticamente.',
			),
			'it' => array(
				'pay_title'             => 'Completa il pagamento',
				'pay_subtitle'          => 'Concludi il tuo ordine in sicurezza scegliendo il metodo di pagamento preferito.',
				'pay_order_badge'       => 'Ordine #%s',
				'pay_retry_title'       => 'Il tuo ordine è in attesa di pagamento',
				'pay_retry_desc'        => 'Il tentativo precedente non è andato a buon fine e nessun importo è stato addebitato. Scegli un metodo qui sotto.',
				'pay_pending_title'     => 'Pronto per il pagamento sicuro',
				'pay_pending_desc'      => 'Controlla il riepilogo trasparente dei costi e seleziona come pagare.',
				'pay_edit_btn'          => 'Modifica dati o carrello',
				'pay_billing_heading'   => 'Indirizzo di fatturazione e spedizione',
				'pay_subtotal'          => 'Subtotale',
				'pay_discount'          => 'Sconto',
				'pay_shipping'          => 'Spedizione',
				'pay_vat_included'      => 'IVA inclusa',
				'pay_vat_label'         => 'IVA / Imposte',
				'pay_total'             => 'Totale da pagare',
				'pay_empty_gateways'    => 'Nessun metodo di pagamento disponibile per questo ordine. Contattaci.',
				'pay_now_btn'           => 'Paga ora in sicurezza',
				'recovered_notice'      => 'Il pagamento precedente non è stato completato e non è stato effettuato alcun addebito. Il carrello e i tuoi dati sono stati ripristinati.',
			),
			'nl' => array(
				'pay_title'             => 'Betaling voltooien',
				'pay_subtitle'          => 'Rond je bestelling veilig af met een betaalmethode naar keuze.',
				'pay_order_badge'       => 'Bestelling #%s',
				'pay_retry_title'       => 'Je bestelling wacht op betaling',
				'pay_retry_desc'        => 'De vorige betaling is niet voltooid en er is niets afgeschreven. Kies hieronder een betaalmethode om af te ronden.',
				'pay_pending_title'     => 'Klaar om veilig te betalen',
				'pay_pending_desc'      => 'Controleer het kostenoverzicht en de loyaliteitspunten en selecteer je betaalmethode.',
				'pay_edit_btn'          => 'Gegevens of winkelwagen wijzigen',
				'pay_billing_heading'   => 'Factuur- & verzendadres',
				'pay_subtotal'          => 'Subtotaal',
				'pay_discount'          => 'Korting',
				'pay_shipping'          => 'Verzending',
				'pay_vat_included'      => 'Inclusief btw',
				'pay_vat_label'         => 'Btw / Belastingen',
				'pay_total'             => 'Totaal te betalen',
				'pay_empty_gateways'    => 'Er zijn momenteel geen betaalmethoden beschikbaar voor deze bestelling.',
				'pay_now_btn'           => 'Nu veilig betalen',
				'recovered_notice'      => 'De vorige betaling is niet voltooid en er is niets in rekening gebracht. Je artikelen en gegevens zijn automatisch hersteld.',
			),
			'en' => array(
				'pay_title'             => 'Complete Payment',
				'pay_subtitle'          => 'Complete your order securely using any payment method below.',
				'pay_order_badge'       => 'Order #%s',
				'pay_retry_title'       => 'Your order is awaiting payment',
				'pay_retry_desc'        => 'Your previous payment attempt did not complete and you have not been charged. Select any payment method below to finish.',
				'pay_pending_title'     => 'Ready for secure payment',
				'pay_pending_desc'      => 'Review the transparent cost breakdown and points summary, then choose your payment method.',
				'pay_edit_btn'          => 'Edit details or bag',
				'pay_billing_heading'   => 'Billing & Delivery Address',
				'pay_subtotal'          => 'Subtotal',
				'pay_discount'          => 'Discount',
				'pay_shipping'          => 'Shipping',
				'pay_vat_included'      => 'Includes VAT / Tax',
				'pay_vat_label'         => 'VAT / Tax',
				'pay_total'             => 'Total due',
				'pay_empty_gateways'    => 'No payment methods are currently available for this order. Please contact our support team.',
				'pay_now_btn'           => 'Pay securely now',
				'recovered_notice'      => 'Your previous payment was not completed and nothing was charged. Your items and checkout details have been restored.',
			),
		);
		return $map[ $short ] ?? $map['en'];
	}

	/**
	 * Resolve a Checkout UI string strictly matching the active frontend language (Polylang + i18n + anti-leakage).
	 *
	 * @param string               $key  Setting/dictionary key.
	 * @param array<string, mixed> $cfg  Saved checkout config.
	 * @param string               $lang Optional target language.
	 */
	public static function resolve_ui_text( string $key, array $cfg = array(), string $lang = '' ): string {
		if ( empty( $cfg ) ) {
			$cfg = self::get_config();
		}
		$short = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		$dict  = self::get_localized_ui_defaults( $short );
		$en_d  = self::get_localized_ui_defaults( 'en' );

		// 1. Explicit per-language override saved inside Studio Language Tabs (ignore legacy stale English 'Edit Details' copied across langs).
		$legacy_stale = array( 'edit details', 'continue to payment' );
		if ( isset( $cfg['i18n'][ $short ][ $key ] ) ) {
			$lang_val = trim( (string) $cfg['i18n'][ $short ][ $key ] );
			if ( '' !== $lang_val && ( 'en' === $short || ! in_array( strtolower( $lang_val ), $legacy_stale, true ) ) ) {
				return $lang_val;
			}
		}

		// 2. Polylang String Translations lookup against canonical English source or flat saved value.
		$flat_val = trim( (string) ( $cfg[ $key ] ?? '' ) );
		if ( 'en' !== $short && in_array( strtolower( $flat_val ), $legacy_stale, true ) ) {
			$flat_val = '';
		}
		if ( function_exists( 'pll__' ) ) {
			if ( isset( $en_d[ $key ] ) ) {
				$tr = pll__( $en_d[ $key ] );
				if ( is_string( $tr ) && '' !== $tr && $tr !== $en_d[ $key ] ) {
					return $tr;
				}
			}
			if ( '' !== $flat_val ) {
				$tr2 = pll__( $flat_val );
				if ( is_string( $tr2 ) && '' !== $tr2 && $tr2 !== $flat_val ) {
					return $tr2;
				}
			}
		}

		// 3. Guard against saved admin-locale Persian text or stale default leaking into another frontend language.
		$is_rtl_lang = in_array( $short, array( 'fa', 'ar', 'he' ), true );
		if ( '' !== $flat_val ) {
			$has_persian_chars = (bool) preg_match( '/[\x{0600}-\x{06FF}]/u', $flat_val );
			$matches_other_def = false;
			foreach ( array( 'en', 'de', 'fr', 'fa', 'ar', 'es', 'it', 'nl' ) as $other ) {
				if ( $other === $short ) {
					continue;
				}
				$od = self::get_localized_ui_defaults( $other );
				if ( isset( $od[ $key ] ) && $flat_val === $od[ $key ] ) {
					$matches_other_def = true;
					break;
				}
			}
			if ( ( ! $is_rtl_lang && $has_persian_chars ) || $matches_other_def ) {
				return $dict[ $key ] ?? ( $en_d[ $key ] ?? $flat_val );
			}
			// If flat value is custom text in non-Persian store, return it when target is default site language or no native dict.
			$site_def = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
			if ( $short === $site_def || 'en' === $short ) {
				return $flat_val;
			}
		}

		return $dict[ $key ] ?? ( $en_d[ $key ] ?? $flat_val );
	}

	/**
	 * Register Checkout custom labels with Polylang String Translations.
	 */
	public static function register_polylang_strings(): void {
		if ( self::$pll_registered || ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		self::$pll_registered = true;
		$cfg   = self::get_config();
		$group = 'Veltron Checkout';
		$en_d  = self::get_localized_ui_defaults( 'en' );

		foreach ( array( 'step_next_label', 'step_back_label', 'trust_1', 'trust_2', 'trust_3', 'bump_badge', 'bump_title', 'bump_desc' ) as $k ) {
			$val = trim( (string) ( $cfg[ $k ] ?? ( $en_d[ $k ] ?? '' ) ) );
			if ( '' !== $val ) {
				pll_register_string( 'wsp_co_' . $k, $val, $group );
			}
		}

		foreach ( (array) ( $cfg['fields'] ?? array() ) as $f ) {
			if ( ! is_array( $f ) || empty( $f['key'] ) ) {
				continue;
			}
			$fk = sanitize_key( (string) $f['key'] );
			if ( ! empty( $f['custom_lbl'] ) ) {
				pll_register_string( 'wsp_co_fld_lbl_' . $fk, (string) $f['custom_lbl'], $group );
			}
			if ( ! empty( $f['placeholder'] ) ) {
				pll_register_string( 'wsp_co_fld_ph_' . $fk, (string) $f['placeholder'], $group );
			}
			if ( ! empty( $f['options'] ) ) {
				pll_register_string( 'wsp_co_fld_opts_' . $fk, (string) $f['options'], $group );
			}
		}
	}

	/**
	 * Default checkout fields catalog (order matters; matches fastest logical conversion flow).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_fields(): array {
		return array(
			array(
				'key'         => 'billing_first_name',
				'label'       => __( 'First Name', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_last_name',
				'label'       => __( 'Last Name', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_email',
				'label'       => __( 'Email Address', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => 'name@example.com',
				'type'        => 'email',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_phone',
				'label'       => __( 'Phone Number', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'tel',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_address_1',
				'label'       => __( 'Street Address', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'full',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_postcode',
				'label'       => __( 'Postcode / ZIP', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_city',
				'label'       => __( 'City', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_country',
				'label'       => __( 'Country / Region', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'country',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'yes',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_state',
				'label'       => __( 'State / Province', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'state',
				'options'     => '',
				'width'       => 'half',
				'step'        => 1,
				'required'    => 'no',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_company',
				'label'       => __( 'Company Name (Optional)', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 2,
				'required'    => 'no',
				'enabled'     => 'no',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'billing_address_2',
				'label'       => __( 'Apartment, Suite, Unit', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'text',
				'options'     => '',
				'width'       => 'half',
				'step'        => 2,
				'required'    => 'no',
				'enabled'     => 'no',
				'builtin'     => 'yes',
			),
			array(
				'key'         => 'order_comments',
				'label'       => __( 'Order / Delivery Notes', 'wsp-elementor-product' ),
				'custom_lbl'  => '',
				'placeholder' => '',
				'type'        => 'textarea',
				'options'     => '',
				'width'       => 'full',
				'step'        => 2,
				'required'    => 'no',
				'enabled'     => 'yes',
				'builtin'     => 'yes',
			),
		);
	}

	/**
	 * Preset visual tokens shared between PHP frontend & JS live admin preview.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_presets(): array {
		return array(
			'likadeo_noir' => array(
				'label'   => __( 'Atelier Obsidian & Champagne Gold', 'wsp-elementor-product' ),
				'accent'  => '#1C1917',
				'gold'    => '#B8965A',
				'surface' => '#FAF8F4',
				'card'    => '#FFFFFF',
				'border'  => '#EAE2D3',
				'text'    => '#1C1917',
				'muted'   => '#6E6459',
				'btn_txt' => '#FFFFFF',
			),
			'atelier_gold' => array(
				'label'   => __( 'Champagne Gold & Ivory (Luxury)', 'wsp-elementor-product' ),
				'accent'  => '#B8965A',
				'gold'    => '#1C1917',
				'surface' => '#FAF8F4',
				'card'    => '#FFFFFF',
				'border'  => '#EAE2D3',
				'text'    => '#1C1917',
				'muted'   => '#6E6459',
				'btn_txt' => '#FFFFFF',
			),
			'minimal_pure' => array(
				'label'   => __( 'Minimal Pure White', 'wsp-elementor-product' ),
				'accent'  => '#111827',
				'gold'    => '#475569',
				'surface' => '#F8FAFC',
				'card'    => '#FFFFFF',
				'border'  => '#E2E8F0',
				'text'    => '#0F172A',
				'muted'   => '#64748B',
				'btn_txt' => '#FFFFFF',
			),
			'obsidian_vip' => array(
				'label'   => __( 'Obsidian Noir & Gold', 'wsp-elementor-product' ),
				'accent'  => '#E2B76B',
				'gold'    => '#E2B76B',
				'surface' => '#0B1120',
				'card'    => '#151E32',
				'border'  => '#29354D',
				'text'    => '#F8FAFC',
				'muted'   => '#94A3B8',
				'btn_txt' => '#0F172A',
			),
			'nordic_glass' => array(
				'label'   => __( 'Nordic Glass & Teal', 'wsp-elementor-product' ),
				'accent'  => '#0F766E',
				'gold'    => '#115E59',
				'surface' => '#F0F9F8',
				'card'    => '#FFFFFF',
				'border'  => '#CBE5E2',
				'text'    => '#0F172A',
				'muted'   => '#475569',
				'btn_txt' => '#FFFFFF',
			),
			'royal_emerald' => array(
				'label'   => __( 'Royal Emerald & Gold', 'wsp-elementor-product' ),
				'accent'  => '#047857',
				'gold'    => '#B8965A',
				'surface' => '#F3FAF6',
				'card'    => '#FFFFFF',
				'border'  => '#C6E7D7',
				'text'    => '#0F1F18',
				'muted'   => '#4B6358',
				'btn_txt' => '#FFFFFF',
			),
			'rose_champagne' => array(
				'label'   => __( 'Rose Champagne Boutique', 'wsp-elementor-product' ),
				'accent'  => '#B4536A',
				'gold'    => '#C59B5F',
				'surface' => '#FDF7F8',
				'card'    => '#FFFFFF',
				'border'  => '#F0D5DC',
				'text'    => '#27171B',
				'muted'   => '#735860',
				'btn_txt' => '#FFFFFF',
			),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'layout_mode'           => 'step_2_express', // step_2_express | step_3_luxury | modern_split | standard.
			'style_preset'          => 'likadeo_noir',
			'accent_color'          => '',
			'secondary_color'       => '',
			'surface_color'         => '',
			'card_bg_color'         => '',
			'border_color'          => '',
			'text_color'            => '',
			'muted_color'           => '',
			'btn_txt_color'         => '',
			'card_radius'           => 14,
			'btn_radius'            => 10,
			'show_stepper_numbers'  => 'yes',
			'show_summary_items'    => 'yes',
			'compact_summary'       => 'yes',
			'show_qty_in_checkout'  => 'yes',
			'show_coupon_toggle'    => 'yes',
			'enable_shipping_addr'  => 'no',
			'fix_broken_pay_imgs'   => 'yes',
			'auto_localize_gateways'=> 'yes',
			'show_trust_strip'      => 'yes',
			'trust_1'               => '256-Bit SSL Encrypted',
			'trust_2'               => 'Fast Insured Dispatch',
			'trust_3'               => 'Easy Returns Guarantee',
			'step_next_label'       => 'Continue to Payment',
			'step_back_label'       => 'Edit Details',
			'enable_order_bump'     => 'no',
			'bump_source'           => 'auto_smart',
			'bump_product_id'       => 0,
			'bump_discount_pct'     => 20,
			'bump_badge'            => 'LIMITED CHECKOUT OFFER',
			'bump_title'            => 'Add this recommended essential to your order',
			'bump_desc'             => 'Save {discount}% today when added right here before completing checkout.',
			'enable_thankyou'       => 'yes',
			'thankyou_show_ref'     => 'yes',
			'enable_thankyou_page'  => 'yes',
			'ty_layout'             => 'luxury_split', // luxury_split | centered_editorial | minimal_receipt.
			'ty_auto_copy'          => 'yes',
			'ty_show_timeline'      => 'yes',
			'ty_show_thumbs'        => 'yes',
			'ty_show_support'       => 'yes',
			'ty_show_print'         => 'yes',
			'ty_show_recs'          => 'yes',
			'ty_promo_coupon'       => '',
			'ty_support_url'        => '',
			'i18n'                  => array(),
			'ty_i18n'               => array(),
			'gateways_i18n'         => array(),
			'fields'                => self::get_default_fields(),
		);
	}

	/**
	 * Normalize legacy layout modes cleanly.
	 */
	public static function normalize_layout_mode( string $mode ): string {
		if ( 'multistep_checkout' === $mode ) {
			return 'step_2_express';
		}
		return in_array( $mode, array( 'step_2_express', 'step_3_luxury', 'modern_split', 'standard' ), true )
			? $mode
			: 'step_2_express';
	}

	/**
	 * Read merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$config_cache ) {
			return self::$config_cache;
		}
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$cfg                = wp_parse_args( $saved, self::get_defaults() );
		$cfg['layout_mode'] = self::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) );
		if ( empty( $cfg['fields'] ) || ! is_array( $cfg['fields'] ) ) {
			$cfg['fields'] = self::get_default_fields();
		}
		if ( ! isset( $cfg['i18n'] ) || ! is_array( $cfg['i18n'] ) ) {
			$cfg['i18n'] = array();
		}
		if ( ! isset( $cfg['ty_i18n'] ) || ! is_array( $cfg['ty_i18n'] ) ) {
			$cfg['ty_i18n'] = array();
		}
		if ( ! isset( $cfg['gateways_i18n'] ) || ! is_array( $cfg['gateways_i18n'] ) ) {
			$cfg['gateways_i18n'] = array();
		}
		self::$config_cache = $cfg;
		return self::$config_cache;
	}

	/**
	 * Persist config.
	 *
	 * @param array<string, mixed> $cfg Settings array.
	 */
	public static function save_config( array $cfg ): void {
		update_option( self::OPTION_KEY, $cfg, false );
		self::$config_cache = null;
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade_to_multistep_v73' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_polylang_strings' ), 25 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 27 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'render_custom_fields_admin_order' ), 20, 1 );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		add_filter( 'body_class', array( __CLASS__, 'add_checkout_body_classes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_smart_recover_failed_checkout' ), 5 );
		add_action( 'wp', array( __CLASS__, 'suppress_checkout_geo_notices' ), 20 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'render_recovered_checkout_notice' ), 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_checkout_assets' ), 25 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_competing_checkout_styles' ), 99999 );
		add_action( 'wp_print_styles', array( __CLASS__, 'dequeue_competing_checkout_styles' ), 99999 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'suppress_checkout_geo_notices' ), 1 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'suppress_checkout_geo_notices' ), 1 );
		add_filter( 'woocommerce_shipping_debug_mode', array( __CLASS__, 'maybe_disable_checkout_shipping_debug' ), 999 );
		add_filter( 'option_woocommerce_shipping_debug_mode', array( __CLASS__, 'maybe_disable_checkout_shipping_debug' ), 999 );
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'filter_default_address_fields' ), 999 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'filter_country_locale' ), 999 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'filter_checkout_fields' ), 999 );
		add_filter( 'woocommerce_enable_order_notes_field', array( __CLASS__, 'maybe_toggle_order_notes' ), 999 );
		add_filter( 'woocommerce_ship_to_different_address_checked', array( __CLASS__, 'maybe_default_ship_to_different' ), 99 );
		add_action( 'woocommerce_checkout_shipping', array( __CLASS__, 'render_step_next_button' ), 999 );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_step_next_button' ), 25 );
		add_action( 'woocommerce_checkout_before_order_review', array( __CLASS__, 'render_recap_bar' ), 5 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_custom_fields_on_checkout' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_custom_fields_to_order' ), 20, 2 );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'render_custom_fields_email' ), 20, 3 );

		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'enhance_checkout_summary_item_name' ), 999, 3 );
		add_filter( 'woocommerce_checkout_cart_item_quantity', array( __CLASS__, 'clean_checkout_cart_item_quantity' ), 999, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'clean_checkout_item_data' ), 999, 2 );
		add_filter( 'woocommerce_gateway_title', array( __CLASS__, 'localize_gateway_title' ), 99, 2 );
		add_filter( 'woocommerce_gateway_description', array( __CLASS__, 'localize_gateway_description' ), 99, 2 );
		add_filter( 'woocommerce_order_get_payment_method_title', array( __CLASS__, 'localize_order_payment_method_title' ), 99, 2 );
		add_filter( 'woocommerce_gateway_icon', array( __CLASS__, 'filter_gateway_icon_html' ), 999, 2 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'strip_competing_order_table_filters' ), 1 );
		add_action( 'woocommerce_review_order_before_cart_contents', array( __CLASS__, 'strip_competing_order_table_filters' ), 1 );
		add_action( 'woocommerce_checkout_before_order_review', array( __CLASS__, 'strip_competing_order_table_filters' ), 1 );
		add_filter( 'option_woocommerce_checkout_privacy_policy_text', array( __CLASS__, 'filter_privacy_policy_option_raw' ), 999 );
		add_filter( 'woocommerce_get_privacy_policy_text', array( __CLASS__, 'filter_checkout_privacy_policy_text' ), 999, 2 );
		add_filter( 'woocommerce_get_terms_and_conditions_checkbox_text', array( __CLASS__, 'filter_terms_checkbox_text' ), 999 );
		add_action( 'woocommerce_checkout_terms_and_conditions', array( __CLASS__, 'render_privacy_acceptance_checkbox' ), 35 );
		add_action( 'woocommerce_review_order_after_submit', array( __CLASS__, 'render_checkout_trust_strip' ), 15 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_order_bump_price' ), 19, 1 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_thankyou_conversion_card' ), 15, 1 );
		add_action( 'wp_footer', array( __CLASS__, 'render_checkout_runtime_enhancer' ), 45 );

		add_action( 'wp_ajax_' . self::AJAX_ORDER_BUMP, array( __CLASS__, 'ajax_toggle_order_bump' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ORDER_BUMP, array( __CLASS__, 'ajax_toggle_order_bump' ) );
		add_action( 'wp_ajax_' . self::AJAX_QTY_UPDATE, array( __CLASS__, 'ajax_update_checkout_item_qty' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_QTY_UPDATE, array( __CLASS__, 'ajax_update_checkout_item_qty' ) );

		add_shortcode( 'veltron_checkout', array( __CLASS__, 'shortcode_checkout' ) );
	}

	/**
	 * Register submenu under Veltron Commerce.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Checkout & Thank-You Builder', 'wsp-elementor-product' ),
			__( 'Checkout & Thank-You Builder', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Build inline CSS variables string from saved config & preset.
	 *
	 * @param array<string, mixed>|null $cfg Optional config.
	 */
	public static function get_css_vars_string( ?array $cfg = null ): string {
		$cfg     = $cfg ?? self::get_config();
		$presets = self::get_presets();
		$p_key   = (string) ( $cfg['style_preset'] ?? 'likadeo_noir' );
		$p       = $presets[ $p_key ] ?? $presets['likadeo_noir'];

		// When no explicit Checkout Studio color overrides were saved, seamlessly inherit Setup Wizard or active website theme palette.
		if (
			'likadeo_noir' === $p_key
			&& empty( $cfg['accent_color'] )
			&& class_exists( __NAMESPACE__ . '\\Industry_Presets' )
		) {
			$has_wizard_profile = ! empty( Industry_Presets::get_active_profile() );
			$has_site_palette   = ( 'off' !== get_option( 'wsp_auto_theme_palette', 'on' ) )
				&& class_exists( __NAMESPACE__ . '\\Environment_Detector' )
				&& ! empty( Environment_Detector::detect_site_theme_palette()['detected'] );
			if ( $has_wizard_profile || $has_site_palette ) {
				$t = Industry_Presets::get_active_derived_tokens();
				if ( ! empty( $t['accent'] ) ) {
					$p = array(
						'accent'  => $t['accent'],
						'gold'    => $t['secondary'] ?? $t['accent'],
						'surface' => $t['surface'] ?? $p['surface'],
						'card'    => $t['card_bg'] ?? $p['card'],
						'border'  => $t['border'] ?? $p['border'],
						'text'    => $t['text'] ?? $p['text'],
						'muted'   => $t['muted'] ?? $p['muted'],
						'btn_txt' => $t['btn_text'] ?? $p['btn_txt'],
					);
				}
			}
		}

		$accent  = sanitize_hex_color( (string) ( $cfg['accent_color'] ?? '' ) ) ?: $p['accent'];
		$gold    = sanitize_hex_color( (string) ( $cfg['secondary_color'] ?? '' ) ) ?: ( $p['gold'] ?? $accent );
		$surface = sanitize_hex_color( (string) ( $cfg['surface_color'] ?? '' ) ) ?: $p['surface'];
		$card    = sanitize_hex_color( (string) ( $cfg['card_bg_color'] ?? '' ) ) ?: $p['card'];
		$border  = sanitize_hex_color( (string) ( $cfg['border_color'] ?? '' ) ) ?: $p['border'];
		$text    = sanitize_hex_color( (string) ( $cfg['text_color'] ?? '' ) ) ?: $p['text'];
		$muted   = sanitize_hex_color( (string) ( $cfg['muted_color'] ?? '' ) ) ?: $p['muted'];
		$btn_txt = sanitize_hex_color( (string) ( $cfg['btn_txt_color'] ?? '' ) ) ?: $p['btn_txt'];
		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) && Industry_Presets::contrast_ratio( $accent, $btn_txt ) < 3.8 ) {
			$btn_txt = Industry_Presets::best_text_contrast( $accent );
		}
		$rad     = max( 0, min( 28, (int) ( $cfg['card_radius'] ?? 14 ) ) );
		$btn_rad = max( 0, min( 50, (int) ( $cfg['btn_radius'] ?? 10 ) ) );

		return sprintf(
			'--wsp-co-accent:%1$s;--wsp-co-gold:%2$s;--wsp-co-surface:%3$s;--wsp-co-card:%4$s;--wsp-co-border:%5$s;--wsp-co-text:%6$s;--wsp-co-muted:%7$s;--wsp-co-btn-txt:%8$s;--wsp-co-radius:%9$dpx;--wsp-co-btn-radius:%10$dpx;',
			esc_attr( $accent ),
			esc_attr( $gold ),
			esc_attr( $surface ),
			esc_attr( $card ),
			esc_attr( $border ),
			esc_attr( $text ),
			esc_attr( $muted ),
			esc_attr( $btn_txt ),
			$rad,
			$btn_rad
		);
	}

	/**
	 * Whether the `[veltron_checkout]` shell is actively rendering on the current request.
	 */
	public static function is_rendering_shell(): bool {
		return self::$shell_rendered;
	}

	/**
	 * Determine if current page is taken over by a user-built third-party Elementor template (without Veltron's Checkout Builder)
	 * OR an active WoodMart Checkout Layout while Veltron Checkout Takeover is turned OFF (prevents layout clash).
	 */
	public static function is_user_elementor_checkout(): bool {
		if ( self::$shell_rendered ) {
			return false;
		}
		if ( wp_doing_ajax() ) {
			$post_data = isset( $_POST['post_data'] ) ? (string) wp_unslash( $_POST['post_data'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( false !== strpos( $post_data, 'wsp_co_shell=1' ) ) {
				return false;
			}
		}
		if ( ! class_exists( __NAMESPACE__ . '\\Template_Manager' ) ) {
			return false;
		}
		if ( method_exists( Template_Manager::class, 'is_custom_elementor_surface' ) && Template_Manager::is_custom_elementor_surface( 'checkout' ) ) {
			$tid = Template_Manager::get_active_template_id();
			if ( $tid > 0 ) {
				$pc = (string) get_post_field( 'post_content', $tid );
				$ed = (string) get_post_meta( $tid, '_elementor_data', true );
				if ( false !== strpos( $pc, 'veltron_checkout' ) || false !== strpos( $ed, 'wsp_checkout_builder' ) || false !== strpos( $ed, 'veltron_checkout' ) ) {
					return false;
				}
			}
			return true;
		}
		if ( ! Template_Manager::is_active( 'checkout' ) && method_exists( Template_Manager::class, 'has_active_woodmart_layout' ) && Template_Manager::has_active_woodmart_layout( 'checkout' ) ) {
			$check_ids = array();
			$qid       = (int) get_queried_object_id();
			if ( $qid > 0 ) {
				$check_ids[] = $qid;
			}
			$ref = wp_get_referer();
			if ( is_string( $ref ) && '' !== $ref ) {
				$ref_id = (int) url_to_postid( $ref );
				if ( $ref_id > 0 ) {
					$check_ids[] = $ref_id;
				}
			}
			if ( function_exists( 'wc_get_page_id' ) ) {
				$co_pid = (int) wc_get_page_id( 'checkout' );
				if ( $co_pid > 0 ) {
					$check_ids[] = $co_pid;
					if ( function_exists( 'pll_get_post_translations' ) ) {
						$check_ids = array_merge( $check_ids, array_values( array_map( 'intval', (array) pll_get_post_translations( $co_pid ) ) ) );
					}
				}
			}
			foreach ( array_unique( array_filter( $check_ids ) ) as $cid ) {
				$pc = (string) get_post_field( 'post_content', $cid );
				$ed = (string) get_post_meta( $cid, '_elementor_data', true );
				if ( false !== strpos( $pc, 'veltron_checkout' ) || false !== strpos( $ed, 'wsp_checkout_builder' ) || false !== strpos( $ed, 'veltron_checkout' ) ) {
					return false;
				}
			}
			return true;
		}
		if ( ! Template_Manager::is_active( 'checkout' ) && function_exists( 'wc_get_page_id' ) && function_exists( 'has_block' ) ) {
			$co_pid = (int) wc_get_page_id( 'checkout' );
			$qid    = (int) get_queried_object_id();
			foreach ( array_unique( array_filter( array( $qid, $co_pid ) ) ) as $blk_id ) {
				$pc = (string) get_post_field( 'post_content', $blk_id );
				if ( '' !== $pc && has_block( 'woocommerce/checkout', $blk_id ) && false === strpos( $pc, '[woocommerce_checkout' ) && false === strpos( $pc, 'veltron_checkout' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Add clean layout body classes on WooCommerce Checkout pages (skipped if custom Elementor template manages layout).
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public static function add_checkout_body_classes( array $classes ): array {
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) {
			return $classes;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return $classes;
		}
		$is_endpoint       = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
		$is_order_received = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' );
		$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		if ( $is_endpoint && ! $is_order_received && ! $is_order_pay ) {
			return $classes;
		}
		if ( $is_order_pay ) {
			$cfg       = self::get_config();
			$preset    = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
			$classes[] = 'wsp-pay-enhanced';
			$classes[] = 'wsp-co-enhanced';
			$classes[] = 'wsp-co-preset-' . $preset;
			return $classes;
		}
		if ( $is_order_received ) {
			if ( self::is_thankyou_page_enabled() ) {
				$cfg       = self::get_config();
				$preset    = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
				$classes[] = 'wsp-ty-enhanced';
				$classes[] = 'wsp-co-preset-' . $preset;
			}
			return $classes;
		}
		if ( self::is_user_elementor_checkout() ) {
			return $classes;
		}
		$cfg    = self::get_config();
		$mode   = self::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) );
		$preset = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
		if ( 'standard' !== $mode ) {
			$classes[] = 'wsp-co-enhanced';
			$classes[] = 'wsp-co-mode-' . sanitize_html_class( $mode );
			$classes[] = 'wsp-co-preset-' . $preset;
		}
		if ( 'yes' !== ( $cfg['enable_shipping_addr'] ?? 'no' ) ) {
			$classes[] = 'wsp-co-hide-ship-diff';
		}
		return $classes;
	}

	/**
	 * Keep shipping address collapsed unless explicitly enabled.
	 */
	public static function maybe_default_ship_to_different( $checked ) {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_shipping_addr'] ?? 'no' ) ) {
			return false;
		}
		return $checked;
	}

	/**
	 * Enqueue frontend CSS/JS & print inline styles inside <head> (zero FOUC) on checkout & Thank-You pages.
	 */
	public static function enqueue_checkout_assets(): void {
		if ( is_admin() || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			return;
		}
		$is_endpoint       = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
		$is_order_received = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' );
		$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		$is_ty             = function_exists( 'is_checkout' ) && is_checkout() && $is_order_received && self::is_thankyou_page_enabled();
		$is_pay            = function_exists( 'is_checkout' ) && is_checkout() && $is_order_pay;
		$is_co             = function_exists( 'is_checkout' ) && is_checkout() && ! $is_endpoint;
		if ( ! $is_co && ! $is_ty && ! $is_pay ) {
			$qid = (int) get_queried_object_id();
			if ( $qid > 0 ) {
				$pc = (string) get_post_field( 'post_content', $qid );
				$ed = (string) get_post_meta( $qid, '_elementor_data', true );
				if ( false !== strpos( $pc, 'veltron_checkout' ) || false !== strpos( $ed, 'wsp_checkout_builder' ) || false !== strpos( $ed, 'veltron_checkout' ) ) {
					$is_co = true;
				}
			}
			if ( ! $is_co && class_exists( __NAMESPACE__ . '\\Template_Manager' ) && Template_Manager::is_active( 'checkout' ) ) {
				$is_co = true;
			}
		}
		if ( ! $is_co && ! $is_ty && ! $is_pay ) {
			return;
		}
		if ( ! $is_ty && ! $is_pay && self::is_user_elementor_checkout() ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! wp_style_is( 'wsp-frontend', 'enqueued' ) ) {
				wp_enqueue_style( 'wsp-frontend' );
			}
			add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
		}
		self::dequeue_competing_checkout_styles();
		self::suppress_checkout_geo_notices();
		add_action( 'wp_head', array( __CLASS__, 'print_dynamic_vars_once' ), 100 );
	}

	/**
	 * Dequeue theme checkout-specific stylesheets (e.g. WoodMart `woo-page-checkout`, `checkout-order-table`)
	 * while keeping global site header, footer, and typography styles completely intact.
	 */
	public static function dequeue_competing_checkout_styles(): void {
		if ( is_admin() || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			return;
		}
		$is_endpoint       = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
		$is_order_received = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' );
		$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		$is_ty             = function_exists( 'is_checkout' ) && is_checkout() && $is_order_received && self::is_thankyou_page_enabled();
		$is_pay            = function_exists( 'is_checkout' ) && is_checkout() && $is_order_pay;
		$is_co             = function_exists( 'is_checkout' ) && is_checkout() && ! $is_endpoint;
		if ( ! $is_co && ! $is_ty && ! $is_pay && ! self::$shell_rendered ) {
			return;
		}
		if ( ! $is_ty && ! $is_pay && self::is_user_elementor_checkout() ) {
			return;
		}
		global $wp_styles;
		if ( isset( $wp_styles ) && is_object( $wp_styles ) && ! empty( $wp_styles->queue ) ) {
			foreach ( (array) $wp_styles->queue as $handle ) {
				$h   = strtolower( (string) $handle );
				$src = strtolower( (string) ( $wp_styles->registered[ $handle ]->src ?? '' ) );
				$is_theme_co = ( 0 === strpos( $h, 'wd-' ) || false !== strpos( $h, 'woodmart' ) || false !== strpos( $h, 'xts-' ) || false !== strpos( $src, '/woodmart/' ) )
					&& (
						false !== strpos( $h, 'checkout' ) ||
						false !== strpos( $h, 'thank-you' ) ||
						false !== strpos( $h, 'thankyou' ) ||
						false !== strpos( $h, 'order-table' ) ||
						false !== strpos( $h, 'shop-table' ) ||
						false !== strpos( $src, 'woo-page-checkout' ) ||
						false !== strpos( $src, 'woo-page-thank-you' ) ||
						false !== strpos( $src, 'woo-mod-checkout' ) ||
						false !== strpos( $src, 'woo-mod-order-table' ) ||
						false !== strpos( $src, 'woo-mod-shop-table' ) ||
						false !== strpos( $src, 'checkout-order-table' ) ||
						false !== strpos( $src, 'checkout-fields' ) ||
						false !== strpos( $src, 'payment-methods' ) ||
						false !== strpos( $src, 'order-pay' )
					);
				if ( $is_theme_co ) {
					wp_dequeue_style( $handle );
				}
			}
		}
	}

	/**
	 * Inject crisp, European-standard color SVG payment badges when a gateway lacks an image icon.
	 */
	public static function filter_gateway_icon_html( string $icon_html, string $gateway_id ): string {
		if ( is_admin() || ( ! is_checkout() && ! wp_doing_ajax() ) ) {
			return $icon_html;
		}
		$is_order_pay = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		if ( ! $is_order_pay && self::is_user_elementor_checkout() ) {
			return $icon_html;
		}
		if ( '' !== trim( $icon_html ) && false !== stripos( $icon_html, '<img' ) ) {
			return $icon_html;
		}
		$gw_title = '';
		if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
			$gws = WC()->payment_gateways()->payment_gateways();
			if ( isset( $gws[ $gateway_id ] ) && method_exists( $gws[ $gateway_id ], 'get_title' ) ) {
				$gw_title = (string) $gws[ $gateway_id ]->get_title();
			}
		}
		$badges = self::get_payment_badge_svgs( $gateway_id, $gw_title );
		return '' !== $badges ? '<span class="wsp-co-pm-icons" data-wsp-pm="server">' . $badges . '</span>' : $icon_html;
	}

	/**
	 * Build crisp inline SVG payment logos for recognized European & international payment gateways.
	 */
	public static function get_payment_badge_svgs( string $gateway_id, string $gateway_title = '' ): string {
		$id   = strtolower( $gateway_id . ' ' . $gateway_title );
		$visa = '<span class="wsp-pm-pill wsp-pm-visa" title="VISA"><svg viewBox="0 0 42 26" width="38" height="24" aria-hidden="true"><rect width="42" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="21" y="17" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10.5" fill="#1A1F71" letter-spacing="0.5">VISA</text></svg></span>';
		$mc   = '<span class="wsp-pm-pill wsp-pm-mc" title="Mastercard"><svg viewBox="0 0 42 26" width="38" height="24" aria-hidden="true"><rect width="42" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><circle cx="16.5" cy="13" r="6.5" fill="#EB001B"/><circle cx="25.5" cy="13" r="6.5" fill="#F79E1B" fill-opacity="0.92"/></svg></span>';
		$pp   = '<span class="wsp-pm-pill wsp-pm-pp" title="PayPal"><svg viewBox="0 0 64 26" width="58" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10.5" fill="#003087">Pay<tspan fill="#0079C1">Pal</tspan></text></svg></span>';
		$klar = '<span class="wsp-pm-pill wsp-pm-klarna" title="Klarna"><svg viewBox="0 0 56 26" width="52" height="24" aria-hidden="true"><rect width="56" height="26" rx="4" fill="#FFB3C7"/><text x="28" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10.5" fill="#0A0B09">Klarna.</text></svg></span>';
		$apay = '<span class="wsp-pm-pill wsp-pm-apple" title="Apple Pay"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#111111"/><text x="27" y="16.5" text-anchor="middle" font-family="-apple-system,Arial,sans-serif" font-weight="700" font-size="10" fill="#ffffff">Pay</text></svg></span>';
		$gpay = '<span class="wsp-pm-pill wsp-pm-gpay" title="Google Pay"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="700" font-size="10" fill="#3C4043"><tspan fill="#4285F4">G</tspan> Pay</text></svg></span>';
		$sepa = '<span class="wsp-pm-pill wsp-pm-sepa" title="SEPA"><svg viewBox="0 0 48 26" width="44" height="24" aria-hidden="true"><rect width="48" height="26" rx="4" fill="#003399"/><text x="24" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#FFCC00" letter-spacing="0.5">SEPA</text></svg></span>';
		$idl  = '<span class="wsp-pm-pill wsp-pm-ideal" title="iDEAL"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#CC0066"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10" fill="#ffffff">iDEAL</text></svg></span>';
		$sat  = '<span class="wsp-pm-pill wsp-pm-satispay" title="Satispay"><svg viewBox="0 0 60 26" width="56" height="24" aria-hidden="true"><rect width="60" height="26" rx="4" fill="#FF3E41"/><text x="30" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">satispay</text></svg></span>';
		$sof  = '<span class="wsp-pm-pill wsp-pm-sofort" title="Sofort"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#EF6C00"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#ffffff">SOFORT</text></svg></span>';
		$giro = '<span class="wsp-pm-pill wsp-pm-giropay" title="giropay"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#003087"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#ffffff">giropay</text></svg></span>';
		$bcon = '<span class="wsp-pm-pill wsp-pm-bancontact" title="Bancontact"><svg viewBox="0 0 64 26" width="60" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#005498"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="8.5" fill="#FFD400">Bancontact</text></svg></span>';
		$eps  = '<span class="wsp-pm-pill wsp-pm-eps" title="EPS"><svg viewBox="0 0 46 26" width="42" height="24" aria-hidden="true"><rect width="46" height="26" rx="4" fill="#C8102E"/><text x="23" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10" fill="#ffffff">eps</text></svg></span>';
		$twi  = '<span class="wsp-pm-pill wsp-pm-twint" title="TWINT"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#111111"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">TWINT</text></svg></span>';
		$kbc  = '<span class="wsp-pm-pill wsp-pm-kbc" title="KBC / CBC"><svg viewBox="0 0 64 26" width="60" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#003366"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#00AEEF">KBC<tspan fill="#ffffff">/CBC</tspan></text></svg></span>';
		$belf = '<span class="wsp-pm-pill wsp-pm-belfius" title="Belfius"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#C4122F"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">Belfius</text></svg></span>';
		$p24  = '<span class="wsp-pm-pill wsp-pm-p24" title="Przelewy24"><svg viewBox="0 0 46 26" width="42" height="24" aria-hidden="true"><rect width="46" height="26" rx="4" fill="#D4213D"/><text x="23" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10" fill="#ffffff">P24</text></svg></span>';
		$blik = '<span class="wsp-pm-pill wsp-pm-blik" title="BLIK"><svg viewBox="0 0 48 26" width="44" height="24" aria-hidden="true"><rect width="48" height="26" rx="4" fill="#111111"/><text x="24" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10" fill="#ffffff">blik</text></svg></span>';
		$amzn = '<span class="wsp-pm-pill wsp-pm-amazon" title="Amazon Pay"><svg viewBox="0 0 68 26" width="62" height="24" aria-hidden="true"><rect width="68" height="26" rx="4" fill="#FF9900"/><text x="34" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#111111">amazon pay</text></svg></span>';
		$bank = '<span class="wsp-pm-pill wsp-pm-bank" title="Bank Transfer"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#FAF8F4" stroke="#DCD3C1"/><path d="M9 11l9-5 9 5H9zm2 2h3v6h-3v-6zm5.5 0h3v6h-3v-6zm5.5 0h3v6h-3v-6zM8 20h20v1.5H8V20z" fill="#8C6D3B"/></svg></span>';
		$cod  = '<span class="wsp-pm-pill wsp-pm-cod" title="Cash on Delivery"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#F0FDF4" stroke="#BBF7D0"/><rect x="8" y="8" width="20" height="10" rx="2" fill="none" stroke="#15803D" stroke-width="1.5"/><circle cx="18" cy="13" r="2.5" fill="#15803D"/></svg></span>';
		$sec  = '<span class="wsp-pm-pill wsp-pm-sec" title="Secure Payment"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#FAF8F4" stroke="#E2DDD4"/><path d="M18 6l7 3v4.5c0 4.2-3 7.8-7 8.8-4-1-7-4.6-7-8.8V9l7-3z" fill="none" stroke="#B8965A" stroke-width="1.6"/><path d="M15 13l2 2 4-4" fill="none" stroke="#1C1917" stroke-width="1.6" stroke-linecap="round"/></svg></span>';

		// Specific local & wallet gateways MUST be matched BEFORE generic 'stripe' / 'woocommerce_payments'.
		if ( false !== strpos( $id, 'paypal' ) || false !== strpos( $id, 'ppcp' ) || false !== strpos( $id, 'ppec' ) ) {
			return $pp;
		}
		if ( false !== strpos( $id, 'klarna' ) || false !== strpos( $id, 'ratenkauf' ) || false !== strpos( $id, 'rechnung' ) ) {
			return $klar;
		}
		if ( false !== strpos( $id, 'amazon' ) ) {
			return $amzn;
		}
		if ( false !== strpos( $id, 'satispay' ) ) {
			return $sat;
		}
		if ( false !== strpos( $id, 'ideal' ) || false !== strpos( $id, 'wero' ) ) {
			return $idl;
		}
		if ( false !== strpos( $id, 'sofort' ) ) {
			return $sof;
		}
		if ( false !== strpos( $id, 'giropay' ) ) {
			return $giro;
		}
		if ( false !== strpos( $id, 'bancontact' ) ) {
			return $bcon;
		}
		if ( false !== strpos( $id, 'kbc' ) || false !== strpos( $id, 'cbc' ) ) {
			return $kbc;
		}
		if ( false !== strpos( $id, 'belfius' ) ) {
			return $belf;
		}
		if ( false !== strpos( $id, 'przelewy' ) || false !== strpos( $id, 'p24' ) ) {
			return $p24;
		}
		if ( false !== strpos( $id, 'blik' ) ) {
			return $blik;
		}
		if ( false !== strpos( $id, 'eps' ) ) {
			return $eps;
		}
		if ( false !== strpos( $id, 'twint' ) ) {
			return $twi;
		}
		if ( false !== strpos( $id, 'apple' ) ) {
			return $apay . $visa . $mc;
		}
		if ( false !== strpos( $id, 'google' ) || false !== strpos( $id, 'gpay' ) ) {
			return $gpay;
		}
		if ( false !== strpos( $id, 'sepa' ) || false !== strpos( $id, 'direct_debit' ) || false !== strpos( $id, 'lastschrift' ) || false !== strpos( $id, 'pay by bank' ) || false !== strpos( $id, 'pay_by_bank' ) ) {
			return $bank . $sepa;
		}
		if ( false !== strpos( $id, 'bacs' ) || false !== strpos( $id, 'bank' ) || false !== strpos( $id, 'vorkasse' ) || false !== strpos( $id, 'überweisung' ) || false !== strpos( $id, 'ueberweisung' ) ) {
			return $bank . $sepa;
		}
		if ( false !== strpos( $id, 'cod' ) || false !== strpos( $id, 'nachnahme' ) || false !== strpos( $id, 'cash' ) ) {
			return $cod;
		}
		if ( false !== strpos( $id, 'stripe' ) || false !== strpos( $id, 'card' ) || false !== strpos( $id, 'credit' ) || false !== strpos( $id, 'kreditkarte' ) || false !== strpos( $id, 'woocommerce_payments' ) || false !== strpos( $id, 'mollie' ) || false !== strpos( $id, 'payone' ) ) {
			return $visa . $mc;
		}
		return $sec;
	}

	/**
	 * One-time v7.3 upgrades:
	 *  - `wsp_co_v73_step2_upgrade`: upgrade stale single-page checkouts to guided 2-step checkout
	 *  - `wsp_co_v73_cwc_upgrade`: migrate stale `atelier_gold` default & flush Elementor checkout CSS for CheckoutWC split style
	 */
	public static function maybe_upgrade_to_multistep_v73(): void {
		if ( 'done' !== get_option( 'wsp_co_v73_step2_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) ) {
				$cur_mode = (string) ( $saved['layout_mode'] ?? '' );
				if ( '' === $cur_mode || in_array( $cur_mode, array( 'modern_split', 'standard' ), true ) ) {
					$saved['layout_mode'] = 'step_2_express';
					self::save_config( $saved );
				}
			}
			update_option( 'wsp_co_v73_step2_upgrade', 'done', false );
		}

		if ( 'done' !== get_option( 'wsp_co_v73_cwc_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) ) {
				$changed = false;
				if ( in_array( (string) ( $saved['style_preset'] ?? '' ), array( '', 'atelier_gold' ), true ) ) {
					$saved['style_preset'] = 'likadeo_noir';
					$changed               = true;
				}
				$legacy_hex = array( '#4f4' . '6e5', '#636' . '6f1', '#433' . '8ca' );
				foreach ( array( 'accent_color', 'secondary_color' ) as $ck ) {
					if ( ! empty( $saved[ $ck ] ) && in_array( strtolower( trim( (string) $saved[ $ck ] ) ), $legacy_hex, true ) ) {
						$saved[ $ck ] = '';
						$changed      = true;
					}
				}
				if ( $changed ) {
					self::save_config( $saved );
				}
			}

			$page_ids = array();
			if ( function_exists( 'wc_get_page_id' ) ) {
				$co_pid = (int) wc_get_page_id( 'checkout' );
				if ( $co_pid > 0 ) {
					$page_ids[] = $co_pid;
				}
			}
			if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) ) {
				$tm_cfg = Template_Manager::get_config();
				$tm_co  = $tm_cfg['checkout'] ?? array();
				if ( in_array( (string) ( $tm_co['builtin_layout'] ?? '' ), array( '', 'modern_split', 'standard' ), true ) ) {
					$tm_cfg['checkout']['builtin_layout'] = 'step_2_express';
					Template_Manager::save_config( $tm_cfg );
				}
				$tid = absint( $tm_co['template_id'] ?? 0 );
				if ( $tid > 0 ) {
					$page_ids[] = $tid;
				}
			}

			foreach ( array_unique( array_filter( $page_ids ) ) as $pid ) {
				$raw_el = (string) get_post_meta( $pid, '_elementor_data', true );
				if ( '' !== $raw_el && false !== strpos( $raw_el, 'wsp_checkout_builder' ) ) {
					$updated_el = str_replace(
						array( '"layout_mode":"modern_split"', '"layout_mode":"standard"', '"style_preset":"atelier_gold"' ),
						array( '"layout_mode":"inherit"', '"layout_mode":"inherit"', '"style_preset":"inherit"' ),
						$raw_el
					);
					if ( $updated_el !== $raw_el ) {
						update_post_meta( $pid, '_elementor_data', wp_slash( $updated_el ) );
					}
					delete_post_meta( $pid, '_elementor_css' );
				}
			}

			update_option( 'wsp_co_v73_cwc_upgrade', 'done', false );
		}

		if ( 'done' !== get_option( 'wsp_co_v73_cwc_v2_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) && 'no' !== ( $saved['enable_order_bump'] ?? 'no' ) ) {
				$saved['enable_order_bump'] = 'no';
				self::save_config( $saved );
			}
			update_option( 'wsp_co_v73_cwc_v2_upgrade', 'done', false );
		}

		if ( 'done' !== get_option( 'wsp_co_v73_cwc_v3_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) ) {
				$saved['show_summary_items'] = 'no';
				self::save_config( $saved );
			}
			// Clean corrupted/placeholder single-word WooCommerce checkout privacy text (e.g. "متن").
			$raw_priv = get_option( 'woocommerce_checkout_privacy_policy_text', '' );
			if ( is_string( $raw_priv ) && self::is_stale_privacy_placeholder( $raw_priv ) ) {
				update_option( 'woocommerce_checkout_privacy_policy_text', '', false );
			}
			update_option( 'wsp_co_v73_cwc_v3_upgrade', 'done', false );
		}

		if ( 'done' !== get_option( 'wsp_co_v73_cwc_v4_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) ) {
				$cur_fields = isset( $saved['fields'] ) && is_array( $saved['fields'] ) ? $saved['fields'] : array();
				$cur_keys   = array_values(
					array_map(
						static function ( $r ): string {
							return is_array( $r ) ? (string) ( $r['key'] ?? '' ) : '';
						},
						$cur_fields
					)
				);
				$old_prefix = array( 'billing_email', 'billing_first_name', 'billing_last_name', 'billing_phone', 'billing_country' );
				$is_old_ord = count( $cur_keys ) >= 5 && array_slice( $cur_keys, 0, 5 ) === $old_prefix;
				if ( empty( $cur_fields ) || $is_old_ord ) {
					$by_key = array();
					foreach ( $cur_fields as $cf ) {
						if ( is_array( $cf ) && ! empty( $cf['key'] ) ) {
							$by_key[ (string) $cf['key'] ] = $cf;
						}
					}
					$new_fields = array();
					foreach ( self::get_default_fields() as $def_f ) {
						$dk = (string) $def_f['key'];
						if ( isset( $by_key[ $dk ] ) ) {
							$merged            = $by_key[ $dk ];
							$merged['width']   = $def_f['width'];
							$merged['step']    = $def_f['step'];
							$new_fields[]      = $merged;
							unset( $by_key[ $dk ] );
						} else {
							$new_fields[] = $def_f;
						}
					}
					foreach ( $by_key as $extra_f ) {
						$new_fields[] = $extra_f;
					}
					$saved['fields'] = $new_fields;
				}
				if ( ! isset( $saved['enable_thankyou_page'] ) ) {
					$saved['enable_thankyou_page'] = 'yes';
				}
				if ( ! isset( $saved['auto_localize_gateways'] ) ) {
					$saved['auto_localize_gateways'] = 'yes';
				}
				self::save_config( $saved );
			}
			update_option( 'wsp_co_v73_cwc_v4_upgrade', 'done', false );
		}

		if ( 'done' !== get_option( 'wsp_co_v73_cwc_v5_upgrade', '' ) ) {
			$saved = get_option( self::OPTION_KEY, null );
			if ( is_array( $saved ) ) {
				$saved['show_summary_items'] = 'yes';
				self::save_config( $saved );
			}
			update_option( 'wsp_co_v73_cwc_v5_upgrade', 'done', false );
		}
	}

	/**
	 * Smart Payment Return & Recovery Engine:
	 *  - Handles `?wsp_resume_checkout={order_id}&key={order_key}` from the redesigned `order-pay` page so
	 *    shoppers can edit their address or bag seamlessly without hitting an empty-cart wall.
	 *  - Automatically restores cart contents & customer billing fields when a shopper is bounced back to
	 *    Checkout after a cancelled/failed payment gateway redirect with an empty cart + `order_awaiting_payment`.
	 */
	public static function maybe_smart_recover_failed_checkout(): void {
		if ( is_admin() || wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC() || ! WC()->cart || ! WC()->session ) {
			return;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			return;
		}

		$lang      = self::current_lang();
		$co_url    = ( class_exists( __NAMESPACE__ . '\\Abandoned_Cart' ) && method_exists( Abandoned_Cart::class, 'get_localized_checkout_url' ) )
			? Abandoned_Cart::get_localized_checkout_url( $lang )
			: wc_get_checkout_url();

		// 1. Explicit "Edit details or bag" jump from the redesigned order-pay screen.
		$resume_id = isset( $_GET['wsp_resume_checkout'] ) ? absint( $_GET['wsp_resume_checkout'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $resume_id > 0 && '' !== $order_key && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $resume_id );
			if ( $order instanceof \WC_Order && hash_equals( (string) $order->get_order_key(), $order_key ) && $order->has_status( array( 'pending', 'failed', 'on-hold' ) ) ) {
				self::restore_cart_and_customer_from_order( $order, WC()->cart->is_empty() );
				$target = remove_query_arg( array( 'wsp_resume_checkout', 'key', 'cancel_order' ), $co_url );
				wp_safe_redirect( $target );
				exit;
			}
		}

		// 2. Automatic recovery when gateway returns shopper to /checkout/ after cancel/failure and emptied cart.
		$has_cancel_signal = isset( $_GET['cancel_order'] ) || isset( $_GET['cancelled'] ) || isset( $_GET['canceled'] ) || isset( $_GET['payment_failed'] ) || isset( $_GET['wc-gateway-cancel'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$redirect_status   = isset( $_GET['redirect_status'] ) ? sanitize_key( wp_unslash( (string) $_GET['redirect_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$awaiting_id       = (int) WC()->session->get( 'order_awaiting_payment', 0 );

		if ( $awaiting_id > 0 && WC()->cart->is_empty() && ( $has_cancel_signal || 'failed' === $redirect_status || ( function_exists( 'wc_notice_count' ) && wc_notice_count( 'error' ) > 0 ) ) ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $awaiting_id ) : false;
			if ( $order instanceof \WC_Order && $order->has_status( array( 'pending', 'failed' ) ) ) {
				if ( self::restore_cart_and_customer_from_order( $order, true ) ) {
					WC()->session->set( 'wsp_recovered_checkout_notice', '1' );
					if ( ! isset( $_GET['wsp_step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$clean_url = add_query_arg( 'wsp_step', '2', remove_query_arg( array( 'cancel_order', 'cancelled', 'canceled' ), $co_url ) );
						wp_safe_redirect( $clean_url );
						exit;
					}
				}
			}
		} elseif ( $has_cancel_signal && ! WC()->cart->is_empty() && ! isset( $_GET['wsp_step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			WC()->session->set( 'wsp_recovered_checkout_notice', '1' );
			$clean_url = add_query_arg( 'wsp_step', '2', $co_url );
			wp_safe_redirect( $clean_url );
			exit;
		}
	}

	/**
	 * Restore cart line items, coupons, and customer address fields safely from an unpaid/failed order.
	 */
	public static function restore_cart_and_customer_from_order( \WC_Order $order, bool $replace_cart = false ): bool {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return false;
		}
		$restored_any = ! $replace_cart && ! WC()->cart->is_empty();
		if ( $replace_cart ) {
			WC()->cart->empty_cart( true );
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$pid  = (int) $item->get_product_id();
				$vid  = (int) $item->get_variation_id();
				$qty  = max( 1, (int) $item->get_quantity() );
				$prod = $item->get_product();
				if ( $pid <= 0 || ! $prod || ! $prod->is_purchasable() ) {
					continue;
				}
				$attrs = array();
				if ( $vid > 0 && method_exists( $prod, 'get_variation_attributes' ) ) {
					$attrs = (array) $prod->get_variation_attributes();
				}
				try {
					if ( false !== WC()->cart->add_to_cart( $pid, $qty, $vid, $attrs ) ) {
						$restored_any = true;
					}
				} catch ( \Throwable $ignored ) {}
			}
			foreach ( $order->get_coupon_codes() as $ccode ) {
				if ( '' !== $ccode && ! WC()->cart->has_discount( $ccode ) ) {
					try {
						WC()->cart->apply_coupon( $ccode );
					} catch ( \Throwable $ignored ) {}
				}
			}
			WC()->cart->calculate_totals();
		}

		if ( WC()->customer ) {
			$map = array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'state'      => $order->get_billing_state(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
			);
			foreach ( $map as $fk => $val ) {
				$getter = 'get_billing_' . $fk;
				$setter = 'set_billing_' . $fk;
				if ( '' !== (string) $val && method_exists( WC()->customer, $setter ) ) {
					if ( $replace_cart || ! method_exists( WC()->customer, $getter ) || '' === (string) WC()->customer->{$getter}() ) {
						WC()->customer->{$setter}( $val );
					}
				}
			}
			$s_map = array(
				'first_name' => $order->get_shipping_first_name() ?: $order->get_billing_first_name(),
				'last_name'  => $order->get_shipping_last_name() ?: $order->get_billing_last_name(),
				'address_1'  => $order->get_shipping_address_1() ?: $order->get_billing_address_1(),
				'address_2'  => $order->get_shipping_address_2() ?: $order->get_billing_address_2(),
				'city'       => $order->get_shipping_city() ?: $order->get_billing_city(),
				'state'      => $order->get_shipping_state() ?: $order->get_billing_state(),
				'postcode'   => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
				'country'    => $order->get_shipping_country() ?: $order->get_billing_country(),
			);
			foreach ( $s_map as $fk => $val ) {
				$setter = 'set_shipping_' . $fk;
				if ( '' !== (string) $val && method_exists( WC()->customer, $setter ) ) {
					WC()->customer->{$setter}( $val );
				}
			}
			WC()->customer->save();
		}

		return $restored_any;
	}

	/**
	 * Render a calm, clear info banner above Checkout when returning from a cancelled/failed payment gateway attempt.
	 */
	public static function render_recovered_checkout_notice(): void {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}
		if ( '1' !== (string) WC()->session->get( 'wsp_recovered_checkout_notice', '' ) ) {
			return;
		}
		WC()->session->set( 'wsp_recovered_checkout_notice', null );
		$lang = self::current_lang();
		$pui  = self::get_pay_ui_strings( $lang );
		echo '<div class="wsp-co-recover-banner" role="status"><span class="wsp-co-rec-ico" aria-hidden="true">!</span><span>' . esc_html( $pui['recovered_notice'] ) . '</span></div>';
	}

	/**
	 * Detect corrupted or placeholder WooCommerce privacy texts (e.g. saved literal "متن" / "Text").
	 */
	public static function is_stale_privacy_placeholder( string $text, string $lang = '' ): bool {
		$plain = trim( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $plain ) {
			return true;
		}
		if ( in_array( mb_strtolower( $plain, 'UTF-8' ), array( 'متن', 'متن.', 'text', 'text.', 'placeholder', 'privacy', 'datenschutz' ), true ) ) {
			return true;
		}
		if ( '' !== $lang ) {
			$short  = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
			$is_rtl = in_array( $short, array( 'fa', 'ar', 'he' ), true );
			if ( ! $is_rtl && preg_match( '/[\x{0600}-\x{06FF}]/u', $plain ) ) {
				return true;
			}
		}
		return mb_strlen( $plain, 'UTF-8' ) < 12;
	}

	/**
	 * Automatically scan published site pages across active languages (Polylang / WPML / WP Core)
	 * to resolve the matching Privacy Policy, Terms & Conditions, or Withdrawal legal page URL & title.
	 *
	 * @param string $type Page intent (`privacy` | `terms`).
	 * @param string $lang Optional 2-letter language code.
	 * @return array{id:int,url:string,title:string}
	 */
	public static function resolve_legal_page( string $type = 'privacy', string $lang = '' ): array {
		static $cache = array();
		$short = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		$ckey  = $type . '_' . $short;
		if ( isset( $cache[ $ckey ] ) ) {
			return $cache[ $ckey ];
		}

		$dict          = self::get_localized_ui_defaults( $short );
		$default_title = ( 'terms' === $type ) ? ( $dict['terms_title'] ?? 'Terms & Conditions' ) : ( $dict['privacy_policy_title'] ?? 'Privacy Policy' );
		$candidate_id  = 0;

		// 1. Try canonical WP Privacy / WC Terms page ID translated via Polylang or WPML.
		$base_id = ( 'terms' === $type )
			? ( function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : (int) get_option( 'woocommerce_terms_page_id', 0 ) )
			: (int) get_option( 'wp_page_for_privacy_policy', 0 );

		if ( $base_id > 0 ) {
			$tr_id = $base_id;
			if ( function_exists( 'pll_get_post' ) ) {
				$maybe_tr = (int) pll_get_post( $base_id, $short );
				if ( $maybe_tr > 0 ) {
					$tr_id = $maybe_tr;
				}
			} elseif ( has_filter( 'wpml_object_id' ) ) {
				$maybe_tr = (int) apply_filters( 'wpml_object_id', $base_id, 'page', false, $short );
				if ( $maybe_tr > 0 ) {
					$tr_id = $maybe_tr;
				}
			}
			if ( 'publish' === get_post_status( $tr_id ) ) {
				$tr_lang = function_exists( 'pll_get_post_language' ) ? strtolower( substr( (string) pll_get_post_language( $tr_id, 'slug' ), 0, 2 ) ) : '';
				if ( '' === $tr_lang || $tr_lang === $short ) {
					$candidate_id = $tr_id;
				}
			}
		}

		// 2. Scan published site pages across languages if no exact translated page ID was found yet.
		if ( $candidate_id <= 0 ) {
			$slugs = ( 'terms' === $type )
				? array(
					'allgemeine-geschaeftsbedingungen',
					'geschaeftsbedingungen',
					'nutzungsbedingungen',
					'agb',
					'conditions-generales-de-vente',
					'conditions-generales',
					'cgv',
					'terms-and-conditions',
					'terms-of-service',
					'terms',
					'condiciones-generales',
					'termini-e-condizioni',
					'algemene-voorwaarden',
					'قوانین-و-مقررات',
					'شرایط-و-قوانین',
					'شرایط',
				)
				: array(
					'datenschutzerklaerung',
					'datenschutz',
					'privatsphaere',
					'politique-de-confidentialite',
					'confidentialite',
					'vie-privee',
					'privacy-policy',
					'privacy',
					'politica-de-privacidad',
					'informativa-privacy',
					'privacybeleid',
					'حریم-خصوصی',
					'سیاست-حفظ-حریم-خصوصی',
					'سياسة-الخصوصية',
				);

			$pages = get_pages(
				array(
					'post_status' => 'publish',
					'sort_column' => 'menu_order,post_title',
				)
			);

			$best_id    = 0;
			$best_score = 0;
			foreach ( (array) $pages as $pg ) {
				if ( ! ( $pg instanceof \WP_Post ) ) {
					continue;
				}
				$pid       = (int) $pg->ID;
				$p_slug    = mb_strtolower( urldecode( (string) $pg->post_name ), 'UTF-8' );
				$p_title   = mb_strtolower( trim( (string) $pg->post_title ), 'UTF-8' );
				$score     = 0;

				foreach ( $slugs as $kw ) {
					if ( $p_slug === $kw ) {
						$score = max( $score, 80 );
					} elseif ( false !== mb_strpos( $p_slug, $kw ) ) {
						$score = max( $score, 55 );
					} elseif ( false !== mb_strpos( $p_title, str_replace( '-', ' ', $kw ) ) ) {
						$score = max( $score, 40 );
					}
				}
				if ( $score <= 0 ) {
					continue;
				}

				if ( function_exists( 'pll_get_post_language' ) ) {
					$pl = strtolower( substr( (string) pll_get_post_language( $pid, 'slug' ), 0, 2 ) );
					if ( $pl === $short ) {
						$score += 100;
					} elseif ( '' !== $pl ) {
						$score -= 10;
					}
				}
				if ( $score > $best_score ) {
					$best_score = $score;
					$best_id    = $pid;
				}
			}

			if ( $best_id > 0 ) {
				if ( function_exists( 'pll_get_post' ) ) {
					$mapped = (int) pll_get_post( $best_id, $short );
					if ( $mapped > 0 && 'publish' === get_post_status( $mapped ) ) {
						$best_id = $mapped;
					}
				}
				$candidate_id = $best_id;
			}
		}

		$url   = '';
		$title = $default_title;
		if ( $candidate_id > 0 ) {
			$url = (string) get_permalink( $candidate_id );
			$raw = trim( wp_strip_all_tags( (string) get_the_title( $candidate_id ) ) );
			if ( '' !== $raw ) {
				$title = $raw;
			}
		} elseif ( 'privacy' === $type && function_exists( 'get_privacy_policy_url' ) ) {
			$url = (string) get_privacy_policy_url();
		}

		$cache[ $ckey ] = array(
			'id'    => $candidate_id,
			'url'   => $url,
			'title' => $title,
		);
		return $cache[ $ckey ];
	}

	/**
	 * Build a clean anchor tag for a resolved legal page (or plain text if no page exists yet).
	 *
	 * @param array{id:int,url:string,title:string} $page Legal page descriptor.
	 */
	private static function format_legal_link_html( array $page ): string {
		$label = esc_html( (string) ( $page['title'] ?? '' ) );
		$url   = trim( (string) ( $page['url'] ?? '' ) );
		if ( '' === $url ) {
			return '<strong>' . $label . '</strong>';
		}
		return '<a href="' . esc_url( $url ) . '" class="woocommerce-privacy-policy-link wsp-co-legal-link" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
	}

	/**
	 * Intercept corrupted/stale raw option value ("متن") on the live Checkout frontend.
	 *
	 * @param mixed $value Saved WC option value.
	 * @return mixed
	 */
	public static function filter_privacy_policy_option_raw( $value ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $value;
		}
		$lang = self::current_lang();
		if ( is_string( $value ) && self::is_stale_privacy_placeholder( $value, $lang ) ) {
			$dict  = self::get_localized_ui_defaults( $lang );
			$priv  = self::resolve_legal_page( 'privacy', $lang );
			$link  = self::format_legal_link_html( $priv );
			$tpl   = $dict['privacy_notice_tpl'] ?? 'Your personal data will be used as described in our %s.';
			return sprintf( esc_html( $tpl ), $link );
		}
		return $value;
	}

	/**
	 * Ensure the checkout privacy policy paragraph always displays clean localized copy + language-matched page link.
	 *
	 * @param string $text Current WooCommerce privacy text.
	 * @param string $type Context (`checkout` or `registration`).
	 */
	public static function filter_checkout_privacy_policy_text( string $text, string $type = 'checkout' ): string {
		if ( 'checkout' !== $type || self::is_user_elementor_checkout() ) {
			return $text;
		}
		$lang = self::current_lang();
		$priv = self::resolve_legal_page( 'privacy', $lang );
		$link = self::format_legal_link_html( $priv );

		if ( self::is_stale_privacy_placeholder( $text, $lang ) ) {
			$dict = self::get_localized_ui_defaults( $lang );
			$tpl  = $dict['privacy_notice_tpl'] ?? 'Your personal data will be used as described in our %s.';
			return sprintf( esc_html( $tpl ), $link );
		}

		// Replace generic fallback links if WooCommerce inserted an untranslated or plain [privacy_policy] link.
		if ( '' !== $priv['url'] && false === stripos( $text, '<a ' ) ) {
			return trim( $text ) . ' ' . $link;
		}
		if ( '' !== $priv['url'] && preg_match( '/<a\b[^>]*class=["\'][^"\']*woocommerce-privacy-policy-link[^"\']*["\'][^>]*>.*?<\/a>/is', $text ) ) {
			return (string) preg_replace(
				'/<a\b[^>]*class=["\'][^"\']*woocommerce-privacy-policy-link[^"\']*["\'][^>]*>.*?<\/a>/is',
				$link,
				$text
			);
		}
		return $text;
	}

	/**
	 * Ensure WooCommerce's terms checkbox links to the active language's translated Terms / AGB page.
	 *
	 * @param string $text Existing checkbox label HTML.
	 */
	public static function filter_terms_checkbox_text( string $text ): string {
		if ( self::is_user_elementor_checkout() ) {
			return $text;
		}
		$lang  = self::current_lang();
		$terms = self::resolve_legal_page( 'terms', $lang );
		if ( '' === $terms['url'] ) {
			return $text;
		}
		$t_link = '<a href="' . esc_url( $terms['url'] ) . '" class="woocommerce-terms-and-conditions-link wsp-co-legal-link" target="_blank" rel="noopener noreferrer">' . esc_html( $terms['title'] ) . '</a>';
		if ( preg_match( '/<a\b[^>]*class=["\'][^"\']*woocommerce-terms-and-conditions-link[^"\']*["\'][^>]*>.*?<\/a>/is', $text ) ) {
			return (string) preg_replace(
				'/<a\b[^>]*class=["\'][^"\']*woocommerce-terms-and-conditions-link[^"\']*["\'][^>]*>.*?<\/a>/is',
				$t_link,
				$text
			);
		}
		return $text;
	}

	/**
	 * Render explicit required Privacy Policy acceptance checkbox on Checkout (linked to active language page).
	 */
	public static function render_privacy_acceptance_checkbox(): void {
		if ( self::is_user_elementor_checkout() || ! apply_filters( 'wsp_checkout_require_privacy_checkbox', true ) ) {
			return;
		}
		$lang      = self::current_lang();
		$dict      = self::get_localized_ui_defaults( $lang );
		$priv      = self::resolve_legal_page( 'privacy', $lang );
		$priv_link = self::format_legal_link_html( $priv );

		// If WooCommerce's built-in Terms checkbox is disabled/unset, include resolved Terms/AGB link alongside Privacy Policy.
		$wc_terms_on = function_exists( 'wc_terms_and_conditions_checkbox_enabled' ) && wc_terms_and_conditions_checkbox_enabled();
		$extra_terms = '';
		if ( ! $wc_terms_on ) {
			$terms = self::resolve_legal_page( 'terms', $lang );
			if ( '' !== $terms['url'] && (int) $terms['id'] !== (int) $priv['id'] ) {
				$and_word    = array(
					'de' => ' sowie die ',
					'fr' => ' ainsi que les ',
					'fa' => ' و ',
					'ar' => ' و',
					'es' => ' y los ',
					'it' => ' e i ',
					'nl' => ' en de ',
				);
				$extra_terms = ( $and_word[ $lang ] ?? ' and ' ) . self::format_legal_link_html( $terms );
			}
		}

		$tpl     = $dict['privacy_checkbox_tpl'] ?? 'I have read and accept the %s.';
		$label   = sprintf( esc_html( $tpl ), $priv_link . $extra_terms );
		$checked = ! empty( $_POST['wsp_privacy_accepted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		?>
		<p class="form-row validate-required wsp-co-privacy-row">
			<input type="hidden" name="wsp_privacy_gate" value="1" />
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox wsp-co-privacy-label" for="wsp_privacy_accepted">
				<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox wsp-co-privacy-checkbox" name="wsp_privacy_accepted" id="wsp_privacy_accepted" value="1" <?php checked( $checked ); ?> required />
				<span class="woocommerce-terms-and-conditions-checkbox-text wsp-co-privacy-text"><?php echo wp_kses_post( $label ); ?></span>&nbsp;<abbr class="required" title="<?php echo esc_attr__( 'required', 'woocommerce' ); ?>">*</abbr>
			</label>
		</p>
		<?php
	}

	/**
	 * Hide shipping-zone / geolocation debug notices on Checkout when global hiding is enabled.
	 */
	public static function suppress_checkout_geo_notices(): void {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) ) {
			return;
		}
		$wc_ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( (string) $_GET['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_co   = ( function_exists( 'is_checkout' ) && is_checkout() )
			|| in_array( $wc_ajax, array( 'update_order_review', 'checkout', 'apply_coupon', 'remove_coupon', 'update_shipping_method' ), true );
		if ( $is_co && self::is_enabled() && ! self::is_user_elementor_checkout() && method_exists( Woodmart_Compat::class, 'suppress_checkout_theme_options' ) ) {
			Woodmart_Compat::suppress_checkout_theme_options();
			self::strip_competing_order_table_filters();
		}
		$gp = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
		if ( 'yes' === ( $gp['hide_geolocation_notices'] ?? 'yes' ) ) {
			Woodmart_Compat::suppress_geo_debug_notices();
		}
	}

	/**
	 * Prevent WooCommerce Shipping Debug Mode from emitting "Customer matched zone ..." banners on live Checkout.
	 *
	 * @param mixed $enabled Current shipping debug mode value.
	 * @return mixed
	 */
	public static function maybe_disable_checkout_shipping_debug( $enabled ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $enabled;
		}
		$wc_ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( (string) $_GET['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_co   = ( function_exists( 'is_checkout' ) && is_checkout() ) || in_array( $wc_ajax, array( 'update_order_review', 'checkout', 'update_shipping_method' ), true );
		if ( ! $is_co ) {
			return $enabled;
		}
		$gp = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
		if ( 'yes' === ( $gp['hide_geolocation_notices'] ?? 'yes' ) ) {
			return 'no';
		}
		return $enabled;
	}

	/**
	 * Print checkout CSS variables safely once (inside <head> or fallback before footer script).
	 */
	public static function print_dynamic_vars_once(): void {
		if ( self::$vars_printed ) {
			return;
		}
		self::$vars_printed = true;
		$cfg                = self::get_config();
		$vars_inline        = self::get_css_vars_string( $cfg );
		?>
		<style id="wsp-co-dynamic-vars">
			.wsp-co-shell, body.wsp-co-enhanced, .wsp-ty-shell, body.wsp-ty-enhanced { <?php echo $vars_inline; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ ?> }
			.wsp-co-shell *, .wsp-ty-shell * { font-variant: normal !important; font-variant-caps: normal !important; }
			.wsp-co-mode-step_2_express[data-active-step="1"] .wsp-cwc-payment-wrap,
			.wsp-co-mode-step_2_express[data-active-step="1"] #payment,
			.wsp-co-mode-step_2_express[data-active-step="1"] [data-wsp-co-recap],
			.wsp-co-mode-step_3_luxury[data-active-step="1"] .wsp-cwc-payment-wrap,
			.wsp-co-mode-step_3_luxury[data-active-step="1"] #payment,
			.wsp-co-mode-step_3_luxury[data-active-step="1"] [data-wsp-co-recap],
			.wsp-co-mode-step_3_luxury[data-active-step="2"] .wsp-cwc-payment-wrap,
			.wsp-co-mode-step_3_luxury[data-active-step="2"] #payment,
			.wsp-co-mode-step_3_luxury[data-active-step="2"] [data-wsp-co-recap],
			.wsp-co-shell #order_review_heading,
			.wsp-co-shell .wsp-co-bump-card,
			.wsp-co-shell [data-wsp-order-bump],
			.wsp-co-shell.wsp-cwc-has-coupon .woocommerce-form-coupon-toggle { display: none !important; }
		</style>
		<?php
	}

	/**
	 * Disable WooCommerce order notes block completely if `order_comments` is disabled and no step-2 custom fields exist.
	 *
	 * @param bool $enabled Default WC flag.
	 */
	public static function maybe_toggle_order_notes( $enabled ): bool {
		$cfg    = self::get_config();
		$fields = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
		if ( empty( $fields ) ) {
			return (bool) $enabled;
		}
		$has_active_order_field = false;
		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) || 'yes' !== ( $f['enabled'] ?? 'yes' ) ) {
				continue;
			}
			$key        = sanitize_key( (string) ( $f['key'] ?? '' ) );
			$is_builtin = 'yes' === ( $f['builtin'] ?? 'no' );
			$step       = max( 1, min( 2, (int) ( $f['step'] ?? 1 ) ) );
			if ( 'order_comments' === $key || ( ! $is_builtin && 2 === $step ) ) {
				$has_active_order_field = true;
				break;
			}
		}
		return $has_active_order_field ? (bool) $enabled : false;
	}

	/**
	 * Server-side primary Continue CTA inside #customer_details for multi-step checkout modes.
	 */
	public static function render_step_next_button(): void {
		if ( self::$next_printed || is_admin() || self::is_user_elementor_checkout() ) {
			return;
		}
		$cfg  = self::get_config();
		$mode = self::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) );
		if ( 'step_2_express' !== $mode && 'step_3_luxury' !== $mode ) {
			return;
		}
		self::$next_printed = true;
		$lang               = self::current_lang();
		$next_lbl           = self::resolve_ui_text( 'step_next_label', $cfg, $lang );
		$is_rtl             = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$arrow_txt          = $is_rtl ? ( '← ' . $next_lbl ) : ( $next_lbl . ' →' );
		echo '<button type="button" class="wsp-co-next-btn" data-wsp-co-next="2">' . esc_html( $arrow_txt ) . '</button>';
	}

	/**
	 * Server-side customer recap bar right above #order_review (persists across WooCommerce update_checkout AJAX).
	 */
	public static function render_recap_bar(): void {
		if ( self::$recap_printed || is_admin() || self::is_user_elementor_checkout() ) {
			return;
		}
		$cfg  = self::get_config();
		$mode = self::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) );
		if ( 'step_2_express' !== $mode && 'step_3_luxury' !== $mode ) {
			return;
		}
		self::$recap_printed = true;
		$lang                = self::current_lang();
		$dict                = self::get_localized_ui_defaults( $lang );
		$back_lbl            = self::resolve_ui_text( 'step_back_label', $cfg, $lang );
		?>
		<div class="wsp-co-recap" data-wsp-co-recap>
			<div class="wsp-co-recap-info">
				<small><?php echo esc_html( $dict['delivering_to'] ); ?></small>
				<span data-wsp-co-recap-text><?php echo esc_html( $dict['details_entered'] ); ?></span>
			</div>
			<button type="button" class="wsp-co-prev-btn" data-wsp-co-back="1"><?php echo esc_html( $back_lbl ); ?></button>
		</div>
		<?php
	}

	/**
	 * Resolve a field property (custom_lbl / placeholder / options) strictly respecting active Polylang language.
	 *
	 * @param array<string, mixed> $field Field config array.
	 * @param string               $prop  Property key (`custom_lbl`, `placeholder`, `options`).
	 * @param string               $lang  2-letter active language slug.
	 */
	public static function resolve_field_prop( array $field, string $prop, string $lang = '' ): string {
		$short       = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		$is_rtl_lang = in_array( $short, array( 'fa', 'ar', 'he' ), true );
		if ( isset( $field['i18n'][ $short ][ $prop ] ) ) {
			$i18n_val = trim( (string) $field['i18n'][ $short ][ $prop ] );
			if ( '' !== $i18n_val && ( $is_rtl_lang || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $i18n_val ) ) ) {
				return $i18n_val;
			}
		}
		$val = trim( (string) ( $field[ $prop ] ?? '' ) );
		if ( '' !== $val && function_exists( 'pll__' ) ) {
			$tr = pll__( $val );
			if ( is_string( $tr ) && '' !== $tr && $tr !== $val ) {
				if ( $is_rtl_lang || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $tr ) ) {
					return $tr;
				}
			}
		}
		// Prevent Persian custom field labels/placeholders from leaking onto non-Persian stores.
		if ( '' !== $val && ! $is_rtl_lang && preg_match( '/[\x{0600}-\x{06FF}]/u', $val ) ) {
			return '';
		}
		return $val;
	}

	/**
	 * Build deterministic priority, width-class, and step-class mapping for built-in Checkout fields.
	 * Prevents WooCommerce `WC_Countries::get_country_locale()` and frontend `address-i18n.js`
	 * from scrambling billing field rows (e.g. postcode/city/country/phone on `/de/kasse/`).
	 *
	 * @return array<string, array{priority:int,class:string,step_class:string,enabled:bool}>
	 */
	private static function get_checkout_field_layout_map(): array {
		$cfg    = self::get_config();
		$fields = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
		$map    = array();
		$half_t = 0;
		$prio   = 10;

		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$key = sanitize_key( (string) ( $f['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}
			$is_builtin = 'yes' === ( $f['builtin'] ?? 'no' );
			$enabled    = 'yes' === ( $f['enabled'] ?? 'yes' );
			$step       = max( 1, min( 2, (int) ( $f['step'] ?? 1 ) ) );
			$width      = ( 'half' === ( $f['width'] ?? 'full' ) ) ? 'half' : 'full';
			$is_order   = ( 'order_comments' === $key || ( ! $is_builtin && 2 === $step ) );

			if ( ! $enabled || $is_order ) {
				$map[ $key ] = array(
					'priority'   => $prio,
					'class'      => 'form-row-wide',
					'step_class' => 'wsp-co-field-step-' . $step,
					'enabled'    => $enabled,
				);
				$prio += 10;
				continue;
			}

			if ( 'half' === $width ) {
				$row_cls = ( 0 === $half_t ) ? 'form-row-first' : 'form-row-last';
				$half_t  = ( 0 === $half_t ) ? 1 : 0;
			} else {
				$row_cls = 'form-row-wide';
				$half_t  = 0;
			}

			$map[ $key ] = array(
				'priority'   => $prio,
				'class'      => $row_cls,
				'step_class' => 'wsp-co-field-step-' . $step,
				'enabled'    => true,
			);
			$prio += 10;
		}
		return $map;
	}

	/**
	 * Lock WooCommerce default address field priorities & classes to Checkout Studio order.
	 *
	 * @param array<string, array<string, mixed>> $fields Default address fields.
	 * @return array<string, array<string, mixed>>
	 */
	public static function filter_default_address_fields( array $fields ): array {
		if ( ( is_admin() && ! wp_doing_ajax() ) || self::is_user_elementor_checkout() ) {
			return $fields;
		}
		$map = self::get_checkout_field_layout_map();
		foreach ( $fields as $short_key => &$f ) {
			$bk = 'billing_' . $short_key;
			if ( ! isset( $map[ $bk ] ) ) {
				continue;
			}
			$f['priority'] = $map[ $bk ]['priority'];
			$classes       = array_values(
				array_diff(
					(array) ( $f['class'] ?? array() ),
					array( 'form-row-first', 'form-row-last', 'form-row-wide', 'wsp-co-field-step-1', 'wsp-co-field-step-2' )
				)
			);
			$classes[]  = $map[ $bk ]['class'];
			$classes[]  = $map[ $bk ]['step_class'];
			$f['class'] = $classes;
		}
		unset( $f );
		return $fields;
	}

	/**
	 * Prevent WooCommerce country-specific locale priorities (e.g. `DE` postcode 65 / city 70 / state 80)
	 * from overriding Checkout Studio's grid order inside `address-i18n.js`.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locale Country locale map.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function filter_country_locale( array $locale ): array {
		if ( ( is_admin() && ! wp_doing_ajax() ) || self::is_user_elementor_checkout() ) {
			return $locale;
		}
		$map = self::get_checkout_field_layout_map();
		$addr_keys = array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'postcode', 'city', 'state' );
		foreach ( $locale as $country_code => &$c_fields ) {
			if ( ! is_array( $c_fields ) ) {
				continue;
			}
			foreach ( $addr_keys as $ak ) {
				$bk = 'billing_' . $ak;
				if ( ! isset( $map[ $bk ] ) || ! $map[ $bk ]['enabled'] ) {
					continue;
				}
				if ( ! isset( $c_fields[ $ak ] ) || ! is_array( $c_fields[ $ak ] ) ) {
					$c_fields[ $ak ] = array();
				}
				$c_fields[ $ak ]['priority'] = $map[ $bk ]['priority'];
			}
		}
		unset( $c_fields );
		return $locale;
	}

	/**
	 * Apply visual Checkout Field Builder configuration to WooCommerce checkout fields.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $wc_fields WooCommerce fields.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function filter_checkout_fields( array $wc_fields ): array {
		$cfg    = self::get_config();
		$fields = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
		if ( empty( $fields ) ) {
			return $wc_fields;
		}

		$lang = self::current_lang();
		$dict = self::get_localized_ui_defaults( $lang );

		// Hide secondary shipping address block if merchant opted for single-address fast checkout.
		if ( 'yes' !== ( $cfg['enable_shipping_addr'] ?? 'no' ) && isset( $wc_fields['shipping'] ) ) {
			$wc_fields['shipping'] = array();
		}

		$half_toggles = array(
			'billing' => 0,
			'order'   => 0,
		);
		$priority     = 10;

		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$key        = sanitize_key( (string) ( $f['key'] ?? '' ) );
			$is_builtin = 'yes' === ( $f['builtin'] ?? 'no' );
			$enabled    = 'yes' === ( $f['enabled'] ?? 'yes' );
			$step       = max( 1, min( 2, (int) ( $f['step'] ?? 1 ) ) );
			$width      = ( 'half' === ( $f['width'] ?? 'full' ) ) ? 'half' : 'full';
			$required   = 'yes' === ( $f['required'] ?? 'no' );
			$custom_lbl = self::resolve_field_prop( $f, 'custom_lbl', $lang );
			$ph         = self::resolve_field_prop( $f, 'placeholder', $lang );
			$ftype      = sanitize_key( (string) ( $f['type'] ?? 'text' ) );

			if ( '' === $key ) {
				continue;
			}

			$section = ( 'order_comments' === $key || ( ! $is_builtin && 2 === $step ) ) ? 'order' : 'billing';

			if ( ! $enabled ) {
				unset( $wc_fields['billing'][ $key ], $wc_fields['order'][ $key ] );
				continue;
			}

			// Prevent any field key from existing in both billing and order groups simultaneously.
			if ( 'order' === $section ) {
				unset( $wc_fields['billing'][ $key ] );
			} else {
				unset( $wc_fields['order'][ $key ] );
			}

			// Width class pairing per section so consecutive half-width fields sit cleanly side-by-side.
			if ( 'half' === $width ) {
				$row_cls                  = ( 0 === $half_toggles[ $section ] ) ? 'form-row-first' : 'form-row-last';
				$half_toggles[ $section ] = ( 0 === $half_toggles[ $section ] ) ? 1 : 0;
			} else {
				$row_cls                  = 'form-row-wide';
				$half_toggles[ $section ] = 0;
			}

			$step_cls = 'wsp-co-field-step-' . $step;

			if ( $is_builtin ) {
				if ( ! isset( $wc_fields[ $section ][ $key ] ) ) {
					continue;
				}
				$existing = &$wc_fields[ $section ][ $key ];
				$existing['required'] = $required;
				$existing['priority'] = $priority;
				if ( '' !== $custom_lbl ) {
					$existing['label'] = $custom_lbl;
				}
				if ( '' !== $ph ) {
					$existing['placeholder'] = $ph;
				}
				$classes = array_values(
					array_diff(
						(array) ( $existing['class'] ?? array() ),
						array( 'form-row-first', 'form-row-last', 'form-row-wide', 'wsp-co-field-step-1', 'wsp-co-field-step-2' )
					)
				);
				$classes[]         = $row_cls;
				$classes[]         = $step_cls;
				$existing['class'] = $classes;
				$existing['custom_attributes']['data-wsp-co-step'] = (string) $step;
				unset( $existing );
			} else {
				// Custom field added via Checkout Field Studio.
				$fallback_lbl = (string) ( $f['label'] ?? $key );
				if ( ! in_array( $lang, array( 'fa', 'ar', 'he' ), true ) && preg_match( '/[\x{0600}-\x{06FF}]/u', $fallback_lbl ) ) {
					$fallback_lbl = ucwords( str_replace( array( 'wsp_cf_', '_' ), array( '', ' ' ), $key ) );
				}
				$def_f = array(
					'type'              => in_array( $ftype, array( 'text', 'tel', 'email', 'number', 'textarea', 'select', 'checkbox', 'date' ), true ) ? $ftype : 'text',
					'label'             => '' !== $custom_lbl ? $custom_lbl : $fallback_lbl,
					'placeholder'       => $ph,
					'required'          => $required,
					'priority'          => $priority,
					'class'             => array( $row_cls, $step_cls, 'wsp-co-custom-field' ),
					'custom_attributes' => array( 'data-wsp-co-step' => (string) $step ),
				);
				if ( 'select' === $def_f['type'] ) {
					$opts_raw = self::resolve_field_prop( $f, 'options', $lang );
					$parts    = preg_split( '/[\r\n,|]+/', $opts_raw );
					$opts_arr = array( '' => $dict['select_option'] );
					foreach ( (array) $parts as $pt ) {
						$pt = trim( (string) $pt );
						if ( '' !== $pt ) {
							$opts_arr[ $pt ] = $pt;
						}
					}
					$def_f['options'] = $opts_arr;
				}
				$wc_fields[ $section ][ $key ] = $def_f;
			}
			$priority += 10;
		}

		return $wc_fields;
	}

	/**
	 * Server-side validation for enabled required custom fields.
	 */
	public static function validate_custom_fields_on_checkout(): void {
		$cfg    = self::get_config();
		$fields = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
		$lang   = self::current_lang();
		$dict   = self::get_localized_ui_defaults( $lang );

		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) || 'yes' === ( $f['builtin'] ?? 'no' ) || 'yes' !== ( $f['enabled'] ?? 'yes' ) || 'yes' !== ( $f['required'] ?? 'no' ) ) {
				continue;
			}
			$key = sanitize_key( (string) ( $f['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}
			$val = isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' === $val && function_exists( 'wc_add_notice' ) ) {
				$lbl = self::resolve_field_prop( $f, 'custom_lbl', $lang ) ?: (string) ( $f['label'] ?? $key );
				wc_add_notice(
					sprintf( $dict['required_err'], '<strong>' . esc_html( $lbl ) . '</strong>' ),
					'error'
				);
			}
		}

		if (
			apply_filters( 'wsp_checkout_require_privacy_checkbox', true )
			&& ! empty( $_POST['wsp_privacy_gate'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			&& empty( $_POST['wsp_privacy_accepted'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			&& function_exists( 'wc_add_notice' )
		) {
			wc_add_notice(
				esc_html( $dict['privacy_required_err'] ?? 'Please read and accept the privacy policy to complete your order.' ),
				'error'
			);
		}
	}

	/**
	 * Persist submitted custom fields into HPOS-safe order metadata.
	 *
	 * @param \WC_Order            $order Order object.
	 * @param array<string, mixed> $data  Posted data.
	 */
	public static function save_custom_fields_to_order( $order, $data ): void {
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		try {
			$cfg        = self::get_config();
			$fields     = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
			$lang       = self::current_lang();
			$dict       = self::get_localized_ui_defaults( $lang );
			$saved_list = array();

			if ( ! empty( $_POST['wsp_privacy_accepted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$order->update_meta_data( '_wsp_privacy_accepted', 'yes' );
				$order->update_meta_data( '_wsp_privacy_accepted_lang', $lang );
				$order->update_meta_data( '_wsp_privacy_accepted_at', current_time( 'mysql' ) );
			}

			foreach ( $fields as $f ) {
				if ( ! is_array( $f ) || 'yes' === ( $f['builtin'] ?? 'no' ) || 'yes' !== ( $f['enabled'] ?? 'yes' ) ) {
					continue;
				}
				$key = sanitize_key( (string) ( $f['key'] ?? '' ) );
				if ( '' === $key ) {
					continue;
				}
				$ftype = sanitize_key( (string) ( $f['type'] ?? 'text' ) );
				$raw   = $_POST[ $key ] ?? ( $data[ $key ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( 'checkbox' === $ftype ) {
					$val = ! empty( $raw ) ? $dict['yes_label'] : '';
				} elseif ( 'textarea' === $ftype ) {
					$val = sanitize_textarea_field( wp_unslash( (string) $raw ) );
				} else {
					$val = sanitize_text_field( wp_unslash( (string) $raw ) );
				}
				if ( '' !== trim( $val ) ) {
					$lbl = self::resolve_field_prop( $f, 'custom_lbl', $lang ) ?: (string) ( $f['label'] ?? $key );
					$order->update_meta_data( '_' . $key, $val );
					$saved_list[ $key ] = array(
						'label' => $lbl,
						'value' => $val,
					);
				}
			}

			if ( ! empty( $saved_list ) ) {
				$order->update_meta_data( '_wsp_co_custom_fields', $saved_list );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Checkout_Conversion::save_custom_fields_to_order' );
			}
		}
	}

	/**
	 * Display custom checkout fields inside WooCommerce Admin Order Details.
	 *
	 * @param \WC_Order $order Order object.
	 */
	public static function render_custom_fields_admin_order( $order ): void {
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$list = $order->get_meta( '_wsp_co_custom_fields', true );
		if ( ! is_array( $list ) || empty( $list ) ) {
			return;
		}
		echo '<div class="wsp-admin-order-cf" style="margin-top:12px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">';
		echo '<strong style="display:block;margin-bottom:6px;">' . esc_html__( 'Checkout Custom Fields', 'wsp-elementor-product' ) . '</strong>';
		foreach ( $list as $row ) {
			if ( ! empty( $row['label'] ) && '' !== (string) ( $row['value'] ?? '' ) ) {
				echo '<p style="margin:3px 0;"><strong>' . esc_html( (string) $row['label'] ) . ':</strong> ' . esc_html( (string) $row['value'] ) . '</p>';
			}
		}
		echo '</div>';
	}

	/**
	 * Include custom checkout fields in customer/admin order emails.
	 *
	 * @param \WC_Order $order         Order object.
	 * @param bool      $sent_to_admin Admin flag.
	 * @param bool      $plain_text    Plain text flag.
	 */
	public static function render_custom_fields_email( $order, $sent_to_admin, $plain_text ): void {
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$list = $order->get_meta( '_wsp_co_custom_fields', true );
		if ( ! is_array( $list ) || empty( $list ) ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Additional Details', 'wsp-elementor-product' ) . ":\n";
			foreach ( $list as $row ) {
				echo '- ' . esc_html( (string) ( $row['label'] ?? '' ) ) . ': ' . esc_html( (string) ( $row['value'] ?? '' ) ) . "\n";
			}
			return;
		}
		echo '<div style="margin:16px 0;padding:12px 16px;background:#faf8f4;border:1px solid #e6ddd0;border-radius:10px;">';
		foreach ( $list as $row ) {
			echo '<p style="margin:4px 0;"><strong>' . esc_html( (string) ( $row['label'] ?? '' ) ) . ':</strong> ' . esc_html( (string) ( $row['value'] ?? '' ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Strip competing theme (WoodMart Checkout_Order_Table) filters on checkout order review hooks
	 * so theme remove buttons, duplicate thumbnails, and duplicate quantity inputs are cleanly omitted.
	 */
	public static function strip_competing_order_table_filters(): void {
		if ( ! self::is_enabled() || self::is_user_elementor_checkout() ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['compact_summary'] ?? 'yes' ) ) {
			return;
		}
		foreach ( array( 'woocommerce_cart_item_name', 'woocommerce_checkout_cart_item_quantity', 'woocommerce_get_item_data' ) as $hook ) {
			if ( empty( $GLOBALS['wp_filter'][ $hook ] ) || ! is_object( $GLOBALS['wp_filter'][ $hook ] ) ) {
				continue;
			}
			$hook_obj = $GLOBALS['wp_filter'][ $hook ];
			if ( empty( $hook_obj->callbacks ) || ! is_array( $hook_obj->callbacks ) ) {
				continue;
			}
			foreach ( $hook_obj->callbacks as $prio => $items ) {
				foreach ( (array) $items as $cb ) {
					if ( ! isset( $cb['function'] ) ) {
						continue;
					}
					$fn     = $cb['function'];
					$target = '';
					if ( is_array( $fn ) && isset( $fn[0] ) ) {
						$target = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
					} elseif ( is_string( $fn ) ) {
						$target = $fn;
					}
					if ( '' === $target ) {
						continue;
					}
					if (
						false !== stripos( $target, 'XTS\\Modules\\Checkout_Order_Table' ) ||
						false !== stripos( $target, 'woodmart_' ) ||
						false !== stripos( $target, 'xts_' )
					) {
						remove_filter( $hook, $fn, (int) $prio );
					}
				}
			}
		}
	}

	/**
	 * Remove noisy theme-injected SKU rows from Checkout order summary while keeping real product attributes intact.
	 *
	 * @param array<int, array<string, mixed>> $item_data Existing item rows.
	 * @param array<string, mixed>             $cart_item Cart item array.
	 * @return array<int, array<string, mixed>>
	 */
	public static function clean_checkout_item_data( array $item_data, array $cart_item ): array {
		unset( $cart_item );
		$wc_ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( (string) $_GET['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_co   = ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url() ) )
			|| in_array( $wc_ajax, array( 'update_order_review', 'checkout', 'apply_coupon', 'remove_coupon', 'update_shipping_method' ), true );
		if ( ! $is_co || self::is_user_elementor_checkout() ) {
			return $item_data;
		}
		$filtered = array();
		foreach ( $item_data as $row ) {
			$key_txt = strtolower( trim( wp_strip_all_tags( (string) ( $row['key'] ?? $row['name'] ?? '' ) ) ) );
			if ( in_array( $key_txt, array( 'sku', 'sku:', 'art.-nr.', 'art.-nr.:', 'artikelnummer', 'réf.', 'ref.', 'کد محصول' ), true ) ) {
				continue;
			}
			$filtered[] = $row;
		}
		return $filtered;
	}

	/**
	 * Clean duplicate quantity stepper inputs injected by themes into `woocommerce_checkout_cart_item_quantity`
	 * whenever Veltron Checkout Studio's compact quantity stepper is active.
	 *
	 * @param string               $qty_html  Existing quantity HTML.
	 * @param array<string, mixed> $cart_item Cart item array.
	 * @param string               $cart_key  Cart item key.
	 */
	public static function clean_checkout_cart_item_quantity( string $qty_html, array $cart_item, string $cart_key ): string {
		unset( $cart_key, $cart_item );
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) {
			return $qty_html;
		}
		if ( self::is_user_elementor_checkout() ) {
			return $qty_html;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['compact_summary'] ?? 'yes' ) ) {
			return $qty_html;
		}
		// Compact summary renders the quantity badge on the thumbnail (and interactive +/- stepper below),
		// so suppress WooCommerce's redundant "× 1" label and any theme duplicate <input> steppers.
		return '';
	}

	/**
	 * Enhance WooCommerce checkout summary product rows with crisp proportional thumbnail & +/- quick qty stepper.
	 *
	 * @param string               $name      Existing item name HTML.
	 * @param array<string, mixed> $cart_item Cart item array.
	 * @param string               $cart_key  Cart item key.
	 */
	public static function enhance_checkout_summary_item_name( string $name, array $cart_item, string $cart_key ): string {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) {
			return $name;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['compact_summary'] ?? 'yes' ) ) {
			return $name;
		}
		if ( false !== strpos( $name, 'wsp-co-sum-row' ) ) {
			return $name;
		}
		$prod = $cart_item['data'] ?? null;
		if ( ! ( $prod instanceof \WC_Product ) ) {
			return $name;
		}
		$lang    = self::current_lang();
		$dict    = self::get_localized_ui_defaults( $lang );
		$img_id  = $prod->get_image_id();
		$img_url = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
		$qty     = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );
		$is_gift = ! empty( $cart_item['_wsp_auto_free_gift'] );

		// Sanitize out any duplicate theme remove button, thumbnail image, or quantity input injected ahead of priority 999.
		$clean_name = $name;
		if ( false !== stripos( $clean_name, '<img' ) || false !== stripos( $clean_name, 'wd-checkout-' ) || false !== stripos( $clean_name, 'class="quantity"' ) || false !== stripos( $clean_name, 'remove' ) || false !== strpos( $clean_name, '×' ) ) {
			if ( preg_match( '#<(?:div|span)\b[^>]*class=["\'][^"\']*\bwd-checkout-prod-title\b[^"\']*["\'][^>]*>(.*?)</(?:div|span)>#is', $clean_name, $tm ) ) {
				$clean_name = (string) $tm[1];
			} else {
				$clean_name = preg_replace( '#<a\b[^>]*class=["\'][^"\']*\b(?:remove|wd-checkout-remove-btn)\b[^"\']*["\'][^>]*>.*?</a>#is', '', $clean_name );
				$clean_name = preg_replace( '#<div\b[^>]*class=["\'][^"\']*\b(?:wd-checkout-remove-btn|wd-checkout-prod-img)\b[^"\']*["\'][^>]*>(?:(?!</?div\b).)*</div>#is', '', (string) $clean_name );
				for ( $pass = 0; $pass < 3; $pass++ ) {
					$next_clean = preg_replace( '#<div\b[^>]*class=["\'][^"\']*\bquantity\b[^"\']*["\'][^>]*>(?:(?!</?div\b).)*</div>#is', '', (string) $clean_name );
					if ( null === $next_clean || $next_clean === $clean_name ) {
						break;
					}
					$clean_name = $next_clean;
				}
				$clean_name = preg_replace( '#<img\b[^>]*>#is', '', (string) $clean_name );
				$clean_name = preg_replace( '#^\s*(?:&times;|×)\s*#u', '', (string) $clean_name );
			}
			$clean_name = trim( (string) $clean_name );
			$plain_name = trim( (string) preg_replace( '#[\x{00D7}\s]+#u', '', wp_strip_all_tags( $clean_name ) ) );
			if ( '' === $plain_name ) {
				$clean_name = esc_html( $prod->get_name() );
			}
		}

		$thumb_html = sprintf(
			'<span class="wsp-co-sum-row"><span class="wsp-co-sum-thumb"><img class="wsp-co-primary-thumb" src="%1$s" alt="%2$s" loading="lazy" /><span class="wsp-co-thumb-qty">%3$d</span></span><span class="wsp-co-sum-meta"><span class="wsp-co-sum-title">%4$s</span>',
			esc_url( (string) $img_url ),
			esc_attr( $prod->get_name() ),
			$qty,
			$clean_name
		);

		$remove_lbl = $dict['remove_item'] ?? __( 'Remove', 'woocommerce' );
		if ( ! $is_gift ) {
			$thumb_html .= '<div class="wsp-co-sum-actions">';
			if ( 'yes' === ( $cfg['show_qty_in_checkout'] ?? 'yes' ) && ! $prod->is_sold_individually() ) {
				$thumb_html .= sprintf(
					'<span class="wsp-co-qty-stepper" data-cart-key="%1$s"><button type="button" class="wsp-co-qty-btn" data-delta="-1" aria-label="%3$s">−</button><span class="wsp-co-qty-val">%2$d</span><button type="button" class="wsp-co-qty-btn" data-delta="1" aria-label="%4$s">+</button></span>',
					esc_attr( $cart_key ),
					$qty,
					esc_attr( $dict['qty_dec'] ),
					esc_attr( $dict['qty_inc'] )
				);
			}
			$thumb_html .= sprintf(
				'<button type="button" class="wsp-co-remove-btn" data-cart-key="%1$s" aria-label="%2$s" title="%2$s"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg><span>%3$s</span></button>',
				esc_attr( $cart_key ),
				esc_attr( $remove_lbl ),
				esc_html( $remove_lbl )
			);
			$thumb_html .= '</div>';
		}
		$thumb_html .= '</span></span>';

		return $thumb_html;
	}

	/**
	 * AJAX: Update item quantity or remove item directly inside Checkout order summary.
	 */
	public static function ajax_update_checkout_item_qty(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Cart is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}
		$key    = isset( $_POST['cart_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cart_key'] ) ) : '';
		$delta  = isset( $_POST['delta'] ) ? (int) $_POST['delta'] : 0;
		$remove = ! empty( $_POST['remove'] ) && '1' === (string) $_POST['remove'];
		$cart   = WC()->cart->get_cart();
		if ( '' === $key || ! isset( $cart[ $key ] ) || ! empty( $cart[ $key ]['_wsp_auto_free_gift'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid cart item.', 'wsp-elementor-product' ) ), 400 );
		}
		$new_qty = $remove ? 0 : max( 0, (int) $cart[ $key ]['quantity'] + $delta );
		if ( 0 === $new_qty ) {
			WC()->cart->remove_cart_item( $key );
		} else {
			WC()->cart->set_quantity( $key, $new_qty, true );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'qty' => $new_qty, 'empty' => WC()->cart->is_empty() ) );
	}

	/**
	 * Pick best eligible Order Bump product (Polylang-translated & stock/status verified).
	 *
	 * @return \WC_Product|null
	 */
	public static function resolve_bump_product(): ?\WC_Product {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_order_bump'] ?? 'yes' ) ) {
			return null;
		}

		$lang        = self::current_lang();
		$in_cart_ids = array();
		$bump_in_id  = 0;
		foreach ( WC()->cart->get_cart() as $citem ) {
			$pid = absint( $citem['product_id'] ?? 0 );
			if ( ! empty( $citem['_wsp_order_bump'] ) ) {
				$bump_in_id = $pid;
			}
			if ( $pid > 0 ) {
				$in_cart_ids[] = $pid;
			}
		}

		if ( $bump_in_id > 0 ) {
			$bp = wc_get_product( $bump_in_id );
			if ( $bp instanceof \WC_Product && 'publish' === $bp->get_status() ) {
				return $bp;
			}
		}

		$cand_id = 0;
		$prod    = null;
		if ( 'manual' === ( $cfg['bump_source'] ?? 'auto_smart' ) && (int) ( $cfg['bump_product_id'] ?? 0 ) > 0 ) {
			$cand_id = absint( $cfg['bump_product_id'] );
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				$cand_id = Polylang_Compat::translate_post_id( $cand_id, $lang );
			}
			if ( $cand_id > 0 && ! in_array( $cand_id, $in_cart_ids, true ) ) {
				$maybe = wc_get_product( $cand_id );
				if (
					$maybe instanceof \WC_Product
					&& 'publish' === $maybe->get_status()
					&& ! post_password_required( $cand_id )
					&& $maybe->is_purchasable()
					&& $maybe->is_in_stock()
					&& $maybe->is_type( 'simple' )
					&& (float) $maybe->get_price() > 0
				) {
					$prod = $maybe;
				}
			}
		} elseif ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) && method_exists( __NAMESPACE__ . '\\Cart_Smart_Engine', 'get_smart_pairings' ) ) {
			$cart_cfg = class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ? Luxury_Cart::get_admin_config() : array();
			$pairs    = Cart_Smart_Engine::get_smart_pairings( $lang, is_array( $cart_cfg ) ? $cart_cfg : array(), 'all' );
			if ( ! empty( $pairs['items'] ) && is_array( $pairs['items'] ) ) {
				foreach ( $pairs['items'] as $pit ) {
					$pid = absint( $pit['id'] ?? 0 );
					if ( $pid <= 0 || in_array( $pid, $in_cart_ids, true ) || post_password_required( $pid ) ) {
						continue;
					}
					$maybe = wc_get_product( $pid );
					if (
						$maybe instanceof \WC_Product
						&& 'publish' === $maybe->get_status()
						&& $maybe->is_purchasable()
						&& $maybe->is_in_stock()
						&& $maybe->is_type( 'simple' )
						&& (float) $maybe->get_price() > 0
					) {
						$prod = $maybe;
						break;
					}
				}
			}
		}

		return $prod;
	}

	/**
	 * Order Bump recommendations on Checkout are disabled per store UX directive.
	 */
	public static function render_order_bump_box(): void {
		if ( ! apply_filters( 'wsp_checkout_enable_order_bump', false ) ) {
			return;
		}
		if ( self::$bump_rendered || ! self::is_enabled() ) {
			return;
		}
		$prod = self::resolve_bump_product();
		if ( ! $prod ) {
			return;
		}
		self::$bump_rendered = true;
		$cfg     = self::get_config();
		$lang    = self::current_lang();
		$pid     = (int) $prod->get_id();
		$pct     = max( 0.0, min( 80.0, (float) ( $cfg['bump_discount_pct'] ?? 20 ) ) );
		$raw_p   = (float) $prod->get_price();
		$bump_p  = round( $raw_p * ( 1 - ( $pct / 100 ) ), wc_get_price_decimals() );
		$img_url = $prod->get_image_id() ? wp_get_attachment_image_url( $prod->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );

		$is_checked = false;
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $citem ) {
				if ( ! empty( $citem['_wsp_order_bump'] ) && absint( $citem['product_id'] ?? 0 ) === $pid ) {
					$is_checked = true;
					break;
				}
			}
		}

		$badge = self::resolve_ui_text( 'bump_badge', $cfg, $lang );
		$desc  = str_replace(
			'{discount}',
			rtrim( rtrim( number_format( $pct, 1 ), '0' ), '.' ),
			self::resolve_ui_text( 'bump_desc', $cfg, $lang )
		);
		?>
		<div class="wsp-order-bump-card<?php echo $is_checked ? ' is-added' : ''; ?>" data-wsp-order-bump data-product-id="<?php echo esc_attr( (string) $pid ); ?>">
			<div class="wsp-ob-badge"><?php echo esc_html( $badge ); ?></div>
			<label class="wsp-ob-toggle">
				<input type="checkbox" class="wsp-ob-check" <?php checked( $is_checked ); ?> />
				<img src="<?php echo esc_url( (string) $img_url ); ?>" alt="<?php echo esc_attr( $prod->get_name() ); ?>" class="wsp-ob-img" loading="lazy" />
				<span class="wsp-ob-copy">
					<strong><?php echo esc_html( $prod->get_name() ); ?></strong>
					<small><?php echo esc_html( $desc ); ?></small>
					<span class="wsp-ob-pricing">
						<?php if ( $pct > 0 ) : ?>
							<del><?php echo wp_kses_post( wc_price( $raw_p ) ); ?></del>
						<?php endif; ?>
						<ins><?php echo wp_kses_post( wc_price( $bump_p ) ); ?></ins>
					</span>
				</span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render clean 3-badge trust strip below Checkout Place Order button.
	 */
	public static function render_checkout_trust_strip(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_trust_strip'] ?? 'yes' ) ) {
			return;
		}
		$lang  = self::current_lang();
		$items = array_filter(
			array(
				trim( self::resolve_ui_text( 'trust_1', $cfg, $lang ) ),
				trim( self::resolve_ui_text( 'trust_2', $cfg, $lang ) ),
				trim( self::resolve_ui_text( 'trust_3', $cfg, $lang ) ),
			)
		);
		if ( empty( $items ) ) {
			return;
		}
		echo '<div class="wsp-co-trust-strip">';
		foreach ( $items as $lbl ) {
			echo '<span class="wsp-co-trust-pill"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>' . esc_html( $lbl ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * AJAX: Add or remove the Order Bump item from the active cart.
	 */
	public static function ajax_toggle_order_bump(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Cart is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}
		$pid     = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$checked = ! empty( $_POST['checked'] ) && '0' !== (string) $_POST['checked'];
		$prod    = $pid > 0 ? wc_get_product( $pid ) : null;
		if ( ! ( $prod instanceof \WC_Product ) || 'publish' !== $prod->get_status() || post_password_required( $pid ) ) {
			wp_send_json_error( array( 'message' => __( 'Offer product is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}

		foreach ( WC()->cart->get_cart() as $ckey => $citem ) {
			if ( ! empty( $citem['_wsp_order_bump'] ) && absint( $citem['product_id'] ?? 0 ) === $pid ) {
				WC()->cart->remove_cart_item( $ckey );
			}
		}

		if ( $checked && $prod->is_purchasable() && $prod->is_in_stock() ) {
			$cfg  = self::get_config();
			$pct  = max( 0.0, min( 80.0, (float) ( $cfg['bump_discount_pct'] ?? 20 ) ) );
			$base = (float) $prod->get_price();
			WC()->cart->add_to_cart(
				$pid,
				1,
				0,
				array(),
				array(
					'_wsp_order_bump'      => 1,
					'_wsp_bump_disc_pct'   => $pct,
					'_wsp_base_unit_price' => $base,
				)
			);
			if ( class_exists( __NAMESPACE__ . '\\Revenue_Attribution' ) ) {
				Revenue_Attribution::track_source_event( 'order_bump', $pid, $base * ( 1 - $pct / 100 ) );
			}
		}

		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'checked' => $checked ) );
	}

	/**
	 * Apply Order Bump discount idempotently inside WooCommerce cart totals.
	 *
	 * @param \WC_Cart $cart WooCommerce cart object.
	 */
	public static function apply_order_bump_price( $cart ): void {
		if ( ! ( $cart instanceof \WC_Cart ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['_wsp_order_bump'] ) ) {
				continue;
			}
			$p = $item['data'] ?? null;
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$base = isset( $item['_wsp_base_unit_price'] )
				? (float) $item['_wsp_base_unit_price']
				: (float) $p->get_price( 'edit' );
			if ( ! isset( $item['_wsp_base_unit_price'] ) ) {
				$cart->cart_contents[ $key ]['_wsp_base_unit_price'] = $base;
			}
			$pct = max( 0.0, min( 80.0, (float) ( $item['_wsp_bump_disc_pct'] ?? 0 ) ) );
			if ( $base > 0 && $pct > 0 ) {
				$p->set_price( max( 0.01, round( $base * ( 1 - ( $pct / 100 ) ), wc_get_price_decimals() ) ) );
			}
		}
	}

	/**
	 * Display Order Bump badge inside Cart / Checkout review table.
	 *
	 * @param array<int, array<string, string>> $item_data Existing item rows.
	 * @param array<string, mixed>              $cart_item Cart item data.
	 * @return array<int, array<string, string>>
	 */
	public static function display_bump_cart_badge( array $item_data, array $cart_item ): array {
		unset( $cart_item );
		return $item_data;
	}

	/**
	 * Render post-purchase loyalty, referral & next-order conversion card on WooCommerce Thank-You page.
	 */
	public static function render_thankyou_conversion_card( int $order_id ): void {
		if ( self::$thankyou_tpl_rendered ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_thankyou'] ?? 'yes' ) || $order_id <= 0 ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}

		$uid     = (int) $order->get_user_id();
		$ref_url = '';
		$earned  = 0;
		$lp_on   = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		if ( $lp_on ) {
			$earned = (int) $order->get_meta( '_wsp_loyalty_points_awarded', true );
			if ( $earned <= 0 && method_exists( __NAMESPACE__ . '\\Loyalty_Points', 'calculate_points_for_amount' ) ) {
				$earned = (int) Loyalty_Points::calculate_points_for_amount( (float) $order->get_total() );
			}
			if ( $uid > 0 && 'yes' === ( $cfg['thankyou_show_ref'] ?? 'yes' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Points', 'get_user_referral_url' ) ) {
				$ref_url = Loyalty_Points::get_user_referral_url( $uid );
			}
		}

		if ( $earned <= 0 && '' === $ref_url ) {
			return;
		}
		?>
		<section class="wsp-thankyou-card">
			<div class="wsp-ty-kicker"><?php esc_html_e( 'VELTRON VIP REWARDS', 'wsp-elementor-product' ); ?></div>
			<h3><?php esc_html_e( 'Thank you for your order!', 'wsp-elementor-product' ); ?></h3>
			<?php if ( $earned > 0 ) : ?>
				<p>
					<strong>+<?php echo esc_html( number_format_i18n( $earned ) ); ?> <?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></strong> —
					<?php esc_html_e( 'Points are credited to your account wallet upon completion and can be redeemed for future discounts.', 'wsp-elementor-product' ); ?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $ref_url ) : ?>
				<div class="wsp-ty-meta">
					<span><?php esc_html_e( 'Invite Friends & Earn Bonus Points', 'wsp-elementor-product' ); ?>:</span>
					<input type="text" readonly value="<?php echo esc_attr( $ref_url ); ?>" style="flex:1;min-width:200px;padding:7px 10px;border-radius:8px;border:1px solid rgba(255,255,255,0.2);background:rgba(255,255,255,0.1);color:#fff;" onclick="this.select();" />
					<button type="button" class="wsp-ty-btn" style="border:none;cursor:pointer;" onclick="var i=this.previousElementSibling;i.select();try{navigator.clipboard.writeText(i.value);}catch(e){document.execCommand('copy');}this.textContent='<?php echo esc_js( __( 'Copied ✓', 'wsp-elementor-product' ) ); ?>';"><?php esc_html_e( 'Copy Link', 'wsp-elementor-product' ); ?></button>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render runtime step controller, WoodMart .row/.col-* neutralizer, error recovery, Order Bump & Qty updater.
	 */
	public static function render_checkout_runtime_enhancer(): void {
		if ( self::$script_printed || is_admin() || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			return;
		}
		$is_endpoint  = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
		$is_order_pay = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( $is_endpoint && ! $is_order_pay ) ) {
			return;
		}
		self::$script_printed = true;
		$cfg         = self::get_config();
		$lang        = self::current_lang();
		$dict        = self::get_localized_ui_defaults( $lang );
		$mode        = self::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) );
		$is_el_user  = ! $is_order_pay && self::is_user_elementor_checkout();
		$fix_imgs    = 'yes' === ( $cfg['fix_broken_pay_imgs'] ?? 'yes' );
		$show_coupon = 'yes' === ( $cfg['show_coupon_toggle'] ?? 'yes' );
		$ajax_url    = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );
		$cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		if ( class_exists( __NAMESPACE__ . '\\Abandoned_Cart' ) && method_exists( Abandoned_Cart::class, 'get_localized_cart_url' ) ) {
			$cart_url = Abandoned_Cart::get_localized_cart_url( $lang );
		}
		$nonce       = wp_create_nonce( 'wsp_ajax_nonce' );
		$next_lbl    = self::resolve_ui_text( 'step_next_label', $cfg, $lang );
		$back_lbl    = self::resolve_ui_text( 'step_back_label', $cfg, $lang );
		$is_rtl      = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		self::print_dynamic_vars_once();
		?>
		<script>
		(function(){
			if (window.__wspCoEnhanced) return;
			window.__wspCoEnhanced = true;

			var GLOBAL_MODE  = '<?php echo esc_js( $mode ); ?>';
			var IS_EL_USER   = <?php echo $is_el_user ? 'true' : 'false'; ?>;
			var IS_ORDER_PAY = <?php echo $is_order_pay ? 'true' : 'false'; ?>;
			var FIX_IMGS     = <?php echo $fix_imgs ? 'true' : 'false'; ?>;
			var SHOW_COUPON  = <?php echo $show_coupon ? 'true' : 'false'; ?>;
			var AJAX_URL     = '<?php echo esc_url_raw( $ajax_url ); ?>';
			var CART_URL     = '<?php echo esc_url_raw( $cart_url ); ?>';
			var NONCE        = '<?php echo esc_js( $nonce ); ?>';
			var IS_RTL       = <?php echo $is_rtl ? 'true' : 'false'; ?>;
			var UI_TEXT = {
				cartCrumb: <?php echo wp_json_encode( $dict['cart_crumb'] ); ?>,
				step1: <?php echo wp_json_encode( $dict['step_1_title'] ); ?>,
				step2_del: <?php echo wp_json_encode( $dict['step_2_delivery'] ); ?>,
				step2_pay: <?php echo wp_json_encode( $dict['step_2_payment'] ); ?>,
				step3_pay: <?php echo wp_json_encode( $dict['step_3_payment'] ); ?>,
				orderSummary: <?php echo wp_json_encode( $dict['order_summary'] ); ?>,
				showSummary: <?php echo wp_json_encode( $dict['show_summary'] ); ?>,
				hideSummary: <?php echo wp_json_encode( $dict['hide_summary'] ); ?>,
				couponPlaceholder: <?php echo wp_json_encode( $dict['coupon_placeholder'] ); ?>,
				applyCoupon: <?php echo wp_json_encode( $dict['apply_coupon'] ); ?>,
				deliveringTo: <?php echo wp_json_encode( $dict['delivering_to'] ); ?>,
				detailsEntered: <?php echo wp_json_encode( $dict['details_entered'] ); ?>,
				nextBtn: <?php echo wp_json_encode( $next_lbl ); ?>,
				backBtn: <?php echo wp_json_encode( $back_lbl ); ?>
			};

			function getPaymentBrandHtml(idAttr, labelText){
				var s = ((idAttr || '') + ' ' + (labelText || '')).toLowerCase();
				var visa = '<span class="wsp-pm-pill wsp-pm-visa" title="VISA"><svg viewBox="0 0 42 26" width="38" height="24" aria-hidden="true"><rect width="42" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="21" y="17" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10.5" fill="#1A1F71" letter-spacing="0.5">VISA</text></svg></span>';
				var mc   = '<span class="wsp-pm-pill wsp-pm-mc" title="Mastercard"><svg viewBox="0 0 42 26" width="38" height="24" aria-hidden="true"><rect width="42" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><circle cx="16.5" cy="13" r="6.5" fill="#EB001B"/><circle cx="25.5" cy="13" r="6.5" fill="#F79E1B" fill-opacity="0.92"/></svg></span>';
				var pp   = '<span class="wsp-pm-pill wsp-pm-pp" title="PayPal"><svg viewBox="0 0 64 26" width="58" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10.5" fill="#003087">Pay<tspan fill="#0079C1">Pal</tspan></text></svg></span>';
				var klar = '<span class="wsp-pm-pill wsp-pm-klarna" title="Klarna"><svg viewBox="0 0 56 26" width="52" height="24" aria-hidden="true"><rect width="56" height="26" rx="4" fill="#FFB3C7"/><text x="28" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10.5" fill="#0A0B09">Klarna.</text></svg></span>';
				var apay = '<span class="wsp-pm-pill wsp-pm-apple" title="Apple Pay"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#111111"/><text x="27" y="16.5" text-anchor="middle" font-family="-apple-system,Arial,sans-serif" font-weight="700" font-size="10" fill="#ffffff">Pay</text></svg></span>';
				var gpay = '<span class="wsp-pm-pill wsp-pm-gpay" title="Google Pay"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#fff" stroke="#E2DDD4"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="700" font-size="10" fill="#3C4043"><tspan fill="#4285F4">G</tspan> Pay</text></svg></span>';
				var sepa = '<span class="wsp-pm-pill wsp-pm-sepa" title="SEPA"><svg viewBox="0 0 48 26" width="44" height="24" aria-hidden="true"><rect width="48" height="26" rx="4" fill="#003399"/><text x="24" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#FFCC00" letter-spacing="0.5">SEPA</text></svg></span>';
				var idl  = '<span class="wsp-pm-pill wsp-pm-ideal" title="iDEAL"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#CC0066"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10" fill="#ffffff">iDEAL</text></svg></span>';
				var sat  = '<span class="wsp-pm-pill wsp-pm-satispay" title="Satispay"><svg viewBox="0 0 60 26" width="56" height="24" aria-hidden="true"><rect width="60" height="26" rx="4" fill="#FF3E41"/><text x="30" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">satispay</text></svg></span>';
				var sof  = '<span class="wsp-pm-pill wsp-pm-sofort" title="Sofort"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#EF6C00"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#ffffff">SOFORT</text></svg></span>';
				var giro = '<span class="wsp-pm-pill wsp-pm-giropay" title="giropay"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#003087"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#ffffff">giropay</text></svg></span>';
				var bcon = '<span class="wsp-pm-pill wsp-pm-bancontact" title="Bancontact"><svg viewBox="0 0 64 26" width="60" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#005498"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="8.5" fill="#FFD400">Bancontact</text></svg></span>';
				var eps  = '<span class="wsp-pm-pill wsp-pm-eps" title="EPS"><svg viewBox="0 0 46 26" width="42" height="24" aria-hidden="true"><rect width="46" height="26" rx="4" fill="#C8102E"/><text x="23" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="10" fill="#ffffff">eps</text></svg></span>';
				var twi  = '<span class="wsp-pm-pill wsp-pm-twint" title="TWINT"><svg viewBox="0 0 54 26" width="50" height="24" aria-hidden="true"><rect width="54" height="26" rx="4" fill="#111111"/><text x="27" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">TWINT</text></svg></span>';
				var kbc  = '<span class="wsp-pm-pill wsp-pm-kbc" title="KBC / CBC"><svg viewBox="0 0 64 26" width="60" height="24" aria-hidden="true"><rect width="64" height="26" rx="4" fill="#003366"/><text x="32" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#00AEEF">KBC<tspan fill="#ffffff">/CBC</tspan></text></svg></span>';
				var belf = '<span class="wsp-pm-pill wsp-pm-belfius" title="Belfius"><svg viewBox="0 0 58 26" width="54" height="24" aria-hidden="true"><rect width="58" height="26" rx="4" fill="#C4122F"/><text x="29" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9.5" fill="#ffffff">Belfius</text></svg></span>';
				var p24  = '<span class="wsp-pm-pill wsp-pm-p24" title="Przelewy24"><svg viewBox="0 0 46 26" width="42" height="24" aria-hidden="true"><rect width="46" height="26" rx="4" fill="#D4213D"/><text x="23" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10" fill="#ffffff">P24</text></svg></span>';
				var blik = '<span class="wsp-pm-pill wsp-pm-blik" title="BLIK"><svg viewBox="0 0 48 26" width="44" height="24" aria-hidden="true"><rect width="48" height="26" rx="4" fill="#111111"/><text x="24" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="900" font-size="10" fill="#ffffff">blik</text></svg></span>';
				var amzn = '<span class="wsp-pm-pill wsp-pm-amazon" title="Amazon Pay"><svg viewBox="0 0 68 26" width="62" height="24" aria-hidden="true"><rect width="68" height="26" rx="4" fill="#FF9900"/><text x="34" y="16.5" text-anchor="middle" font-family="Arial,sans-serif" font-weight="800" font-size="9" fill="#111111">amazon pay</text></svg></span>';
				var bank = '<span class="wsp-pm-pill wsp-pm-bank" title="Bank"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#FAF8F4" stroke="#DCD3C1"/><path d="M9 11l9-5 9 5H9zm2 2h3v6h-3v-6zm5.5 0h3v6h-3v-6zm5.5 0h3v6h-3v-6zM8 20h20v1.5H8V20z" fill="#8C6D3B"/></svg></span>';
				var cod  = '<span class="wsp-pm-pill wsp-pm-cod" title="COD"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#F0FDF4" stroke="#BBF7D0"/><rect x="8" y="8" width="20" height="10" rx="2" fill="none" stroke="#15803D" stroke-width="1.5"/><circle cx="18" cy="13" r="2.5" fill="#15803D"/></svg></span>';
				var sec  = '<span class="wsp-pm-pill wsp-pm-sec" title="Secure"><svg viewBox="0 0 36 26" width="34" height="24" aria-hidden="true"><rect width="36" height="26" rx="4" fill="#FAF8F4" stroke="#E2DDD4"/><path d="M18 6l7 3v4.5c0 4.2-3 7.8-7 8.8-4-1-7-4.6-7-8.8V9l7-3z" fill="none" stroke="#B8965A" stroke-width="1.6"/><path d="M15 13l2 2 4-4" fill="none" stroke="#1C1917" stroke-width="1.6" stroke-linecap="round"/></svg></span>';

				// Match specific European/wallet methods BEFORE generic 'stripe' or 'woocommerce_payments'.
				if (/paypal|ppcp|ppec/.test(s)) return pp;
				if (/klarna|ratenkauf|rechnung/.test(s)) return klar;
				if (/amazon/.test(s)) return amzn;
				if (/satispay/.test(s)) return sat;
				if (/ideal|wero/.test(s)) return idl;
				if (/sofort/.test(s)) return sof;
				if (/giropay/.test(s)) return giro;
				if (/bancontact/.test(s)) return bcon;
				if (/\bkbc\b|\bcbc\b|_kbc|_cbc/.test(s)) return kbc;
				if (/belfius/.test(s)) return belf;
				if (/przelewy|p24/.test(s)) return p24;
				if (/blik/.test(s)) return blik;
				if (/\beps\b|_eps/.test(s)) return eps;
				if (/twint/.test(s)) return twi;
				if (/apple/.test(s)) return apay + visa + mc;
				if (/google|gpay/.test(s)) return gpay;
				if (/sepa|lastschrift|direct.?debit|pay.?by.?bank/.test(s)) return bank + sepa;
				if (/bacs|vorkasse|überweisung|ueberweisung|bank/.test(s)) return bank + sepa;
				if (/cod|nachnahme|barzahlung|cash/.test(s)) return cod;
				if (/stripe|kreditkarte|debit|card|visa|mastercard|woocommerce_payments|mollie|payone/.test(s)) return visa + mc;
				return sec;
			}

			function injectPaymentMethodIcons(shell){
				var root = shell || document;
				root.querySelectorAll('li.wc_payment_method').forEach(function(li){
					var lbl = li.querySelector('label');
					if (!lbl) return;
					var validImg = false;
					lbl.querySelectorAll('img').forEach(function(img){
						if (img.complete && img.naturalWidth > 0 && img.style.display !== 'none') {
							validImg = true;
						}
					});
					var existingIcons = lbl.querySelector('.wsp-co-pm-icons');
					if (validImg) {
						if (existingIcons) existingIcons.style.display = 'none';
						return;
					}
					var inp = li.querySelector('input.input-radio');
					var gwId = (inp && inp.value) || li.className || '';
					var badges = getPaymentBrandHtml(gwId, lbl.textContent || '');
					if (!existingIcons) {
						if (badges) {
							var wrap = document.createElement('span');
							wrap.className = 'wsp-co-pm-icons';
							wrap.innerHTML = badges;
							lbl.appendChild(wrap);
						}
					} else {
						if (badges && existingIcons.getAttribute('data-wsp-pm') === 'server') {
							existingIcons.innerHTML = badges;
							existingIcons.setAttribute('data-wsp-pm', 'synced');
						}
						existingIcons.style.display = '';
					}
				});
			}

			function healPaymentIcons(){
				if (FIX_IMGS) {
					var sel = '.wc_payment_methods img, .wc-block-components-payment-method-icons img, .payment_methods img';
					document.querySelectorAll(sel).forEach(function(img){
						var hide = function(){
							img.style.display = 'none';
							injectPaymentMethodIcons(img.closest('.wsp-co-shell'));
						};
						if (!img.dataset.wspHealed) {
							img.dataset.wspHealed = '1';
							img.addEventListener('error', hide);
						}
						if (img.complete && img.naturalWidth === 0) {
							hide();
						}
					});
				}
				document.querySelectorAll('.wsp-co-shell').forEach(injectPaymentMethodIcons);
			}

			function getShellMode(shell){
				return (shell && shell.getAttribute('data-co-mode')) || GLOBAL_MODE;
			}

			function syncResponsiveState(shell){
				if (!shell) return;
				var w = shell.clientWidth || shell.getBoundingClientRect().width || window.innerWidth || 1200;
				shell.classList.toggle('is-narrow', w > 0 && w < 860);
				shell.classList.toggle('is-xs', w > 0 && w < 540);
			}

			function ensureCheckoutWCSummary(shell){
				if (!shell) return;
				var form = shell.querySelector('form.woocommerce-checkout');
				var orderReview = shell.querySelector('#order_review');
				var revTable = orderReview ? orderReview.querySelector('table.woocommerce-checkout-review-order-table') : null;
				if (!form || !orderReview || !revTable) return;

				// 0. Ensure an independent 2-column (.wsp-cwc-grid -> .wsp-cwc-main-col + .wsp-cwc-aside-col) structure
				//    so #payment always sits directly below .wsp-co-recap in Column 1 regardless of Order Summary height.
				var grid = form.querySelector('.wsp-cwc-grid');
				if (!grid) {
					grid = document.createElement('div');
					grid.className = 'wsp-cwc-grid';
					var mainCol = document.createElement('div');
					mainCol.className = 'wsp-cwc-main-col';
					var asideCol = document.createElement('aside');
					asideCol.className = 'wsp-cwc-aside-col';
					grid.appendChild(mainCol);
					grid.appendChild(asideCol);
					form.appendChild(grid);

					var custEl0 = form.querySelector('#customer_details');
					if (custEl0) mainCol.appendChild(custEl0);
					var recapEl0 = form.querySelector('[data-wsp-co-recap]');
					if (recapEl0) mainCol.appendChild(recapEl0);
					var payWrap0 = document.createElement('div');
					payWrap0.className = 'wsp-cwc-payment-wrap';
					mainCol.appendChild(payWrap0);
					var payEl0 = form.querySelector('#payment');
					if (payEl0) payWrap0.appendChild(payEl0);
					asideCol.appendChild(orderReview);
				}

				// Keep #payment inside left-column .wsp-cwc-payment-wrap even if an AJAX plugin replaces #order_review wholesale.
				var mainColCur = grid.querySelector('.wsp-cwc-main-col');
				var payWrapCur = grid.querySelector('.wsp-cwc-payment-wrap');
				var payCur = form.querySelector('#payment');
				if (mainColCur && payCur) {
					if (!payWrapCur) {
						payWrapCur = document.createElement('div');
						payWrapCur.className = 'wsp-cwc-payment-wrap';
						mainColCur.appendChild(payWrapCur);
					}
					if (!payWrapCur.contains(payCur)) {
						payWrapCur.appendChild(payCur);
					}
				}
				var recapCur = form.querySelector('[data-wsp-co-recap]');
				if (mainColCur && recapCur && !mainColCur.contains(recapCur)) {
					mainColCur.insertBefore(recapCur, payWrapCur || null);
				}

				// 1. Unwrap any accidental nested .wsp-cwc-summary-card or duplicate headers/coupon boxes.
				var allCards = Array.prototype.slice.call(form.querySelectorAll('.wsp-cwc-summary-card'));
				if (allCards.length > 1) {
					allCards.slice(1).forEach(function(extra){
						while (extra.firstChild) {
							extra.parentNode.insertBefore(extra.firstChild, extra);
						}
						extra.remove();
					});
				}
				var allHeads = Array.prototype.slice.call(form.querySelectorAll('.wsp-cwc-summary-head'));
				allHeads.slice(1).forEach(function(h){ h.remove(); });
				var allCpns = Array.prototype.slice.call(form.querySelectorAll('.wsp-cwc-coupon-box'));
				allCpns.slice(1).forEach(function(c){ c.remove(); });

				var card = form.querySelector('.wsp-cwc-summary-card');
				if (!card) {
					orderReview.classList.add('wsp-cwc-summary-card');
					card = orderReview;
				} else if (!card.contains(revTable)) {
					card.insertBefore(revTable, card.querySelector('.wsp-cwc-coupon-box') || null);
				}

				if (!card.querySelector('.wsp-cwc-summary-head')) {
					var headEl = document.createElement('div');
					headEl.className = 'wsp-cwc-summary-head';
					headEl.innerHTML = '<span class="wsp-cwc-summary-title">' + UI_TEXT.orderSummary + '</span>' +
						'<span class="wsp-cwc-summary-total" data-wsp-cwc-total></span>';
					card.insertBefore(headEl, card.firstChild);
				}

				// 2. Sync clean primary order total (excluding verbose tax bracket suffix) into header & mobile accordion bar.
				var wcAmountEl = revTable.querySelector('tr.order-total td .woocommerce-Price-amount, tr.order-total td .amount');
				var wcTotalCell = revTable.querySelector('tr.order-total td');
				var totalTxt = wcAmountEl
					? String(wcAmountEl.textContent || '').replace(/\s+/g, ' ').trim()
					: (wcTotalCell ? String(wcTotalCell.textContent || '').replace(/\s+/g, ' ').trim() : '');
				var headTot = card.querySelector('[data-wsp-cwc-total]');
				if (headTot) headTot.textContent = totalTxt;

				var mobToggle = shell.querySelector('[data-wsp-cwc-accordion]');
				if (!mobToggle) {
					mobToggle = document.createElement('button');
					mobToggle.type = 'button';
					mobToggle.className = 'wsp-cwc-mob-accordion';
					mobToggle.setAttribute('data-wsp-cwc-accordion', '1');
					mobToggle.setAttribute('aria-expanded', 'false');
					mobToggle.innerHTML =
						'<span class="wsp-cwc-mob-left">' +
							'<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>' +
							'<span data-wsp-cwc-acc-lbl>' + UI_TEXT.showSummary + '</span>' +
							'<span class="wsp-cwc-mob-chev">▾</span>' +
						'</span>' +
						'<strong class="wsp-cwc-mob-price" data-wsp-cwc-mob-total></strong>';
					form.insertBefore(mobToggle, form.firstChild);
				}
				var mobTot = mobToggle.querySelector('[data-wsp-cwc-mob-total]');
				if (mobTot) mobTot.textContent = totalTxt;

				// 3. Embedded CheckoutWC coupon box inside right summary sidebar (strictly max 1).
				if (SHOW_COUPON && !card.querySelector('.wsp-cwc-coupon-box')) {
					var wcCoupon = document.querySelector('form.checkout_coupon');
					if (wcCoupon) {
						shell.classList.add('wsp-cwc-has-coupon');
						var cpnBox = document.createElement('div');
						cpnBox.className = 'wsp-cwc-coupon-box';
						cpnBox.innerHTML =
							'<div class="wsp-cwc-coupon-row">' +
								'<input type="text" class="wsp-cwc-coupon-input" placeholder="' + UI_TEXT.couponPlaceholder.replace(/"/g, '&quot;') + '" autocomplete="off" />' +
								'<button type="button" class="wsp-cwc-coupon-btn">' + UI_TEXT.applyCoupon + '</button>' +
							'</div>';
						card.appendChild(cpnBox);
					}
				}
			}

			function syncThemeGridAdapters(shell){
				var form = shell.querySelector('form.woocommerce-checkout');
				if (!form) return;
				if (!form.querySelector('input[name="wsp_co_shell"]')) {
					var mk = document.createElement('input');
					mk.type = 'hidden';
					mk.name = 'wsp_co_shell';
					mk.value = '1';
					form.appendChild(mk);
				}
				syncResponsiveState(shell);
				if (!shell.dataset.wspCoRo && typeof ResizeObserver !== 'undefined') {
					shell.dataset.wspCoRo = '1';
					try {
						var ro = new ResizeObserver(function(){ syncResponsiveState(shell); });
						ro.observe(shell);
					} catch (e) {}
				}
				var wmRow = null;
				for (var i = 0; i < form.children.length; i++) {
					var ch = form.children[i];
					if (ch.classList && ch.classList.contains('row') && ch.querySelector('#customer_details') && ch.querySelector('#order_review')) {
						wmRow = ch;
						break;
					}
				}
				if (wmRow) {
					shell.classList.remove('wsp-co-no-wm-row');
					shell.classList.add('wsp-co-has-wm-row');
					var cust = wmRow.querySelector('#customer_details');
					var rev  = wmRow.querySelector('#order_review');
					if (cust) {
						var custCol = cust.closest('.row > *');
						if (custCol && custCol.parentElement === wmRow) custCol.classList.add('wsp-co-cust-col');
					}
					if (rev) {
						var revCol = rev.closest('.row > *');
						if (revCol && revCol.parentElement === wmRow) revCol.classList.add('wsp-co-rev-col');
					}
					if (wmRow.querySelector('.checkout-order-review')) {
						shell.classList.add('wsp-co-has-wm-rev');
					}
				} else {
					shell.classList.remove('wsp-co-has-wm-row');
					shell.classList.add('wsp-co-no-wm-row');
					if (form.querySelector('.checkout-order-review')) {
						shell.classList.add('wsp-co-has-wm-rev');
					}
				}
				// Ensure the server-rendered Next Step button sits INSIDE #customer_details (bottom of Column 1, never floating into Column 2 or top of mobile).
				var custEl = shell.querySelector('#customer_details');
				var nextBtns = Array.prototype.slice.call(shell.querySelectorAll('[data-wsp-co-next]'));
				if (custEl && nextBtns.length) {
					if (!custEl.contains(nextBtns[0])) {
						custEl.appendChild(nextBtns[0]);
					}
					nextBtns.slice(1).forEach(function(dup){ dup.remove(); });
				}
				ensureCheckoutWCSummary(shell);
				cleanDuplicateOrderTableMarkup(shell);
				syncPaymentMethodCards(shell);
				injectPaymentMethodIcons(shell);
				syncHiddenAddressGrid(shell);
				shell.setAttribute('dir', IS_RTL ? 'rtl' : 'ltr');
				shell.classList.toggle('is-rtl', IS_RTL);
			}

			function syncHiddenAddressGrid(shell){
				if (!shell) return;
				var wrap = shell.querySelector('#customer_details .woocommerce-billing-fields__field-wrapper');
				if (!wrap) return;
				// Clear previous dynamic span override first.
				wrap.querySelectorAll('.form-row.wsp-co-span-full').forEach(function(r){ r.classList.remove('wsp-co-span-full'); });
				var stateRow   = wrap.querySelector('#billing_state_field');
				var countryRow = wrap.querySelector('#billing_country_field');
				var stateHidden = !stateRow || stateRow.style.display === 'none' || window.getComputedStyle(stateRow).display === 'none' || stateRow.classList.contains('hidden');
				if (countryRow && stateHidden) {
					countryRow.classList.add('wsp-co-span-full');
				}
				// Guarantee that any single orphan half-width row at the end of a visible sequence spans full width cleanly.
				var halfToggle = 0;
				var lastHalf = null;
				Array.prototype.slice.call(wrap.children).forEach(function(row){
					if (!row.classList || !row.classList.contains('form-row')) return;
					if (row.style.display === 'none' || window.getComputedStyle(row).display === 'none') return;
					if (row.classList.contains('wsp-co-span-full') || row.classList.contains('form-row-wide')) {
						if (lastHalf && halfToggle === 1) lastHalf.classList.add('wsp-co-span-full');
						halfToggle = 0;
						lastHalf = null;
					} else if (row.classList.contains('form-row-first') || row.classList.contains('form-row-last')) {
						halfToggle = halfToggle === 0 ? 1 : 0;
						lastHalf = halfToggle === 1 ? row : null;
					}
				});
				if (lastHalf && halfToggle === 1) {
					lastHalf.classList.add('wsp-co-span-full');
				}
			}

			function cleanDuplicateOrderTableMarkup(shell){
				if (!shell) return;
				var table = shell.querySelector('table.woocommerce-checkout-review-order-table');
				if (!table) return;
				table.querySelectorAll('tbody tr.cart_item, tbody tr').forEach(function(tr){
					var sumRow = tr.querySelector('.wsp-co-sum-row');
					if (!sumRow) return;
					var sumCell = sumRow.closest('td, th');
					var totCell = tr.querySelector('td.product-total') || tr.lastElementChild;
					// Remove extra theme/plugin columns (e.g. Germanized/WoodMart product-remove or product-thumbnail <td>s)
					Array.prototype.slice.call(tr.children).forEach(function(cell){
						if (cell !== sumCell && cell !== totCell) {
							cell.remove();
						}
					});
					// Remove duplicate remove links, extra thumbnail wrappers, and duplicate "× 1" qty labels inside the entire row
					tr.querySelectorAll('.wd-checkout-remove-btn, .wd-checkout-prod-img, a.remove, .product-quantity').forEach(function(el){
						if (!el.closest('.wsp-co-qty-stepper') && !el.closest('.wsp-co-sum-thumb')) {
							el.remove();
						}
					});
					tr.querySelectorAll('.quantity').forEach(function(el){
						if (!el.closest('.wsp-co-qty-stepper')) el.remove();
					});
					// Keep strictly ONE product thumbnail image (.wsp-co-primary-thumb inside .wsp-co-sum-thumb)
					var imgs = Array.prototype.slice.call(tr.querySelectorAll('img'));
					var kept = false;
					imgs.forEach(function(img){
						if (!kept && img.closest('.wsp-co-sum-thumb')) {
							kept = true;
						} else {
							img.remove();
						}
					});
					var titleEl = tr.querySelector('.wsp-co-sum-title');
					if (titleEl && titleEl.firstChild && titleEl.firstChild.nodeType === 3) {
						titleEl.firstChild.nodeValue = String(titleEl.firstChild.nodeValue || '').replace(/^\s*×\s*/, '');
					}
				});
			}

			function syncPaymentMethodCards(shell){
				if (!shell) return;
				shell.querySelectorAll('li.wc_payment_method').forEach(function(li){
					var inp = li.querySelector('input.input-radio');
					li.classList.toggle('is-selected', !!(inp && inp.checked));
					var box = li.querySelector('.payment_box');
					if (box) {
						var hasInput = !!box.querySelector('input, select, textarea, button, iframe, a');
						var hasTxt = (box.textContent || '').replace(/\s+/g, '').length > 0;
						box.classList.toggle('is-empty-box', !hasInput && !hasTxt);
					}
				});
			}

			function validateStep(stepEl){
				if (!stepEl) return true;
				var firstInvalid = null;
				stepEl.querySelectorAll('.validate-required input, .validate-required select, .validate-required textarea, [required]').forEach(function(inp){
					if (!inp.offsetParent || inp.disabled) return;
					var val = String(inp.value || '').trim();
					var ok = inp.type === 'checkbox' ? inp.checked : (val !== '');
					if (ok && inp.type === 'email' && val.indexOf('@') === -1) ok = false;
					var row = inp.closest('.form-row');
					if (row) row.classList.toggle('woocommerce-invalid', !ok);
					if (!ok && !firstInvalid) firstInvalid = inp;
				});
				if (firstInvalid) {
					firstInvalid.focus({ preventScroll: false });
					firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
					return false;
				}
				return true;
			}

			function syncGuestRecap(shell){
				var recap = shell.querySelector('[data-wsp-co-recap]');
				if (!recap) return;
				var g = function(id){
					var el = shell.querySelector('#' + id);
					return el ? String(el.value || '').trim() : '';
				};
				var name = (g('billing_first_name') + ' ' + g('billing_last_name')).trim();
				var addr = [g('billing_address_1'), g('billing_postcode'), g('billing_city')].filter(Boolean).join(', ');
				var email = g('billing_email');
				var parts = [name, addr, email].filter(Boolean);
				var txtEl = recap.querySelector('[data-wsp-co-recap-text]');
				if (txtEl) txtEl.textContent = parts.length ? parts.join(' · ') : UI_TEXT.detailsEntered;
			}

			function setStep(shell, stepNum){
				var sMode   = getShellMode(shell);
				var maxStep = (sMode === 'step_3_luxury') ? 3 : 2;
				var target  = Math.max(1, Math.min(maxStep, parseInt(stepNum, 10) || 1));
				shell.setAttribute('data-active-step', String(target));
				shell.querySelectorAll('[data-co-step]').forEach(function(b){
					var n = parseInt(b.getAttribute('data-co-step') || '1', 10);
					var isDone = n < target;
					b.classList.toggle('is-active', n === target);
					b.classList.toggle('is-done', isDone);
					var numEl = b.querySelector('.wsp-co-step-num');
					if (numEl) {
						if (!numEl.dataset.stepNum) numEl.dataset.stepNum = numEl.textContent || String(n);
						if (isDone) {
							numEl.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
						} else {
							numEl.textContent = numEl.dataset.stepNum;
						}
					}
				});
				syncGuestRecap(shell);
				if (window.jQuery && target === maxStep) {
					window.jQuery(document.body).trigger('update_checkout');
				}
			}

			function initShellSteps(){
				var shells = document.querySelectorAll('.wsp-co-shell');
				// Only auto-wrap standard checkout forms when NOT inside a user's custom Elementor checkout template.
				if (!shells.length && !IS_EL_USER && GLOBAL_MODE !== 'standard') {
					var wcForm = document.querySelector('form.checkout.woocommerce-checkout');
					if (wcForm && !wcForm.closest('.wsp-co-shell')) {
						var wrap = document.createElement('div');
						wrap.className = 'wsp-co-shell wsp-co-mode-' + GLOBAL_MODE + ' wsp-co-preset-<?php echo esc_js( sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) ) ); ?>';
						wrap.setAttribute('data-co-mode', GLOBAL_MODE);
						wrap.setAttribute('data-active-step', '1');
						wcForm.parentNode.insertBefore(wrap, wcForm);
						wrap.appendChild(wcForm);
						shells = document.querySelectorAll('.wsp-co-shell');
					}
				}
				shells.forEach(function(shell){
					syncThemeGridAdapters(shell);
					if (shell.dataset.wspCoInit) return;
					shell.dataset.wspCoInit = '1';
					var sMode = getShellMode(shell);
					if (sMode !== 'step_2_express' && sMode !== 'step_3_luxury') return;
					var form = shell.querySelector('form.woocommerce-checkout');
					var cust = shell.querySelector('#customer_details');
					if (!form || !cust) return;

					// Inject CheckoutWC-style minimal Breadcrumbs bar if absent.
					if (!shell.querySelector('[data-wsp-co-steps]')) {
						var sepChar = IS_RTL ? '‹' : '›';
						var sepHtml = '<span class="wsp-co-crumb-sep" aria-hidden="true">' + sepChar + '</span>';
						var stepsHtml = '<nav class="wsp-co-steps-bar" data-wsp-co-steps aria-label="Checkout steps">';
						stepsHtml += '<a class="wsp-co-step-crumb wsp-co-crumb-link" href="' + CART_URL.replace(/"/g, '&quot;') + '">' + UI_TEXT.cartCrumb + '</a>' + sepHtml;
						stepsHtml += '<button type="button" class="wsp-co-step-pill is-active" data-co-step="1"><span class="wsp-co-step-num">1</span><span>' + UI_TEXT.step1 + '</span></button>';
						if (sMode === 'step_3_luxury') {
							stepsHtml += sepHtml + '<button type="button" class="wsp-co-step-pill" data-co-step="2"><span class="wsp-co-step-num">2</span><span>' + UI_TEXT.step2_del + '</span></button>';
							stepsHtml += sepHtml + '<button type="button" class="wsp-co-step-pill" data-co-step="3"><span class="wsp-co-step-num">3</span><span>' + UI_TEXT.step3_pay + '</span></button>';
						} else {
							stepsHtml += sepHtml + '<button type="button" class="wsp-co-step-pill" data-co-step="2"><span class="wsp-co-step-num">2</span><span>' + UI_TEXT.step2_pay + '</span></button>';
						}
						stepsHtml += '</nav>';
						form.insertAdjacentHTML('beforebegin', stepsHtml);
					}

					// Inject Continue button inside customer details (only if not already server-rendered).
					if (!shell.querySelector('[data-wsp-co-next]')) {
						var nextBtn = document.createElement('button');
						nextBtn.type = 'button';
						nextBtn.className = 'wsp-co-next-btn';
						nextBtn.setAttribute('data-wsp-co-next', '2');
						nextBtn.textContent = IS_RTL ? ('← ' + UI_TEXT.nextBtn) : (UI_TEXT.nextBtn + ' →');
						cust.appendChild(nextBtn);
					}

					// Inject compact Recap Bar inside form before #order_review (rendered in Column 1 on Payment step).
					var orderReview = shell.querySelector('#order_review');
					if (orderReview && !shell.querySelector('[data-wsp-co-recap]')) {
						var recapHtml = '<div class="wsp-co-recap" data-wsp-co-recap>' +
							'<div class="wsp-co-recap-info"><small>' + UI_TEXT.deliveringTo + '</small><span data-wsp-co-recap-text></span></div>' +
							'<button type="button" class="wsp-co-prev-btn" data-wsp-co-back="1">' + UI_TEXT.backBtn + '</button>' +
						'</div>';
						orderReview.insertAdjacentHTML('beforebegin', recapHtml);
					}

					form.addEventListener('input', function(){ syncGuestRecap(shell); });
					form.addEventListener('change', function(){ syncGuestRecap(shell); });
					var initialStep = shell.getAttribute('data-active-step') || 1;
					try {
						var qs = new URLSearchParams(window.location.search || '');
						var reqStep = parseInt(qs.get('wsp_step') || '0', 10);
						if (reqStep >= 2 && validateStep(cust)) {
							initialStep = (sMode === 'step_3_luxury') ? 3 : 2;
						}
					} catch (e) {}
					setStep(shell, initialStep);
				});
			}

			document.addEventListener('click', function(ev){
				var t = ev.target && ev.target.closest ? ev.target : null;
				if (!t) return;

				var accBtn = t.closest('[data-wsp-cwc-accordion]');
				if (accBtn) {
					var aShell = accBtn.closest('.wsp-co-shell');
					if (aShell) {
						var isOpen = aShell.classList.toggle('is-mob-summary-open');
						accBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
						var lblEl = accBtn.querySelector('[data-wsp-cwc-acc-lbl]');
						if (lblEl) lblEl.textContent = isOpen ? UI_TEXT.hideSummary : UI_TEXT.showSummary;
					}
					return;
				}

				var cpnBtn = t.closest('.wsp-cwc-coupon-btn');
				if (cpnBtn) {
					var box = cpnBtn.closest('.wsp-cwc-coupon-box');
					var cpnInp = box ? box.querySelector('.wsp-cwc-coupon-input') : null;
					var code = cpnInp ? String(cpnInp.value || '').trim() : '';
					if (!code) {
						if (cpnInp) cpnInp.focus();
						return;
					}
					var wcFormCpn = document.querySelector('form.checkout_coupon');
					if (wcFormCpn) {
						var wcCodeInp = wcFormCpn.querySelector('input[name="coupon_code"]');
						if (wcCodeInp) wcCodeInp.value = code;
						if (window.jQuery) {
							window.jQuery(wcFormCpn).trigger('submit');
						} else {
							wcFormCpn.submit();
						}
						if (cpnInp) cpnInp.value = '';
					}
					return;
				}

				var stepBtn = t.closest('[data-co-step]');
				if (stepBtn) {
					var shell = stepBtn.closest('.wsp-co-shell');
					var req = parseInt(stepBtn.getAttribute('data-co-step') || '1', 10);
					var cur = parseInt((shell && shell.getAttribute('data-active-step')) || '1', 10);
					if (shell && (req <= cur || validateStep(shell.querySelector('#customer_details')))) {
						setStep(shell, req);
					}
					return;
				}

				var nextBtn = t.closest('[data-wsp-co-next]');
				if (nextBtn) {
					var sh = nextBtn.closest('.wsp-co-shell');
					if (sh && validateStep(sh.querySelector('#customer_details'))) {
						var curStep = parseInt(sh.getAttribute('data-active-step') || '1', 10);
						setStep(sh, curStep + 1);
						sh.scrollIntoView({ behavior: 'smooth', block: 'start' });
					}
					return;
				}

				var backBtn = t.closest('[data-wsp-co-back]');
				if (backBtn) {
					var sh2 = backBtn.closest('.wsp-co-shell');
					if (sh2) setStep(sh2, 1);
					return;
				}

				var remBtn = t.closest('.wsp-co-remove-btn');
				if (remBtn) {
					var cartKey = remBtn.getAttribute('data-cart-key') || '';
					if (!cartKey) return;
					remBtn.disabled = true;
					var rowEl = remBtn.closest('tr.cart_item');
					if (rowEl) rowEl.style.opacity = '0.48';
					var rfd = new FormData();
					rfd.append('action', '<?php echo esc_js( self::AJAX_QTY_UPDATE ); ?>');
					rfd.append('nonce', NONCE);
					rfd.append('cart_key', cartKey);
					rfd.append('remove', '1');
					fetch(AJAX_URL, { method:'POST', body:rfd, credentials:'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							remBtn.disabled = false;
							if (res && res.success) {
								if (res.data && res.data.empty) { window.location.reload(); return; }
								if (window.jQuery) window.jQuery(document.body).trigger('update_checkout');
							} else if (rowEl) {
								rowEl.style.opacity = '';
							}
						})
						.catch(function(){
							remBtn.disabled = false;
							if (rowEl) rowEl.style.opacity = '';
						});
					return;
				}

				var qtyBtn = t.closest('.wsp-co-qty-btn');
				if (qtyBtn) {
					var stepper = qtyBtn.closest('.wsp-co-qty-stepper');
					if (!stepper) return;
					qtyBtn.disabled = true;
					var fd = new FormData();
					fd.append('action', '<?php echo esc_js( self::AJAX_QTY_UPDATE ); ?>');
					fd.append('nonce', NONCE);
					fd.append('cart_key', stepper.getAttribute('data-cart-key') || '');
					fd.append('delta', qtyBtn.getAttribute('data-delta') || '0');
					fetch(AJAX_URL, { method:'POST', body:fd, credentials:'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							qtyBtn.disabled = false;
							if (res && res.success) {
								if (res.data && res.data.empty) { window.location.reload(); return; }
								if (window.jQuery) window.jQuery(document.body).trigger('update_checkout');
							}
						})
						.catch(function(){ qtyBtn.disabled = false; });
				}
			});

			// Order Bump Checkbox & Payment Method Card Selection Handler.
			document.addEventListener('change', function(ev){
				var payRadio = ev.target && ev.target.closest ? ev.target.closest('li.wc_payment_method input.input-radio') : null;
				if (payRadio) {
					var pShell = payRadio.closest('.wsp-co-shell');
					if (pShell) syncPaymentMethodCards(pShell);
				}
				var cb = ev.target && ev.target.closest ? ev.target.closest('.wsp-ob-check') : null;
				if (!cb) return;
				var card = cb.closest('[data-wsp-order-bump]');
				if (!card) return;
				cb.disabled = true;
				var fd = new FormData();
				fd.append('action', '<?php echo esc_js( self::AJAX_ORDER_BUMP ); ?>');
				fd.append('nonce', NONCE);
				fd.append('product_id', card.getAttribute('data-product-id') || '0');
				fd.append('checked', cb.checked ? '1' : '0');
				fetch(AJAX_URL, { method:'POST', body:fd, credentials:'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){
						cb.disabled = false;
						if (res && res.success) {
							card.classList.toggle('is-added', !!cb.checked);
							if (window.jQuery) window.jQuery(document.body).trigger('update_checkout');
						}
					})
					.catch(function(){ cb.disabled = false; });
			});

			// Coupon toggle pill inside Checkout summary & legal link UX guard inside checkbox labels.
			document.addEventListener('click', function(ev){
				var legalLink = ev.target && ev.target.closest ? ev.target.closest('.wsp-co-privacy-row a, .woocommerce-terms-and-conditions-wrapper a') : null;
				if (legalLink) {
					ev.stopPropagation();
					return;
				}
				var ct = ev.target && ev.target.closest ? ev.target.closest('.wsp-co-coupon-toggle-btn') : null;
				if (!ct) return;
				var wcToggle = document.querySelector('.woocommerce-form-coupon-toggle .showcoupon, a.showcoupon');
				if (wcToggle) wcToggle.click();
			});

			document.addEventListener('change', function(ev){
				var privCb = ev.target && ev.target.closest ? ev.target.closest('#wsp_privacy_accepted') : null;
				if (privCb) {
					var pRow = privCb.closest('.form-row');
					if (pRow) pRow.classList.toggle('woocommerce-invalid', !privCb.checked);
				}
			});

			function boot(){
				if (IS_ORDER_PAY) {
					document.querySelectorAll('.wsp-pay-shell').forEach(syncPaymentMethodCards);
					healPaymentIcons();
					return;
				}
				initShellSteps();
				healPaymentIcons();
			}
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', boot);
			} else {
				boot();
			}
			window.addEventListener('load', healPaymentIcons);
			if (window.jQuery) {
				window.jQuery(document.body).on('updated_checkout country_to_state_changed country_to_state_changing', function(){
					document.querySelectorAll('.wsp-co-shell').forEach(function(sh){
						syncThemeGridAdapters(sh);
						syncHiddenAddressGrid(sh);
					});
					setTimeout(function(){
						document.querySelectorAll('.wsp-co-shell').forEach(function(sh){
							syncHiddenAddressGrid(sh);
						});
					}, 30);
					setTimeout(healPaymentIcons, 60);
					setTimeout(healPaymentIcons, 500);
				});
				// Auto-recover to Step 1 / Step 2 if WooCommerce server validation finds an invalid customer field.
				window.jQuery(document.body).on('checkout_error', function(){
					setTimeout(healPaymentIcons, 60);
					var shell = document.querySelector('.wsp-co-shell');
					if (!shell) return;
					var inv = shell.querySelector('#customer_details .woocommerce-invalid, #customer_details .woocommerce-invalid-required-field');
					if (inv) {
						var stepTarget = inv.classList.contains('wsp-co-field-step-2') && getShellMode(shell) === 'step_3_luxury' ? 2 : 1;
						setStep(shell, stepTarget);
					}
				});
			}
		})();
		</script>
		<?php
	}

	/**
	 * Shortcode [veltron_checkout] for Elementor, Template Takeover, and standalone checkout pages.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode_checkout( $atts = array() ): string {
		if ( self::$shell_rendered && ! is_admin() ) {
			return '';
		}
		if ( ! is_admin() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			self::$shell_rendered = true;
			self::strip_competing_order_table_filters();
			return do_shortcode( '[woocommerce_checkout]' );
		}
		self::$shell_rendered = true;
		self::strip_competing_order_table_filters();

		$cfg  = self::get_config();
		$atts = shortcode_atts(
			array(
				'layout' => (string) ( $cfg['layout_mode'] ?? 'step_2_express' ),
				'preset' => (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ),
			),
			(array) $atts
		);
		$mode   = self::normalize_layout_mode( (string) $atts['layout'] );
		$preset = sanitize_html_class( (string) $atts['preset'] );
		$vars   = self::get_css_vars_string( $cfg );
		$lang   = self::current_lang();
		$dict   = self::get_localized_ui_defaults( $lang );
		$is_rtl = in_array( $lang, array( 'fa', 'ar', 'he' ), true );

		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( did_action( 'wp_head' ) ) {
				Plugin::print_inline_css_once();
			} else {
				add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
			}
		}

		$cart_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		if ( class_exists( __NAMESPACE__ . '\\Abandoned_Cart' ) && method_exists( Abandoned_Cart::class, 'get_localized_cart_url' ) ) {
			$cart_url = Abandoned_Cart::get_localized_cart_url( $lang );
		}
		$sep = $is_rtl ? '‹' : '›';

		// Inside Elementor Editor/Preview, render an instant visual shell instead of live WC checkout redirect on empty cart.
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) {
			ob_start();
			?>
			<div class="wsp-co-shell wsp-co-mode-<?php echo esc_attr( $mode ); ?> wsp-co-preset-<?php echo esc_attr( $preset ); ?><?php echo $is_rtl ? ' is-rtl' : ''; ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>" data-co-mode="<?php echo esc_attr( $mode ); ?>" data-active-step="1">
				<?php if ( 'step_2_express' === $mode || 'step_3_luxury' === $mode ) : ?>
					<nav class="wsp-co-steps-bar" data-wsp-co-steps aria-label="Checkout steps">
						<a class="wsp-co-step-crumb wsp-co-crumb-link" href="<?php echo esc_url( $cart_url ); ?>"><?php echo esc_html( $dict['cart_crumb'] ); ?></a>
						<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
						<button type="button" class="wsp-co-step-pill is-active" data-co-step="1"><span class="wsp-co-step-num">1</span><span><?php echo esc_html( $dict['step_1_title'] ); ?></span></button>
						<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
						<button type="button" class="wsp-co-step-pill" data-co-step="2"><span class="wsp-co-step-num">2</span><span><?php echo esc_html( 'step_3_luxury' === $mode ? $dict['step_2_delivery'] : $dict['step_2_payment'] ); ?></span></button>
						<?php if ( 'step_3_luxury' === $mode ) : ?>
							<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
							<button type="button" class="wsp-co-step-pill" data-co-step="3"><span class="wsp-co-step-num">3</span><span><?php echo esc_html( $dict['step_3_payment'] ); ?></span></button>
						<?php endif; ?>
					</nav>
				<?php endif; ?>
				<div style="display:grid;grid-template-columns:1.22fr 0.92fr;gap:28px;align-items:start;">
					<div id="customer_details" style="margin:0;"><h3><?php echo esc_html( $dict['step_1_title'] ); ?></h3><p style="color:var(--wsp-co-muted);font-size:13px;margin:0;"><?php esc_html_e( 'Billing & shipping fields preview inside Elementor.', 'wsp-elementor-product' ); ?></p></div>
					<div id="order_review" class="wsp-cwc-summary-card" style="margin:0;padding:18px;background:var(--wsp-co-surface,#FAF8F4);border:1px solid var(--wsp-co-border,#EAE2D3);border-radius:12px;"><h3 style="margin:0 0 8px;font-size:15px;"><?php echo esc_html( $dict['order_summary'] ); ?></h3><p style="color:var(--wsp-co-muted);font-size:13px;margin:0;"><?php esc_html_e( 'Order summary, coupon & Order Bump preview.', 'wsp-elementor-product' ); ?></p></div>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$show_coupon_cls = ( 'yes' === ( $cfg['show_coupon_toggle'] ?? 'yes' ) && function_exists( 'wc_coupons_enabled' ) && wc_coupons_enabled() ) ? ' wsp-cwc-has-coupon' : '';
		ob_start();
		?>
		<div class="wsp-co-shell wsp-co-mode-<?php echo esc_attr( $mode ); ?> wsp-co-preset-<?php echo esc_attr( $preset ); ?><?php echo $is_rtl ? ' is-rtl' : ''; ?><?php echo esc_attr( $show_coupon_cls ); ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>" data-co-mode="<?php echo esc_attr( $mode ); ?>" data-active-step="1">
			<?php if ( 'step_2_express' === $mode || 'step_3_luxury' === $mode ) : ?>
				<nav class="wsp-co-steps-bar" data-wsp-co-steps aria-label="Checkout steps">
					<a class="wsp-co-step-crumb wsp-co-crumb-link" href="<?php echo esc_url( $cart_url ); ?>"><?php echo esc_html( $dict['cart_crumb'] ); ?></a>
					<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
					<button type="button" class="wsp-co-step-pill is-active" data-co-step="1">
						<span class="wsp-co-step-num">1</span>
						<span><?php echo esc_html( $dict['step_1_title'] ); ?></span>
					</button>
					<?php if ( 'step_3_luxury' === $mode ) : ?>
						<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
						<button type="button" class="wsp-co-step-pill" data-co-step="2">
							<span class="wsp-co-step-num">2</span>
							<span><?php echo esc_html( $dict['step_2_delivery'] ); ?></span>
						</button>
						<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
						<button type="button" class="wsp-co-step-pill" data-co-step="3">
							<span class="wsp-co-step-num">3</span>
							<span><?php echo esc_html( $dict['step_3_payment'] ); ?></span>
						</button>
					<?php else : ?>
						<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
						<button type="button" class="wsp-co-step-pill" data-co-step="2">
							<span class="wsp-co-step-num">2</span>
							<span><?php echo esc_html( $dict['step_2_payment'] ); ?></span>
						</button>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
			<?php echo do_shortcode( '[woocommerce_checkout]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Handle Checkout Studio Admin Form Save (including per-language i18n translations & Field Builder JSON).
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$prev     = self::get_config();
		$raw      = isset( $_POST['wsp_co'] ) && is_array( $_POST['wsp_co'] ) ? wp_unslash( $_POST['wsp_co'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$mode     = self::normalize_layout_mode( sanitize_key( (string) ( $raw['layout_mode'] ?? 'step_2_express' ) ) );
		$preset   = sanitize_key( (string) ( $raw['style_preset'] ?? 'likadeo_noir' ) );
		if ( ! array_key_exists( $preset, self::get_presets() ) ) {
			$preset = 'likadeo_noir';
		}
		$preset_changed = ( $preset !== (string) ( $prev['style_preset'] ?? '' ) );
		$src            = sanitize_key( (string) ( $raw['bump_source'] ?? 'auto_smart' ) );
		$in_accent      = sanitize_hex_color( (string) ( $raw['accent_color'] ?? '' ) ) ?: '';
		$in_surface     = sanitize_hex_color( (string) ( $raw['surface_color'] ?? '' ) ) ?: '';
		$colors_same    = (
			( $in_accent === (string) ( $prev['accent_color'] ?? '' ) || '' === $in_accent )
			&& ( $in_surface === (string) ( $prev['surface_color'] ?? '' ) || '' === $in_surface )
		);
		$co_presets     = self::get_presets();
		$co_p           = $co_presets[ $preset ] ?? array();
		if ( $preset_changed && ! empty( $co_p ) && $colors_same ) {
			$in_accent  = (string) ( $co_p['accent'] ?? '' );
			$in_surface = (string) ( $co_p['surface'] ?? '' );
		}

		// Parse posted fields builder rows (JSON payload maintained by Studio JS, with fallback to existing).
		$clean_fields = array();
		$fields_json  = isset( $_POST['wsp_co_fields_json'] ) ? wp_unslash( (string) $_POST['wsp_co_fields_json'] ) : ''; // phpcs:ignore WordPress.Security.InputNotSanitized
		$decoded      = '' !== $fields_json ? json_decode( $fields_json, true ) : null;
		if ( is_array( $decoded ) ) {
			$seen = array();
			foreach ( array_slice( $decoded, 0, 50 ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$key = sanitize_key( (string) ( $row['key'] ?? '' ) );
				if ( '' === $key || isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$fld_i18n     = array();
				if ( isset( $row['i18n'] ) && is_array( $row['i18n'] ) ) {
					foreach ( $row['i18n'] as $l_slug => $l_vals ) {
						$ls = sanitize_key( (string) $l_slug );
						if ( '' === $ls || ! is_array( $l_vals ) ) {
							continue;
						}
						$fld_i18n[ $ls ] = array(
							'custom_lbl'  => sanitize_text_field( (string) ( $l_vals['custom_lbl'] ?? '' ) ),
							'placeholder' => sanitize_text_field( (string) ( $l_vals['placeholder'] ?? '' ) ),
							'options'     => sanitize_text_field( (string) ( $l_vals['options'] ?? '' ) ),
						);
					}
				}
				$clean_fields[] = array(
					'key'         => $key,
					'label'       => sanitize_text_field( (string) ( $row['label'] ?? $key ) ),
					'custom_lbl'  => sanitize_text_field( (string) ( $row['custom_lbl'] ?? '' ) ),
					'placeholder' => sanitize_text_field( (string) ( $row['placeholder'] ?? '' ) ),
					'type'        => sanitize_key( (string) ( $row['type'] ?? 'text' ) ),
					'options'     => sanitize_text_field( (string) ( $row['options'] ?? '' ) ),
					'width'       => ( 'half' === ( $row['width'] ?? 'full' ) ) ? 'half' : 'full',
					'step'        => ( 2 === (int) ( $row['step'] ?? 1 ) ) ? 2 : 1,
					'required'    => ! empty( $row['required'] ) && 'no' !== (string) $row['required'] ? 'yes' : 'no',
					'enabled'     => ! empty( $row['enabled'] ) && 'no' !== (string) $row['enabled'] ? 'yes' : 'no',
					'builtin'     => ! empty( $row['builtin'] ) && 'no' !== (string) $row['builtin'] ? 'yes' : 'no',
					'i18n'        => $fld_i18n,
				);
			}
		}
		if ( empty( $clean_fields ) ) {
			$clean_fields = self::get_config()['fields'] ?? self::get_default_fields();
		}

		// Sanitize per-language UI strings map (`i18n[lang][key]`).
		$clean_i18n = array();
		if ( isset( $raw['i18n'] ) && is_array( $raw['i18n'] ) ) {
			foreach ( $raw['i18n'] as $l_slug => $l_map ) {
				$ls = sanitize_key( (string) $l_slug );
				if ( '' === $ls || ! is_array( $l_map ) ) {
					continue;
				}
				foreach ( array( 'step_next_label', 'step_back_label', 'trust_1', 'trust_2', 'trust_3', 'bump_badge', 'bump_desc' ) as $tk ) {
					if ( isset( $l_map[ $tk ] ) ) {
						$clean_i18n[ $ls ][ $tk ] = sanitize_text_field( (string) $l_map[ $tk ] );
					}
				}
			}
		}

		// Sanitize per-language Thank-You Page copy map (`ty_i18n[lang][key]`).
		$clean_ty_i18n = array();
		$ty_text_keys  = array(
			'ty_badge',
			'ty_headline',
			'ty_subtitle',
			'ty_steps_title',
			'ty_step_1',
			'ty_step_2',
			'ty_step_3',
			'ty_next_title',
			'ty_next_note_default',
			'ty_promo_title',
			'ty_promo_desc',
			'ty_support_title',
			'ty_support_body',
			'ty_support_btn',
			'ty_shop_btn',
			'ty_orders_btn',
		);
		if ( isset( $raw['ty_i18n'] ) && is_array( $raw['ty_i18n'] ) ) {
			foreach ( $raw['ty_i18n'] as $l_slug => $l_map ) {
				$ls = sanitize_key( (string) $l_slug );
				if ( '' === $ls || ! is_array( $l_map ) ) {
					continue;
				}
				foreach ( $ty_text_keys as $tk ) {
					if ( isset( $l_map[ $tk ] ) ) {
						$val = trim( sanitize_textarea_field( (string) $l_map[ $tk ] ) );
						if ( '' !== $val ) {
							$clean_ty_i18n[ $ls ][ $tk ] = $val;
						}
					}
				}
			}
		}

		// Sanitize per-language payment gateway overrides (`gateways_i18n[lang][gateway_id][title|description]`).
		$clean_gw_i18n = array();
		if ( isset( $raw['gateways_i18n'] ) && is_array( $raw['gateways_i18n'] ) ) {
			foreach ( $raw['gateways_i18n'] as $l_slug => $gw_list ) {
				$ls = sanitize_key( (string) $l_slug );
				if ( '' === $ls || ! is_array( $gw_list ) ) {
					continue;
				}
				foreach ( $gw_list as $gw_id => $gw_vals ) {
					$gid = sanitize_key( (string) $gw_id );
					if ( '' === $gid || ! is_array( $gw_vals ) ) {
						continue;
					}
					$t_val = trim( sanitize_text_field( (string) ( $gw_vals['title'] ?? '' ) ) );
					$d_val = trim( sanitize_textarea_field( (string) ( $gw_vals['description'] ?? '' ) ) );
					if ( '' !== $t_val || '' !== $d_val ) {
						$clean_gw_i18n[ $ls ][ $gid ] = array(
							'title'       => $t_val,
							'description' => $d_val,
						);
					}
				}
			}
		}

		$site_def  = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
		$def_map   = $clean_i18n[ $site_def ] ?? ( reset( $clean_i18n ) ?: array() );
		$ty_layout = sanitize_key( (string) ( $raw['ty_layout'] ?? 'luxury_split' ) );
		if ( ! in_array( $ty_layout, array( 'luxury_split', 'centered_editorial', 'minimal_receipt' ), true ) ) {
			$ty_layout = 'luxury_split';
		}

		$new = array(
			'layout_mode'            => $mode,
			'style_preset'           => $preset,
			'accent_color'           => $in_accent,
			'secondary_color'        => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['gold'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['secondary_color'] ?? ( $prev['secondary_color'] ?? '' ) ) ) ?: '' ),
			'surface_color'          => $in_surface,
			'card_bg_color'          => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['card'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['card_bg_color'] ?? ( $prev['card_bg_color'] ?? '' ) ) ) ?: '' ),
			'border_color'           => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['border'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['border_color'] ?? ( $prev['border_color'] ?? '' ) ) ) ?: '' ),
			'text_color'             => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['text'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['text_color'] ?? ( $prev['text_color'] ?? '' ) ) ) ?: '' ),
			'muted_color'            => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['muted'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['muted_color'] ?? ( $prev['muted_color'] ?? '' ) ) ) ?: '' ),
			'btn_txt_color'          => ( $preset_changed && $colors_same ) ? ( (string) ( $co_p['btn_txt'] ?? '' ) ) : ( sanitize_hex_color( (string) ( $raw['btn_txt_color'] ?? ( $prev['btn_txt_color'] ?? '' ) ) ) ?: '' ),
			'card_radius'            => max( 0, min( 28, (int) ( $raw['card_radius'] ?? 14 ) ) ),
			'btn_radius'             => max( 0, min( 50, (int) ( $raw['btn_radius'] ?? 10 ) ) ),
			'show_stepper_numbers'   => ! empty( $raw['show_stepper_numbers'] ) ? 'yes' : 'no',
			'show_summary_items'     => ! empty( $raw['show_summary_items'] ) ? 'yes' : 'no',
			'compact_summary'        => ! empty( $raw['compact_summary'] ) ? 'yes' : 'no',
			'show_qty_in_checkout'   => ! empty( $raw['show_qty_in_checkout'] ) ? 'yes' : 'no',
			'show_coupon_toggle'     => ! empty( $raw['show_coupon_toggle'] ) ? 'yes' : 'no',
			'enable_shipping_addr'   => ! empty( $raw['enable_shipping_addr'] ) ? 'yes' : 'no',
			'fix_broken_pay_imgs'    => ! empty( $raw['fix_broken_pay_imgs'] ) ? 'yes' : 'no',
			'auto_localize_gateways' => ! empty( $raw['auto_localize_gateways'] ) ? 'yes' : 'no',
			'show_trust_strip'       => ! empty( $raw['show_trust_strip'] ) ? 'yes' : 'no',
			'trust_1'                => sanitize_text_field( (string) ( $def_map['trust_1'] ?? ( $raw['trust_1'] ?? '' ) ) ),
			'trust_2'                => sanitize_text_field( (string) ( $def_map['trust_2'] ?? ( $raw['trust_2'] ?? '' ) ) ),
			'trust_3'                => sanitize_text_field( (string) ( $def_map['trust_3'] ?? ( $raw['trust_3'] ?? '' ) ) ),
			'step_next_label'        => sanitize_text_field( (string) ( $def_map['step_next_label'] ?? ( $raw['step_next_label'] ?? '' ) ) ),
			'step_back_label'        => sanitize_text_field( (string) ( $def_map['step_back_label'] ?? ( $raw['step_back_label'] ?? '' ) ) ),
			'enable_order_bump'      => ! empty( $raw['enable_order_bump'] ) ? 'yes' : 'no',
			'bump_source'            => in_array( $src, array( 'auto_smart', 'manual' ), true ) ? $src : 'auto_smart',
			'bump_product_id'        => absint( $raw['bump_product_id'] ?? 0 ),
			'bump_discount_pct'      => max( 0, min( 80, (float) ( $raw['bump_discount_pct'] ?? 20 ) ) ),
			'bump_badge'             => sanitize_text_field( (string) ( $def_map['bump_badge'] ?? ( $raw['bump_badge'] ?? '' ) ) ),
			'bump_title'             => sanitize_text_field( (string) ( $raw['bump_title'] ?? '' ) ),
			'bump_desc'              => sanitize_text_field( (string) ( $def_map['bump_desc'] ?? ( $raw['bump_desc'] ?? '' ) ) ),
			'enable_thankyou'        => ! empty( $raw['enable_thankyou'] ) ? 'yes' : 'no',
			'thankyou_show_ref'      => ! empty( $raw['thankyou_show_ref'] ) ? 'yes' : 'no',
			'enable_thankyou_page'   => ! empty( $raw['enable_thankyou_page'] ) ? 'yes' : 'no',
			'ty_layout'              => $ty_layout,
			'ty_auto_copy'           => ! empty( $raw['ty_auto_copy'] ) ? 'yes' : 'no',
			'ty_show_timeline'       => ! empty( $raw['ty_show_timeline'] ) ? 'yes' : 'no',
			'ty_show_thumbs'         => ! empty( $raw['ty_show_thumbs'] ) ? 'yes' : 'no',
			'ty_show_support'        => ! empty( $raw['ty_show_support'] ) ? 'yes' : 'no',
			'ty_show_print'          => ! empty( $raw['ty_show_print'] ) ? 'yes' : 'no',
			'ty_show_recs'           => ! empty( $raw['ty_show_recs'] ) ? 'yes' : 'no',
			'ty_promo_coupon'        => sanitize_text_field( (string) ( $raw['ty_promo_coupon'] ?? '' ) ),
			'ty_support_url'         => esc_url_raw( (string) ( $raw['ty_support_url'] ?? '' ) ),
			'i18n'                   => $clean_i18n,
			'ty_i18n'                => $clean_ty_i18n,
			'gateways_i18n'          => $clean_gw_i18n,
			'fields'                 => $clean_fields,
		);
		self::save_config( $new );

		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			Industry_Presets::apply_surface_palette_sync(
				'checkout',
				$preset,
				false,
				array_filter(
					array(
						'accent'        => $new['accent_color'],
						'secondary'     => $new['secondary_color'],
						'surface'       => $new['surface_color'],
						'card_bg'       => $new['card_bg_color'],
						'border'        => $new['border_color'],
						'text'          => $new['text_color'],
						'muted'         => $new['muted_color'],
						'btn_text'      => $new['btn_txt_color'],
						'border_radius' => (int) ( $new['card_radius'] ?? 14 ),
					),
					static function ( $v ) {
						return '' !== $v && null !== $v;
					}
				)
			);
		}

		// One-click Checkout Takeover sync with Template_Manager.
		if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) && method_exists( Template_Manager::class, 'set_checkout_takeover' ) ) {
			Template_Manager::set_checkout_takeover( ! empty( $raw['takeover_checkout'] ), $mode );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&co_saved=1' ) );
		exit;
	}

	/**
	 * Render Interactive Two-Column Checkout Studio with Polylang Per-Language Switcher & Real-Time Preview.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		$cfg          = self::get_config();
		$presets      = self::get_presets();
		$fields       = isset( $cfg['fields'] ) && is_array( $cfg['fields'] ) ? $cfg['fields'] : self::get_default_fields();
		$tm_cfg       = class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : array();
		$takeover_on  = ! empty( $tm_cfg['checkout']['mode'] ) && 'off' !== (string) $tm_cfg['checkout']['mode'];
		$checkout_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' );

		$site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::get_site_frontend_languages()
			: array( strtolower( substr( get_locale(), 0, 2 ) ) ?: 'en' );
		if ( empty( $site_langs ) ) {
			$site_langs = array( 'en' );
		}
		$first_lang = (string) reset( $site_langs );
		$lang_dicts = array();
		$ty_dicts   = array();
		foreach ( $site_langs as $sl ) {
			$lang_dicts[ $sl ] = self::get_localized_ui_defaults( $sl );
			$ty_dicts[ $sl ]   = self::get_thankyou_copy_catalog( $sl );
		}
		$enabled_gateways = array();
		if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
			foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gw_key => $gw_obj ) {
				if ( is_object( $gw_obj ) && ( 'yes' === (string) ( $gw_obj->enabled ?? '' ) || in_array( $gw_key, array( 'cod', 'bacs', 'cheque' ), true ) ) ) {
					$enabled_gateways[ sanitize_key( (string) $gw_key ) ] = array(
						'id'    => sanitize_key( (string) $gw_key ),
						'title' => method_exists( $gw_obj, 'get_method_title' ) && '' !== (string) $gw_obj->get_method_title() ? (string) $gw_obj->get_method_title() : (string) ( $gw_obj->title ?? $gw_key ),
					);
				}
			}
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php Admin_Hub::render_surface_builder_bar( 'checkout', self::MENU_SLUG ); ?>
			<?php Admin_Hub::render_surface_builder_bar( 'thank_you', self::MENU_SLUG ); ?>
			<?php if ( isset( $_GET['co_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Checkout Studio settings, Thank-You Page, multilingual labels & fields saved.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<style>
				.wsp-studio-grid { display:grid; grid-template-columns:minmax(380px, 1.02fr) minmax(420px, 1.15fr); gap:22px; align-items:start; }
				.wsp-studio-tabs { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; border-bottom:1px solid #e2e8f0; padding-bottom:10px; }
				.wsp-st-tab { border:1px solid #cbd5e1; background:#fff; color:#334155; padding:8px 13px; border-radius:10px; font-weight:700; font-size:12.5px; cursor:pointer; }
				.wsp-st-tab.is-active { background:#111827; color:#fde6b6; border-color:#111827; }
				.wsp-st-pane[hidden], .wsp-co-lang-pane[hidden] { display:none !important; }
				.wsp-lang-bar { display:flex; align-items:center; gap:6px; flex-wrap:wrap; padding:9px 11px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:11px; margin-bottom:14px; }
				.wsp-lang-pill { border:1px solid #cbd5e1; background:#fff; color:#334155; padding:4px 10px; border-radius:999px; font-size:11.5px; font-weight:700; cursor:pointer; }
				.wsp-lang-pill.is-active { background:#0f172a; color:#fde6b6; border-color:#0f172a; }
				.wsp-preset-pills { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin-bottom:12px; }
				.wsp-preset-pill { border:1px solid #cbd5e1; border-radius:10px; padding:9px 11px; cursor:pointer; display:flex; align-items:center; gap:9px; background:#fff; text-align:left; font-size:12px; font-weight:700; }
				.wsp-preset-pill.is-active { border-color:#111827; box-shadow:0 0 0 2px rgba(17,24,39,0.12); }
				.wsp-preset-swatch { width:22px; height:22px; border-radius:50%; border:1px solid rgba(0,0,0,.15); flex-shrink:0; }
				.wsp-cf-list { display:flex; flex-direction:column; gap:8px; max-height:460px; overflow-y:auto; padding-right:4px; }
				.wsp-cf-row { border:1px solid #e2e8f0; border-radius:10px; padding:10px; background:#f8fafc; display:flex; flex-direction:column; gap:8px; }
				.wsp-cf-row.is-disabled { opacity:0.55; }
				.wsp-cf-row-top { display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; }
				.wsp-cf-row-meta { display:grid; grid-template-columns:1fr 1fr 84px 76px; gap:6px; align-items:center; }
				.wsp-cf-row-meta input, .wsp-cf-row-meta select { width:100%; font-size:12px; padding:4px 7px; }
				.wsp-cf-add-box { margin-top:12px; padding:12px; border:1px dashed #94a3b8; border-radius:12px; background:#fff; }
				.wsp-gw-box { margin-top:14px; padding:12px; border:1px solid #e2e8f0; border-radius:12px; background:#f8fafc; }
				.wsp-ty-auto-bar { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:10px 12px; border:1px solid #d6c5a3; background:#fffbeb; border-radius:12px; margin-bottom:12px; }
				.wsp-ty-pv-hero { padding:18px; border-radius:var(--wsp-co-radius,14px); background:var(--wsp-co-surface,#FAF8F4); border:1px solid var(--wsp-co-border,#EAE2D3); text-align:center; margin-bottom:12px; }
				.wsp-ty-pv-badge { display:inline-block; padding:4px 10px; border-radius:999px; background:#ecfdf5; color:#047857; font-size:10px; font-weight:800; letter-spacing:.06em; margin-bottom:8px; }
				.wsp-ty-pv-steps { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; margin-bottom:12px; }
				.wsp-ty-pv-step { padding:8px; border-radius:10px; border:1px solid var(--wsp-co-border,#EAE2D3); background:var(--wsp-co-card,#fff); font-size:11px; text-align:center; font-weight:700; }
				.wsp-ty-pv-step.is-done { border-color:var(--wsp-co-accent,#1C1917); background:var(--wsp-co-surface,#FAF8F4); }
				.wsp-pv-mode-pills { display:inline-flex; background:#f1f5f9; border-radius:8px; padding:2px; gap:2px; }
				.wsp-pv-mode-btn { border:none; background:transparent; padding:4px 10px; border-radius:6px; font-size:11.5px; font-weight:700; color:#475569; cursor:pointer; }
				.wsp-pv-mode-btn.is-active { background:#111827; color:#fde6b6; }
				.wsp-preview-sticky { position:sticky; top:42px; }
				.wsp-pv-toolbar { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px; padding-bottom:10px; border-bottom:1px solid #e2e8f0; }
				.wsp-pv-frame { border:1px solid #cbd5e1; border-radius:16px; overflow:hidden; transition:max-width 0.2s ease; margin:0 auto; width:100%; }
				.wsp-pv-frame.is-mobile { max-width:390px; }
				.wsp-pv-canvas { padding:18px; background:#ffffff; color:var(--wsp-co-text,#1C1917); font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; }
				.wsp-pv-steps { display:flex; gap:8px; margin-bottom:14px; padding:6px; background:var(--wsp-co-card,#fff); border:1px solid var(--wsp-co-border,#EAE2D3); border-radius:calc(var(--wsp-co-btn-radius,10px) + 4px); }
				.wsp-pv-step { flex:1; padding:9px 12px; border-radius:var(--wsp-co-btn-radius,10px); border:none; background:transparent; color:var(--wsp-co-muted,#6E6459); font-size:12px; font-weight:700; display:flex; align-items:center; justify-content:center; gap:7px; cursor:pointer; }
				.wsp-pv-step.is-active { background:var(--wsp-co-accent,#1C1917); color:var(--wsp-co-btn-txt,#fff); }
				.wsp-pv-step-n { width:20px; height:20px; border-radius:50%; background:var(--wsp-co-surface,#FAF8F4); border:1px solid var(--wsp-co-border,#EAE2D3); color:inherit; display:inline-flex; align-items:center; justify-content:center; font-size:11px; }
				.wsp-pv-step.is-active .wsp-pv-step-n { background:rgba(255,255,255,0.2); border-color:rgba(255,255,255,0.3); }
				.wsp-pv-cols { display:grid; grid-template-columns:1.2fr 0.9fr; gap:14px; align-items:start; }
				.wsp-pv-frame.is-mobile .wsp-pv-cols { grid-template-columns:1fr; }
				.wsp-pv-card { background:var(--wsp-co-card,#fff); border:1px solid var(--wsp-co-border,#EAE2D3); border-radius:var(--wsp-co-radius,14px); padding:15px; box-shadow:0 6px 20px rgba(28,25,23,0.04); }
				.wsp-pv-fields-grid { display:grid; grid-template-columns:1fr 1fr; gap:9px; }
				.wsp-pv-fld { display:flex; flex-direction:column; gap:3px; grid-column:span 2; }
				.wsp-pv-fld.is-half { grid-column:span 1; }
				.wsp-pv-fld label { font-size:11px; font-weight:700; opacity:0.86; }
				.wsp-pv-fld input, .wsp-pv-fld select, .wsp-pv-fld textarea { padding:7px 9px; border:1px solid var(--wsp-co-border,#EAE2D3); border-radius:8px; font-size:12px; background:#FCFAF7; color:#1C1917; }
				.wsp-pv-btn { width:100%; margin-top:12px; padding:11px 14px; border:none; border-radius:var(--wsp-co-btn-radius,10px); background:var(--wsp-co-accent,#1C1917); color:var(--wsp-co-btn-txt,#fff); font-weight:700; font-size:13px; cursor:pointer; }
				.wsp-pv-item { display:flex; align-items:center; gap:9px; padding:7px 0; border-bottom:1px solid var(--wsp-co-border,#EAE2D3); font-size:12px; }
				.wsp-pv-item-img { width:38px; height:38px; border-radius:8px; background:var(--wsp-co-surface,#FAF8F4); border:1px solid var(--wsp-co-border,#EAE2D3); display:flex; align-items:center; justify-content:center; font-weight:800; flex-shrink:0; }
				.wsp-pv-qty { display:inline-flex; align-items:center; gap:5px; margin-top:3px; border:1px solid var(--wsp-co-border,#EAE2D3); border-radius:999px; padding:1px 7px; font-size:11px; background:var(--wsp-co-surface,#FAF8F4); }
				.wsp-pv-bump { margin-top:10px; padding:11px 12px; border:1px solid var(--wsp-co-border,#EAE2D3); border-radius:12px; background:var(--wsp-co-surface,#FAF8F4); font-size:11px; }
				.wsp-pv-trust { display:flex; gap:8px; flex-wrap:wrap; justify-content:center; margin-top:10px; font-size:10px; color:var(--wsp-co-muted,#6E6459); }
				@media (max-width:1180px){ .wsp-studio-grid{ grid-template-columns:1fr; } .wsp-preview-sticky{ position:static; } }
			</style>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-co-studio-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
				<?php wp_nonce_field( self::NONCE_ADMIN ); ?>
				<input type="hidden" name="wsp_co_fields_json" id="wsp-co-fields-json" value="<?php echo esc_attr( (string) wp_json_encode( array_values( $fields ) ) ); ?>" />

				<div class="wsp-studio-grid">
					<!-- LEFT: Studio Controls -->
					<div class="wsp-hub-card" style="margin-bottom:0;">
						<div class="wsp-studio-tabs" role="tablist">
							<button type="button" class="wsp-st-tab is-active" data-st-tab="design"><?php esc_html_e( '1. Design & Steps', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="wsp-st-tab" data-st-tab="fields"><?php esc_html_e( '2. Fields Builder', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="wsp-st-tab" data-st-tab="bump"><?php esc_html_e( '3. Rewards', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="wsp-st-tab" data-st-tab="thankyou"><?php esc_html_e( '4. Thank-You Page', 'wsp-elementor-product' ); ?></button>
						</div>

						<!-- Polylang Multi-Language Switcher -->
						<div class="wsp-lang-bar">
							<strong style="font-size:11.5px;color:#0f172a;"><?php esc_html_e( 'Editing Checkout Language:', 'wsp-elementor-product' ); ?></strong>
							<?php foreach ( $site_langs as $sl ) : ?>
								<?php $sl_lbl = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $sl ) : strtoupper( $sl ); ?>
								<button type="button" class="wsp-lang-pill<?php echo $sl === $first_lang ? ' is-active' : ''; ?>" data-co-lang-pick="<?php echo esc_attr( $sl ); ?>"><?php echo esc_html( $sl_lbl ); ?></button>
							<?php endforeach; ?>
						</div>

						<!-- TAB 1: DESIGN & FLOW -->
						<div class="wsp-st-pane" data-st-pane="design">
							<?php
							$wm_co_active = class_exists( __NAMESPACE__ . '\\Template_Manager' ) && method_exists( Template_Manager::class, 'has_active_woodmart_layout' ) && Template_Manager::has_active_woodmart_layout( 'checkout' );
							$co_status    = class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ? Storefront_Builder::get_surface_status( 'checkout' ) : array();
							?>
							<label style="display:flex;align-items:center;gap:10px;padding:12px;border:1px solid <?php echo $takeover_on ? '#10b981' : '#d97706'; ?>;background:<?php echo $takeover_on ? '#ecfdf5' : '#fffbeb'; ?>;border-radius:12px;margin-bottom:10px;cursor:pointer;">
								<input type="checkbox" name="wsp_co[takeover_checkout]" value="1" <?php checked( $takeover_on ); ?> />
								<span>
									<strong style="display:block;color:<?php echo $takeover_on ? '#065f46' : '#92400e'; ?>;"><?php esc_html_e( 'Replace Default WooCommerce / Blocks / Theme Checkout Page', 'wsp-elementor-product' ); ?></strong>
									<small style="color:<?php echo $takeover_on ? '#047857' : '#78350f'; ?>;">
										<?php esc_html_e( 'Turn ON to apply this exact design, step flow, theme-safe full-width layout, and custom fields to your live Checkout page.', 'wsp-elementor-product' ); ?>
										<?php if ( $wm_co_active ) : ?>
											<br /><strong><?php echo $takeover_on ? esc_html__( '✓ Active theme Checkout Layout detected and currently overridden cleanly.', 'wsp-elementor-product' ) : esc_html__( '⚠ Active theme Checkout Layout detected — keep this checked and save to override it.', 'wsp-elementor-product' ); ?></strong>
										<?php endif; ?>
									</small>
								</span>
							</label>
							<?php if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) && ! empty( $co_status ) ) : ?>
								<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:14px;padding:9px 12px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
									<?php if ( ! empty( $co_status['elementor_active'] ) ) : ?>
										<a class="button button-small button-primary" href="<?php echo esc_url( Template_Manager::quick_action_url( 'build_surface_el', 'checkout', self::MENU_SLUG ) ); ?>">
											<?php esc_html_e( 'Build / Sync Editable Elementor Checkout Page', 'wsp-elementor-product' ); ?>
										</a>
									<?php endif; ?>
									<?php if ( ! empty( $co_status['edit_elementor_url'] ) ) : ?>
										<a class="button button-small" target="_blank" href="<?php echo esc_url( (string) $co_status['edit_elementor_url'] ); ?>">
											<?php esc_html_e( 'Edit Checkout in Elementor ↗', 'wsp-elementor-product' ); ?>
										</a>
									<?php endif; ?>
									<a class="button button-small" target="_blank" href="<?php echo esc_url( $checkout_url ); ?>">
										<?php esc_html_e( 'Open Live Checkout ↗', 'wsp-elementor-product' ); ?>
									</a>
								</div>
							<?php endif; ?>

							<p style="margin:0 0 6px;font-weight:700;font-size:12px;"><?php esc_html_e( 'Visual Design Preset', 'wsp-elementor-product' ); ?></p>
							<?php $cur_p_key = isset( $presets[ (string) ( $cfg['style_preset'] ?? '' ) ] ) ? (string) $cfg['style_preset'] : 'likadeo_noir'; ?>
							<div class="wsp-preset-pills">
								<?php foreach ( $presets as $pk => $pm ) : ?>
									<label class="wsp-preset-pill <?php echo $pk === $cur_p_key ? 'is-active' : ''; ?>" data-preset-pick="<?php echo esc_attr( $pk ); ?>">
										<input type="radio" name="wsp_co[style_preset]" value="<?php echo esc_attr( $pk ); ?>" <?php checked( $pk, $cur_p_key ); ?> style="display:none;" />
										<span class="wsp-preset-swatch" style="background:linear-gradient(135deg,<?php echo esc_attr( $pm['surface'] ); ?> 45%,<?php echo esc_attr( $pm['accent'] ); ?> 55%);"></span>
										<span><?php echo esc_html( $pm['label'] ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>

							<div class="wsp-hub-form-grid">
								<label>
									<span><?php esc_html_e( 'Checkout Flow & Steps', 'wsp-elementor-product' ); ?></span>
									<select name="wsp_co[layout_mode]" id="wsp-co-layout-sel">
										<option value="step_2_express" <?php selected( 'step_2_express', $cfg['layout_mode'] ?? 'step_2_express' ); ?>><?php esc_html_e( 'Fast 2-Step Express (Recommended)', 'wsp-elementor-product' ); ?></option>
										<option value="step_3_luxury" <?php selected( 'step_3_luxury', $cfg['layout_mode'] ?? 'step_2_express' ); ?>><?php esc_html_e( 'Luxury 3-Step Guided Flow', 'wsp-elementor-product' ); ?></option>
										<option value="modern_split" <?php selected( 'modern_split', $cfg['layout_mode'] ?? 'step_2_express' ); ?>><?php esc_html_e( '1-Page Modern Split 2-Column', 'wsp-elementor-product' ); ?></option>
										<option value="standard" <?php selected( 'standard', $cfg['layout_mode'] ?? 'step_2_express' ); ?>><?php esc_html_e( 'Theme Default Layout (Order Bump Only)', 'wsp-elementor-product' ); ?></option>
									</select>
								</label>
								<label>
									<span><?php esc_html_e( 'Custom Accent Color (Optional)', 'wsp-elementor-product' ); ?></span>
									<input type="color" name="wsp_co[accent_color]" id="wsp-co-accent" value="<?php echo esc_attr( (string) ( $cfg['accent_color'] ?: $presets[ $cur_p_key ]['accent'] ) ); ?>" />
								</label>
								<label>
									<span><?php esc_html_e( 'Custom Background Surface', 'wsp-elementor-product' ); ?></span>
									<input type="color" name="wsp_co[surface_color]" id="wsp-co-surface" value="<?php echo esc_attr( (string) ( $cfg['surface_color'] ?: $presets[ $cur_p_key ]['surface'] ) ); ?>" />
								</label>
								<label>
									<span><?php esc_html_e( 'Card Radius (px)', 'wsp-elementor-product' ); ?></span>
									<input type="range" min="0" max="28" name="wsp_co[card_radius]" id="wsp-co-radius" value="<?php echo esc_attr( (string) ( $cfg['card_radius'] ?? 16 ) ); ?>" />
								</label>
								<label>
									<span><?php esc_html_e( 'Button Radius (px)', 'wsp-elementor-product' ); ?></span>
									<input type="range" min="0" max="50" name="wsp_co[btn_radius]" id="wsp-co-btn-rad" value="<?php echo esc_attr( (string) ( $cfg['btn_radius'] ?? 12 ) ); ?>" />
								</label>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:12px;">
								<label><input type="checkbox" name="wsp_co[show_summary_items]" id="wsp-co-sum-items" value="1" <?php checked( 'yes', $cfg['show_summary_items'] ?? 'no' ); ?> /> <?php esc_html_e( 'Show Product Rows in Order Summary Sidebar', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[compact_summary]" id="wsp-co-compact" value="1" <?php checked( 'yes', $cfg['compact_summary'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Product Thumbnails in Summary', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[show_qty_in_checkout]" id="wsp-co-qty-ctrl" value="1" <?php checked( 'yes', $cfg['show_qty_in_checkout'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Allow +/- Qty Change in Checkout', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[show_coupon_toggle]" id="wsp-co-cpn-tgl" value="1" <?php checked( 'yes', $cfg['show_coupon_toggle'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Compact Coupon Link in Summary', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[enable_shipping_addr]" value="1" <?php checked( 'yes', $cfg['enable_shipping_addr'] ?? 'no' ); ?> /> <?php esc_html_e( 'Allow Separate Shipping Address', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[fix_broken_pay_imgs]" value="1" <?php checked( 'yes', $cfg['fix_broken_pay_imgs'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Auto-Hide Broken Gateway Icons', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[auto_localize_gateways]" value="1" <?php checked( 'yes', $cfg['auto_localize_gateways'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Auto-Localize Gateway Titles & Descriptions', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[show_trust_strip]" id="wsp-co-trust-en" value="1" <?php checked( 'yes', $cfg['show_trust_strip'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Trust Badges Below Checkout', 'wsp-elementor-product' ); ?></label>
							</div>

							<?php foreach ( $site_langs as $sl ) : ?>
								<?php
								$v_next = self::resolve_ui_text( 'step_next_label', $cfg, $sl );
								$v_back = self::resolve_ui_text( 'step_back_label', $cfg, $sl );
								$v_t1   = self::resolve_ui_text( 'trust_1', $cfg, $sl );
								$v_t2   = self::resolve_ui_text( 'trust_2', $cfg, $sl );
								$v_t3   = self::resolve_ui_text( 'trust_3', $cfg, $sl );
								?>
								<div class="wsp-co-lang-pane" data-co-lang-pane="<?php echo esc_attr( $sl ); ?>" <?php echo $sl !== $first_lang ? 'hidden' : ''; ?> style="margin-top:12px;">
									<div class="wsp-hub-form-grid">
										<label><span><?php esc_html_e( 'Continue Button Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_co[i18n][<?php echo esc_attr( $sl ); ?>][step_next_label]" data-i18n-key="step_next_label" data-i18n-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $v_next ); ?>" /></label>
										<label><span><?php esc_html_e( 'Edit Details Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_co[i18n][<?php echo esc_attr( $sl ); ?>][step_back_label]" data-i18n-key="step_back_label" data-i18n-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $v_back ); ?>" /></label>
										<label><span><?php esc_html_e( 'Trust Badge 1', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_co[i18n][<?php echo esc_attr( $sl ); ?>][trust_1]" data-i18n-key="trust_1" data-i18n-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $v_t1 ); ?>" /></label>
										<label><span><?php esc_html_e( 'Trust Badge 2', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_co[i18n][<?php echo esc_attr( $sl ); ?>][trust_2]" data-i18n-key="trust_2" data-i18n-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $v_t2 ); ?>" /></label>
										<label><span><?php esc_html_e( 'Trust Badge 3', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_co[i18n][<?php echo esc_attr( $sl ); ?>][trust_3]" data-i18n-key="trust_3" data-i18n-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $v_t3 ); ?>" /></label>
									</div>

									<?php if ( ! empty( $enabled_gateways ) ) : ?>
										<div class="wsp-gw-box">
											<strong style="display:block;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Payment Gateway Language Overrides (Optional)', 'wsp-elementor-product' ); ?> — <?php echo esc_html( strtoupper( $sl ) ); ?></strong>
											<small style="display:block;color:#64748b;margin-bottom:8px;"><?php esc_html_e( 'Leave blank to use automatic language-matched gateway titles (fixes cross-language strings like French COD on German Checkout).', 'wsp-elementor-product' ); ?></small>
											<?php $gw_cat = self::get_gateway_localized_catalog(); ?>
											<?php foreach ( $enabled_gateways as $gid => $ginfo ) : ?>
												<?php
												$ov_t = (string) ( $cfg['gateways_i18n'][ $sl ][ $gid ]['title'] ?? '' );
												$ov_d = (string) ( $cfg['gateways_i18n'][ $sl ][ $gid ]['description'] ?? '' );
												$ph_t = (string) ( $gw_cat[ $sl ][ $gid ]['title'] ?? $ginfo['title'] );
												$ph_d = (string) ( $gw_cat[ $sl ][ $gid ]['description'] ?? '' );
												?>
												<div class="wsp-hub-form-grid" style="gap:6px;margin-bottom:6px;">
													<label><span><?php echo esc_html( $ginfo['title'] ); ?> (<code><?php echo esc_html( $gid ); ?></code>)</span><input type="text" name="wsp_co[gateways_i18n][<?php echo esc_attr( $sl ); ?>][<?php echo esc_attr( $gid ); ?>][title]" value="<?php echo esc_attr( $ov_t ); ?>" placeholder="<?php echo esc_attr( $ph_t ); ?>" /></label>
													<label><span><?php esc_html_e( 'Description', 'wsp-elementor-product' ); ?></span><input type="text" name="wsp_co[gateways_i18n][<?php echo esc_attr( $sl ); ?>][<?php echo esc_attr( $gid ); ?>][description]" value="<?php echo esc_attr( $ov_d ); ?>" placeholder="<?php echo esc_attr( $ph_d ); ?>" /></label>
												</div>
											<?php endforeach; ?>
										</div>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>

						<!-- TAB 2: FIELDS BUILDER -->
						<div class="wsp-st-pane" data-st-pane="fields" hidden>
							<p style="margin-top:0;font-size:12px;color:#475569;"><?php esc_html_e( 'Toggle fields on/off, reorder, set 50% (Half) or 100% (Full) width, assign to Step 1 or Step 2, or translate labels for the active language tab.', 'wsp-elementor-product' ); ?></p>
							<div class="wsp-cf-list" id="wsp-cf-list"></div>

							<div class="wsp-cf-add-box">
								<strong style="display:block;margin-bottom:8px;font-size:13px;">+ <?php esc_html_e( 'Add Custom Checkout Field', 'wsp-elementor-product' ); ?></strong>
								<div class="wsp-hub-form-grid" style="gap:8px;">
									<label><span><?php esc_html_e( 'Field Label', 'wsp-elementor-product' ); ?></span><input type="text" id="wsp-cf-new-label" placeholder="<?php esc_attr_e( 'e.g. Preferred Delivery Date / Gift Note', 'wsp-elementor-product' ); ?>" /></label>
									<label><span><?php esc_html_e( 'Field Type', 'wsp-elementor-product' ); ?></span>
										<select id="wsp-cf-new-type">
											<option value="text"><?php esc_html_e( 'Text Input', 'wsp-elementor-product' ); ?></option>
											<option value="select"><?php esc_html_e( 'Dropdown Select', 'wsp-elementor-product' ); ?></option>
											<option value="date"><?php esc_html_e( 'Date Picker', 'wsp-elementor-product' ); ?></option>
											<option value="tel"><?php esc_html_e( 'Phone / Number', 'wsp-elementor-product' ); ?></option>
											<option value="textarea"><?php esc_html_e( 'Multi-line Textarea', 'wsp-elementor-product' ); ?></option>
											<option value="checkbox"><?php esc_html_e( 'Checkbox', 'wsp-elementor-product' ); ?></option>
										</select>
									</label>
									<label><span><?php esc_html_e( 'Placeholder', 'wsp-elementor-product' ); ?></span><input type="text" id="wsp-cf-new-ph" /></label>
									<label><span><?php esc_html_e( 'Dropdown Options (comma separated)', 'wsp-elementor-product' ); ?></span><input type="text" id="wsp-cf-new-opts" placeholder="Morning, Afternoon, Evening" /></label>
								</div>
								<div style="display:flex;gap:12px;align-items:center;margin-top:8px;flex-wrap:wrap;">
									<select id="wsp-cf-new-width">
										<option value="half"><?php esc_html_e( 'Width: 50% (Half)', 'wsp-elementor-product' ); ?></option>
										<option value="full"><?php esc_html_e( 'Width: 100% (Full)', 'wsp-elementor-product' ); ?></option>
									</select>
									<select id="wsp-cf-new-step">
										<option value="1"><?php esc_html_e( 'Step 1 (Details)', 'wsp-elementor-product' ); ?></option>
										<option value="2"><?php esc_html_e( 'Step 2 (Delivery/Extra)', 'wsp-elementor-product' ); ?></option>
									</select>
									<label><input type="checkbox" id="wsp-cf-new-req" /> <?php esc_html_e( 'Required', 'wsp-elementor-product' ); ?></label>
									<button type="button" class="button button-secondary" id="wsp-cf-add-btn">+ <?php esc_html_e( 'Add Field to Checkout', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</div>

						<!-- TAB 3: REWARDS -->
						<div class="wsp-st-pane" data-st-pane="bump" hidden>
							<p style="margin-top:0;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;font-size:12px;color:#475569;"><?php esc_html_e( 'Checkout page product recommendation / Order Bump is disabled to keep the checkout flow clean and focused on completion.', 'wsp-elementor-product' ); ?></p>
							<input type="hidden" id="wsp-co-ob-en" value="" />
							<input type="hidden" id="wsp-co-ob-pct" value="0" />
							<div class="wsp-hub-form-grid" style="margin-top:10px;">
								<label>
									<input type="checkbox" name="wsp_co[enable_thankyou]" id="wsp-co-ty-loyalty" value="1" <?php checked( 'yes', $cfg['enable_thankyou'] ?? 'yes' ); ?> />
									<strong><?php esc_html_e( 'Show Loyalty & Referral Reward Card on Thank-You Page', 'wsp-elementor-product' ); ?></strong>
								</label>
								<label>
									<input type="checkbox" name="wsp_co[thankyou_show_ref]" id="wsp-co-ty-ref" value="1" <?php checked( 'yes', $cfg['thankyou_show_ref'] ?? 'yes' ); ?> />
									<span><?php esc_html_e( 'Include 1-Click Friend Referral Share Link on Thank-You Card', 'wsp-elementor-product' ); ?></span>
								</label>
							</div>
						</div>

						<!-- TAB 4: THANK-YOU PAGE STUDIO -->
						<div class="wsp-st-pane" data-st-pane="thankyou" hidden>
							<label style="display:flex;align-items:center;gap:10px;padding:12px;border:1px solid #10b981;background:#ecfdf5;border-radius:12px;margin-bottom:10px;cursor:pointer;">
								<input type="checkbox" name="wsp_co[enable_thankyou_page]" id="wsp-ty-enable" value="1" <?php checked( 'yes', $cfg['enable_thankyou_page'] ?? 'yes' ); ?> />
								<span>
									<strong style="display:block;color:#065f46;"><?php esc_html_e( 'Enable Custom Independent Thank-You Page (Order Confirmation Studio)', 'wsp-elementor-product' ); ?></strong>
									<small style="color:#047857;"><?php esc_html_e( 'Overrides default WooCommerce / theme order-received page with an independent luxury confirmation experience.', 'wsp-elementor-product' ); ?></small>
								</span>
							</label>

							<div class="wsp-ty-auto-bar">
								<div style="flex:1;min-width:200px;">
									<strong style="display:block;font-size:12.5px;color:#78350f;"><?php esc_html_e( 'Smart Multilingual Copy Generator', 'wsp-elementor-product' ); ?></strong>
									<small style="color:#92400e;"><?php esc_html_e( 'Generates tailored, high-converting Thank-You copy for every active site language in one click. You can edit any line below.', 'wsp-elementor-product' ); ?></small>
								</div>
								<button type="button" class="button button-secondary" id="wsp-ty-autogen-btn"><?php esc_html_e( 'Auto-Generate Best Copy for All Languages', 'wsp-elementor-product' ); ?></button>
							</div>

							<div class="wsp-hub-form-grid">
								<label>
									<span><?php esc_html_e( 'Thank-You Page Layout', 'wsp-elementor-product' ); ?></span>
									<select name="wsp_co[ty_layout]" id="wsp-ty-layout">
										<option value="luxury_split" <?php selected( 'luxury_split', $cfg['ty_layout'] ?? 'luxury_split' ); ?>><?php esc_html_e( 'Atelier Split (2-Column Receipt & Concierge Sidebar)', 'wsp-elementor-product' ); ?></option>
										<option value="centered_editorial" <?php selected( 'centered_editorial', $cfg['ty_layout'] ?? 'luxury_split' ); ?>><?php esc_html_e( 'Editorial Centered Story', 'wsp-elementor-product' ); ?></option>
										<option value="minimal_receipt" <?php selected( 'minimal_receipt', $cfg['ty_layout'] ?? 'luxury_split' ); ?>><?php esc_html_e( 'Minimal Boutique Receipt', 'wsp-elementor-product' ); ?></option>
									</select>
								</label>
								<label>
									<span><?php esc_html_e( 'Next-Order Thank-You Coupon Code (Optional)', 'wsp-elementor-product' ); ?></span>
									<input type="text" name="wsp_co[ty_promo_coupon]" id="wsp-ty-promo-code" value="<?php echo esc_attr( (string) ( $cfg['ty_promo_coupon'] ?? '' ) ); ?>" placeholder="e.g. WELCOME10" />
								</label>
								<label>
									<span><?php esc_html_e( 'Support / Concierge Contact URL (Optional)', 'wsp-elementor-product' ); ?></span>
									<input type="url" name="wsp_co[ty_support_url]" id="wsp-ty-support-url" value="<?php echo esc_attr( (string) ( $cfg['ty_support_url'] ?? '' ) ); ?>" placeholder="https://example.com/contact" />
								</label>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;">
								<label><input type="checkbox" name="wsp_co[ty_auto_copy]" id="wsp-ty-auto-copy" value="1" <?php checked( 'yes', $cfg['ty_auto_copy'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Auto-Adapt Next-Step Copy by Payment Method (COD / Bank / Paid)', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[ty_show_timeline]" id="wsp-ty-timeline" value="1" <?php checked( 'yes', $cfg['ty_show_timeline'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Order Progress Stepper', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[ty_show_thumbs]" id="wsp-ty-thumbs" value="1" <?php checked( 'yes', $cfg['ty_show_thumbs'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Product Thumbnails in Receipt', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[ty_show_support]" id="wsp-ty-support" value="1" <?php checked( 'yes', $cfg['ty_show_support'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Customer Concierge / Support Card', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[ty_show_print]" id="wsp-ty-print" value="1" <?php checked( 'yes', $cfg['ty_show_print'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Print Receipt Button', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="wsp_co[ty_show_recs]" id="wsp-ty-recs" value="1" <?php checked( 'yes', $cfg['ty_show_recs'] ?? 'yes' ); ?> /> <?php esc_html_e( 'Show Smart Complementary Product Picks', 'wsp-elementor-product' ); ?></label>
							</div>

							<?php foreach ( $site_langs as $sl ) : ?>
								<?php
								$sl_up = strtoupper( $sl );
								$ty_v  = static function ( string $k ) use ( $cfg, $sl ): string {
									return self::resolve_thankyou_text( $k, $cfg, $sl );
								};
								?>
								<div class="wsp-co-lang-pane" data-co-lang-pane="<?php echo esc_attr( $sl ); ?>" <?php echo $sl !== $first_lang ? 'hidden' : ''; ?> style="margin-top:12px;">
									<p style="margin:0 0 8px;font-size:11.5px;color:#64748b;">
										<?php esc_html_e( 'Placeholders supported:', 'wsp-elementor-product' ); ?> <code>{first_name}</code>, <code>{full_name}</code>, <code>{email}</code>, <code>{order_number}</code>, <code>{total}</code>, <code>{site_name}</code>
									</p>
									<div class="wsp-hub-form-grid">
										<label><span><?php esc_html_e( 'Confirmation Badge', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_badge]" data-ty-key="ty_badge" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_badge' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Main Headline', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_headline]" data-ty-key="ty_headline" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_headline' ) ); ?>" /></label>
									</div>
									<label style="display:block;margin-top:8px;">
										<span style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Sub-headline Message', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span>
										<textarea rows="2" style="width:100%;" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_subtitle]" data-ty-key="ty_subtitle" data-ty-lang="<?php echo esc_attr( $sl ); ?>"><?php echo esc_textarea( $ty_v( 'ty_subtitle' ) ); ?></textarea>
									</label>
									<div class="wsp-hub-form-grid" style="margin-top:8px;">
										<label><span><?php esc_html_e( 'Step 1 Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_step_1]" data-ty-key="ty_step_1" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_step_1' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Step 2 Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_step_2]" data-ty-key="ty_step_2" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_step_2' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Step 3 Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_step_3]" data-ty-key="ty_step_3" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_step_3' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Next Steps Heading', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_next_title]" data-ty-key="ty_next_title" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_next_title' ) ); ?>" /></label>
									</div>
									<label style="display:block;margin-top:8px;">
										<span style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Custom Next-Step Note (used when auto-adapt is OFF)', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span>
										<textarea rows="2" style="width:100%;" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_next_note_default]" data-ty-key="ty_next_note_default" data-ty-lang="<?php echo esc_attr( $sl ); ?>"><?php echo esc_textarea( $ty_v( 'ty_next_note_default' ) ); ?></textarea>
									</label>
									<div class="wsp-hub-form-grid" style="margin-top:8px;">
										<label><span><?php esc_html_e( 'Next-Order Gift Title', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_promo_title]" data-ty-key="ty_promo_title" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_promo_title' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Next-Order Gift Desc', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_promo_desc]" data-ty-key="ty_promo_desc" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_promo_desc' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Support Card Title', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_support_title]" data-ty-key="ty_support_title" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_support_title' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'Support Button Label', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_support_btn]" data-ty-key="ty_support_btn" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_support_btn' ) ); ?>" /></label>
									</div>
									<label style="display:block;margin-top:8px;">
										<span style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Support Card Body', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span>
										<input type="text" style="width:100%;" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_support_body]" data-ty-key="ty_support_body" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_support_body' ) ); ?>" />
									</label>
									<div class="wsp-hub-form-grid" style="margin-top:8px;">
										<label><span><?php esc_html_e( 'Continue Shopping Button', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_shop_btn]" data-ty-key="ty_shop_btn" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_shop_btn' ) ); ?>" /></label>
										<label><span><?php esc_html_e( 'View Orders Button', 'wsp-elementor-product' ); ?> (<?php echo esc_html( $sl_up ); ?>)</span><input type="text" name="wsp_co[ty_i18n][<?php echo esc_attr( $sl ); ?>][ty_orders_btn]" data-ty-key="ty_orders_btn" data-ty-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( $ty_v( 'ty_orders_btn' ) ); ?>" /></label>
									</div>
								</div>
							<?php endforeach; ?>
						</div>

						<div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
							<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save & Publish Checkout Changes', 'wsp-elementor-product' ); ?></button>
							<a href="<?php echo esc_url( $checkout_url ); ?>" target="_blank" class="button"><?php esc_html_e( 'Open Live Checkout ↗', 'wsp-elementor-product' ); ?></a>
						</div>
					</div>

					<!-- RIGHT: Real-Time Interactive Checkout & Thank-You Preview -->
					<div class="wsp-hub-card wsp-preview-sticky" style="margin-bottom:0;">
						<div class="wsp-pv-toolbar">
							<div>
								<strong style="font-size:14px;"><?php esc_html_e( 'Real-Time Live Preview', 'wsp-elementor-product' ); ?></strong>
								<span style="display:block;font-size:11px;color:#64748b;"><?php esc_html_e( 'Switch between Checkout & Thank-You Page for any language or preset.', 'wsp-elementor-product' ); ?></span>
							</div>
							<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
								<div class="wsp-pv-mode-pills">
									<button type="button" class="wsp-pv-mode-btn is-active" data-pv-view="checkout"><?php esc_html_e( 'Checkout', 'wsp-elementor-product' ); ?></button>
									<button type="button" class="wsp-pv-mode-btn" data-pv-view="thankyou"><?php esc_html_e( 'Thank-You', 'wsp-elementor-product' ); ?></button>
								</div>
								<div style="display:flex;gap:4px;">
									<button type="button" class="button button-small is-active" data-pv-device="desktop"><?php esc_html_e( 'Desktop', 'wsp-elementor-product' ); ?></button>
									<button type="button" class="button button-small" data-pv-device="mobile"><?php esc_html_e( 'Mobile', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</div>

						<div class="wsp-pv-frame" id="wsp-pv-frame">
							<div class="wsp-pv-canvas" id="wsp-pv-canvas">
								<div id="wsp-pv-checkout-view">
									<div class="wsp-pv-steps" id="wsp-pv-steps"></div>
									<div class="wsp-pv-cols">
										<div class="wsp-pv-card">
											<h4 id="wsp-pv-form-title" style="margin:0 0 10px;font-size:14px;"></h4>
											<div class="wsp-pv-fields-grid" id="wsp-pv-fields"></div>
											<div id="wsp-pv-payment-box" style="margin-top:12px;padding-top:10px;border-top:1px solid var(--wsp-co-border,#E6DDD0);" hidden>
												<div style="padding:10px 12px;border:1px solid var(--wsp-co-accent,#1C1917);border-radius:10px;font-size:12px;margin-bottom:8px;display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;">
													<label style="display:flex;align-items:center;gap:6px;"><input type="radio" checked readonly /> <strong>Credit Card / Apple Pay</strong></label>
													<span style="display:inline-flex;gap:4px;"><?php echo self::get_payment_badge_svgs( 'stripe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												</div>
												<div style="padding:10px 12px;border:1px solid var(--wsp-co-border,#E6DDD4);border-radius:10px;font-size:12px;margin-bottom:8px;display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;">
													<label style="display:flex;align-items:center;gap:6px;"><input type="radio" disabled /> <span>PayPal / Klarna</span></label>
													<span style="display:inline-flex;gap:4px;"><?php echo self::get_payment_badge_svgs( 'paypal' ) . self::get_payment_badge_svgs( 'klarna' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												</div>
											</div>
											<button type="button" class="wsp-pv-btn" id="wsp-pv-cta"></button>
										</div>
										<div class="wsp-pv-card">
											<strong style="display:block;font-size:13px;margin-bottom:8px;"><?php esc_html_e( 'Order Summary', 'wsp-elementor-product' ); ?></strong>
											<div class="wsp-pv-item">
												<div class="wsp-pv-item-img">G</div>
												<div style="flex:1;min-width:0;">
													<div style="font-weight:700;">18K Atelier Ring</div>
													<div class="wsp-pv-qty" data-pv-qty>− <span>1</span> +</div>
												</div>
												<strong>$189.00</strong>
											</div>
											<div class="wsp-pv-item">
												<div class="wsp-pv-item-img">S</div>
												<div style="flex:1;min-width:0;">
													<div style="font-weight:700;">Sterling Chain</div>
													<div class="wsp-pv-qty" data-pv-qty>− <span>1</span> +</div>
												</div>
												<strong>$95.00</strong>
											</div>
											<div id="wsp-pv-cpn" style="margin-top:8px;font-size:11px;text-decoration:underline;cursor:pointer;"></div>
											<div class="wsp-pv-bump" id="wsp-pv-bump">
												<strong id="wsp-pv-bump-badge" style="font-size:10px;text-transform:uppercase;"></strong>
												<div style="margin-top:4px;font-weight:700;">+ Velvet Care Travel Kit</div>
												<div id="wsp-pv-bump-desc" style="opacity:0.8;"></div>
											</div>
											<div style="margin-top:10px;padding-top:8px;border-top:1px solid var(--wsp-co-border,#E6DDD0);display:flex;justify-content:space-between;font-weight:800;font-size:14px;">
												<span><?php esc_html_e( 'Total', 'wsp-elementor-product' ); ?></span>
												<span>$284.00</span>
											</div>
											<div class="wsp-pv-trust" id="wsp-pv-trust"></div>
										</div>
									</div>
								</div>

								<!-- THANK-YOU LIVE PREVIEW -->
								<div id="wsp-pv-thankyou-view" hidden>
									<div class="wsp-ty-pv-hero">
										<div class="wsp-ty-pv-badge" id="wsp-ty-pv-badge"></div>
										<h3 id="wsp-ty-pv-head" style="margin:0 0 6px;font-size:18px;font-weight:800;"></h3>
										<p id="wsp-ty-pv-sub" style="margin:0 auto 10px;font-size:12px;color:var(--wsp-co-muted,#6E6459);max-width:460px;"></p>
										<div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap;font-size:11px;">
											<span style="padding:4px 9px;border-radius:8px;background:var(--wsp-co-card,#fff);border:1px solid var(--wsp-co-border,#EAE2D3);"><strong>#4829</strong></span>
											<span style="padding:4px 9px;border-radius:8px;background:var(--wsp-co-card,#fff);border:1px solid var(--wsp-co-border,#EAE2D3);"><strong>€284,00</strong></span>
											<span style="padding:4px 9px;border-radius:8px;background:var(--wsp-co-card,#fff);border:1px solid var(--wsp-co-border,#EAE2D3);" id="wsp-ty-pv-pm">Nachnahme</span>
										</div>
									</div>
									<div class="wsp-ty-pv-steps" id="wsp-ty-pv-steps">
										<div class="wsp-ty-pv-step is-done">✓ <span id="wsp-ty-pv-s1"></span></div>
										<div class="wsp-ty-pv-step">2. <span id="wsp-ty-pv-s2"></span></div>
										<div class="wsp-ty-pv-step">3. <span id="wsp-ty-pv-s3"></span></div>
									</div>
									<div class="wsp-pv-cols">
										<div class="wsp-pv-card">
											<div class="wsp-pv-item">
												<div class="wsp-pv-item-img">G</div>
												<div style="flex:1;"><strong style="font-size:12px;">18K Atelier Ring</strong><div style="font-size:11px;opacity:.7;">× 1</div></div>
												<strong>€189,00</strong>
											</div>
											<div style="margin-top:8px;font-size:11.5px;color:var(--wsp-co-muted,#6E6459);" id="wsp-ty-pv-next"></div>
										</div>
										<div style="display:flex;flex-direction:column;gap:8px;">
											<div class="wsp-pv-card" id="wsp-ty-pv-promo-box" style="background:var(--wsp-co-surface,#FAF8F4);">
												<strong id="wsp-ty-pv-promo-t" style="font-size:12px;display:block;margin-bottom:3px;"></strong>
												<div id="wsp-ty-pv-promo-d" style="font-size:11px;color:var(--wsp-co-muted,#6E6459);margin-bottom:6px;"></div>
												<code id="wsp-ty-pv-promo-c" style="display:inline-block;padding:4px 8px;border-radius:6px;background:var(--wsp-co-accent,#1C1917);color:var(--wsp-co-btn-txt,#fff);font-weight:700;"></code>
											</div>
											<div class="wsp-pv-card" id="wsp-ty-pv-sup-box">
												<strong id="wsp-ty-pv-sup-t" style="font-size:12px;display:block;margin-bottom:3px;"></strong>
												<div id="wsp-ty-pv-sup-b" style="font-size:11px;color:var(--wsp-co-muted,#6E6459);margin-bottom:7px;"></div>
												<span id="wsp-ty-pv-sup-btn" style="display:inline-block;padding:5px 10px;border-radius:7px;border:1px solid var(--wsp-co-border,#EAE2D3);font-size:11px;font-weight:700;"></span>
											</div>
											<div style="display:flex;gap:6px;">
												<span id="wsp-ty-pv-shop" class="wsp-pv-btn" style="margin:0;text-align:center;font-size:11.5px;padding:8px 10px;"></span>
												<span id="wsp-ty-pv-ord" style="flex:1;text-align:center;font-size:11.5px;padding:8px 10px;border-radius:var(--wsp-co-btn-radius,10px);border:1px solid var(--wsp-co-border,#EAE2D3);font-weight:700;"></span>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</form>
		</div>
		<script>
		(function(){
			var PRESETS = <?php echo wp_json_encode( $presets ); ?>;
			var LANG_DICTS = <?php echo wp_json_encode( $lang_dicts ); ?>;
			var TY_DICTS   = <?php echo wp_json_encode( $ty_dicts ); ?>;
			var SITE_NAME  = <?php echo wp_json_encode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>;
			var activeLang = '<?php echo esc_js( $first_lang ); ?>';
			var activePvView = 'checkout';
			var fields = [];
			try { fields = JSON.parse(document.getElementById('wsp-co-fields-json').value || '[]'); } catch(e){ fields = []; }
			if (!Array.isArray(fields)) fields = [];

			var activePvStep = 1;

			function esc(s){ var d=document.createElement('div'); d.textContent=String(s||''); return d.innerHTML; }
			function syncJson(){ document.getElementById('wsp-co-fields-json').value = JSON.stringify(fields); }
			function getI18nVal(key){
				var el = document.querySelector('[data-i18n-lang="' + activeLang + '"][data-i18n-key="' + key + '"]');
				if (el && el.value.trim()) return el.value;
				var d = LANG_DICTS[activeLang] || LANG_DICTS.en || {};
				return d[key] || '';
			}
			function getTyVal(key){
				var el = document.querySelector('[data-ty-lang="' + activeLang + '"][data-ty-key="' + key + '"]');
				if (el && el.value.trim()) return el.value;
				var d = TY_DICTS[activeLang] || TY_DICTS.en || {};
				return d[key] || '';
			}
			function replaceTyVars(s){
				return String(s || '')
					.replace(/\{first_name\}/g, 'Sofia')
					.replace(/\{full_name\}/g, 'Sofia Weber')
					.replace(/\{email\}/g, 'sofia@example.de')
					.replace(/\{order_number\}/g, '4829')
					.replace(/\{total\}/g, '€284,00')
					.replace(/\{site_name\}/g, SITE_NAME || 'Atelier');
			}
			function setPvView(view){
				activePvView = view === 'thankyou' ? 'thankyou' : 'checkout';
				document.querySelectorAll('[data-pv-view]').forEach(function(b){ b.classList.toggle('is-active', b.getAttribute('data-pv-view') === activePvView); });
				var coView = document.getElementById('wsp-pv-checkout-view');
				var tyView = document.getElementById('wsp-pv-thankyou-view');
				if (coView) coView.hidden = activePvView !== 'checkout';
				if (tyView) tyView.hidden = activePvView !== 'thankyou';
			}

			// Language switching across Studio tabs & Live Preview
			document.querySelectorAll('[data-co-lang-pick]').forEach(function(btn){
				btn.addEventListener('click', function(){
					activeLang = btn.getAttribute('data-co-lang-pick') || 'en';
					document.querySelectorAll('[data-co-lang-pick]').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
					document.querySelectorAll('[data-co-lang-pane]').forEach(function(p){ p.hidden = p.getAttribute('data-co-lang-pane') !== activeLang; });
					renderFieldBuilder();
					renderLivePreview();
				});
			});

			// Tab switching (auto-switches live preview when entering/leaving Thank-You tab)
			document.querySelectorAll('[data-st-tab]').forEach(function(btn){
				btn.addEventListener('click', function(){
					var t = btn.getAttribute('data-st-tab');
					document.querySelectorAll('[data-st-tab]').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
					document.querySelectorAll('[data-st-pane]').forEach(function(p){ p.hidden = p.getAttribute('data-st-pane') !== t; });
					setPvView(t === 'thankyou' ? 'thankyou' : 'checkout');
					renderLivePreview();
				});
			});

			document.querySelectorAll('[data-pv-view]').forEach(function(btn){
				btn.addEventListener('click', function(){
					setPvView(btn.getAttribute('data-pv-view'));
					renderLivePreview();
				});
			});

			// 1-Click Auto-Generate Best Thank-You Copy for ALL active site languages
			var autoBtn = document.getElementById('wsp-ty-autogen-btn');
			if (autoBtn) {
				autoBtn.addEventListener('click', function(){
					Object.keys(TY_DICTS).forEach(function(lang){
						var dict = TY_DICTS[lang] || TY_DICTS.en || {};
						document.querySelectorAll('[data-ty-lang="' + lang + '"][data-ty-key]').forEach(function(inp){
							var k = inp.getAttribute('data-ty-key');
							if (dict[k]) inp.value = dict[k];
						});
					});
					autoBtn.textContent = '<?php echo esc_js( __( 'Best Copy Generated for All Languages!', 'wsp-elementor-product' ) ); ?>';
					setTimeout(function(){
						autoBtn.textContent = '<?php echo esc_js( __( 'Auto-Generate Best Copy for All Languages', 'wsp-elementor-product' ) ); ?>';
					}, 2200);
					renderLivePreview();
				});
			}

			// Device preview toggle
			document.querySelectorAll('[data-pv-device]').forEach(function(btn){
				btn.addEventListener('click', function(){
					var dev = btn.getAttribute('data-pv-device');
					document.querySelectorAll('[data-pv-device]').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
					document.getElementById('wsp-pv-frame').classList.toggle('is-mobile', dev === 'mobile');
				});
			});

			// Preset picker updates live color inputs
			document.querySelectorAll('[data-preset-pick]').forEach(function(lbl){
				lbl.addEventListener('click', function(){
					var pk = lbl.getAttribute('data-preset-pick');
					document.querySelectorAll('[data-preset-pick]').forEach(function(x){ x.classList.toggle('is-active', x === lbl); });
					var rad = lbl.querySelector('input[type="radio"]');
					if (rad) rad.checked = true;
					var p = PRESETS[pk];
					if (p) {
						document.getElementById('wsp-co-accent').value = p.accent;
						document.getElementById('wsp-co-surface').value = p.surface;
					}
					renderLivePreview();
				});
			});

			function getFieldLocVal(f, prop){
				if (f.i18n && f.i18n[activeLang] && typeof f.i18n[activeLang][prop] === 'string' && f.i18n[activeLang][prop] !== '') {
					return f.i18n[activeLang][prop];
				}
				return f[prop] || '';
			}

			function renderFieldBuilder(){
				var list = document.getElementById('wsp-cf-list');
				if (!list) return;
				list.innerHTML = fields.map(function(f, idx){
					var isBuiltin = f.builtin === 'yes';
					var dis = f.enabled !== 'yes';
					var lblVal = getFieldLocVal(f, 'custom_lbl');
					var phVal  = getFieldLocVal(f, 'placeholder');
					return '<div class="wsp-cf-row' + (dis ? ' is-disabled' : '') + '" data-cf-idx="' + idx + '">' +
						'<div class="wsp-cf-row-top">' +
							'<div><label style="display:inline-flex;align-items:center;gap:6px;font-weight:700;font-size:12px;"><input type="checkbox" data-cf-prop="enabled" ' + (!dis ? 'checked' : '') + ' /> ' + esc(f.label || f.key) + ' <code style="font-size:10px;opacity:0.7;">' + esc(f.key) + '</code></label></div>' +
							'<div style="display:flex;gap:4px;align-items:center;">' +
								'<label style="font-size:11px;margin-right:4px;"><input type="checkbox" data-cf-prop="required" ' + (f.required === 'yes' ? 'checked' : '') + ' /> <?php echo esc_js( __( 'Req', 'wsp-elementor-product' ) ); ?></label>' +
								'<button type="button" class="button button-small" data-cf-move="-1" title="Up">↑</button>' +
								'<button type="button" class="button button-small" data-cf-move="1" title="Down">↓</button>' +
								(!isBuiltin ? '<button type="button" class="button button-small" data-cf-del="1" style="color:#b91c1c;">×</button>' : '') +
							'</div>' +
						'</div>' +
						'<div class="wsp-cf-row-meta">' +
							'<input type="text" data-cf-i18n-prop="custom_lbl" value="' + esc(lblVal) + '" placeholder="' + esc((f.label || '') + ' (' + activeLang.toUpperCase() + ')') + '" title="Label (' + activeLang.toUpperCase() + ')" />' +
							'<input type="text" data-cf-i18n-prop="placeholder" value="' + esc(phVal) + '" placeholder="Placeholder (' + activeLang.toUpperCase() + ')" />' +
							'<select data-cf-prop="width"><option value="half"' + (f.width === 'half' ? ' selected' : '') + '>50%</option><option value="full"' + (f.width !== 'half' ? ' selected' : '') + '>100%</option></select>' +
							'<select data-cf-prop="step"><option value="1"' + (parseInt(f.step,10) !== 2 ? ' selected' : '') + '>Step 1</option><option value="2"' + (parseInt(f.step,10) === 2 ? ' selected' : '') + '>Step 2</option></select>' +
						'</div>' +
					'</div>';
				}).join('');
			}

			function renderLivePreview(){
				var mode = document.getElementById('wsp-co-layout-sel').value;
				var radPick = document.querySelector('input[name="wsp_co[style_preset]"]:checked');
				var pKey = radPick ? radPick.value : 'likadeo_noir';
				var p = PRESETS[pKey] || PRESETS.likadeo_noir || PRESETS.atelier_gold;
				var d = LANG_DICTS[activeLang] || LANG_DICTS.en || {};
				var isRtl = (activeLang === 'fa' || activeLang === 'ar' || activeLang === 'he');

				var canvas = document.getElementById('wsp-pv-canvas');
				canvas.setAttribute('dir', isRtl ? 'rtl' : 'ltr');
				canvas.style.background = (pKey === 'obsidian_vip') ? (p.surface || '#0B1120') : '#ffffff';
				canvas.style.setProperty('--wsp-co-accent', document.getElementById('wsp-co-accent').value || p.accent);
				canvas.style.setProperty('--wsp-co-gold', p.gold || p.accent);
				canvas.style.setProperty('--wsp-co-surface', document.getElementById('wsp-co-surface').value || p.surface);
				canvas.style.setProperty('--wsp-co-card', p.card);
				canvas.style.setProperty('--wsp-co-border', p.border);
				canvas.style.setProperty('--wsp-co-text', p.text);
				canvas.style.setProperty('--wsp-co-muted', p.muted);
				canvas.style.setProperty('--wsp-co-btn-txt', p.btn_txt);
				canvas.style.setProperty('--wsp-co-radius', (document.getElementById('wsp-co-radius').value || 14) + 'px');
				canvas.style.setProperty('--wsp-co-btn-radius', (document.getElementById('wsp-co-btn-rad').value || 10) + 'px');

				// Steps bar
				var stepsEl = document.getElementById('wsp-pv-steps');
				var maxStep = (mode === 'step_3_luxury') ? 3 : ((mode === 'step_2_express') ? 2 : 1);
				if (activePvStep > maxStep) activePvStep = maxStep;

				if (mode === 'step_2_express' || mode === 'step_3_luxury') {
					var defs = mode === 'step_3_luxury'
						? [d.step_1_title || 'Customer & Shipping', d.step_2_delivery || 'Delivery & Notes', d.step_3_payment || 'Payment']
						: [d.step_1_title || 'Customer & Shipping', d.step_2_payment || 'Payment & Complete'];
					stepsEl.innerHTML = defs.map(function(lbl, i){
						var n = i + 1;
						return '<button type="button" class="wsp-pv-step' + (n === activePvStep ? ' is-active' : '') + '" data-pv-step="' + n + '"><span class="wsp-pv-step-n">' + n + '</span><span>' + esc(lbl) + '</span></button>';
					}).join('');
					stepsEl.style.display = 'flex';
				} else {
					stepsEl.innerHTML = '';
					stepsEl.style.display = 'none';
					activePvStep = 1;
				}

				// Fields grid filtered by active step
				var showPay = (mode === 'modern_split' || mode === 'standard' || activePvStep === maxStep);
				var fBox = document.getElementById('wsp-pv-fields');
				var visibleFields = fields.filter(function(f){
					if (f.enabled !== 'yes') return false;
					if (mode === 'modern_split' || mode === 'standard') return true;
					if (mode === 'step_2_express') return activePvStep === 1;
					if (mode === 'step_3_luxury') return parseInt(f.step || 1, 10) === activePvStep;
					return true;
				});

				fBox.innerHTML = visibleFields.map(function(f){
					var lbl = getFieldLocVal(f, 'custom_lbl') || f.label;
					var ph  = getFieldLocVal(f, 'placeholder') || lbl;
					var req = f.required === 'yes' ? ' <span style="color:#dc2626;">*</span>' : '';
					var cls = 'wsp-pv-fld' + (f.width === 'half' ? ' is-half' : '');
					var ctrl = '<input type="' + esc(f.type === 'country' || f.type === 'state' ? 'text' : f.type) + '" placeholder="' + esc(ph) + '" readonly />';
					if (f.type === 'textarea') ctrl = '<textarea rows="2" placeholder="' + esc(ph) + '" readonly></textarea>';
					if (f.type === 'select') ctrl = '<select disabled><option>' + esc((f.options || 'Option 1').split(/[,|]/)[0].trim()) + '</option></select>';
					if (f.type === 'checkbox') ctrl = '<label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" disabled /> <span>' + esc(ph) + '</span></label>';
					return '<div class="' + cls + '"><label>' + esc(lbl) + req + '</label>' + ctrl + '</div>';
				}).join('');

				fBox.style.display = visibleFields.length ? 'grid' : 'none';
				document.getElementById('wsp-pv-form-title').textContent = showPay && !visibleFields.length ? (d.step_3_payment || 'Payment') : (d.step_1_title || 'Customer Details');
				document.getElementById('wsp-pv-payment-box').hidden = !showPay;
				document.getElementById('wsp-pv-cta').textContent = showPay ? (d.step_2_payment || 'Complete & Pay') : (getI18nVal('step_next_label') + (isRtl ? ' ←' : ' →'));

				// Summary options & Order Bump & Trust
				var showQty = document.getElementById('wsp-co-qty-ctrl').checked;
				document.querySelectorAll('[data-pv-qty]').forEach(function(el){ el.style.display = showQty ? 'inline-flex' : 'none'; });
				var cpnEl = document.getElementById('wsp-pv-cpn');
				cpnEl.style.display = document.getElementById('wsp-co-cpn-tgl').checked ? 'block' : 'none';
				cpnEl.textContent = d.coupon_prompt || 'Have a coupon?';

				var obOn = document.getElementById('wsp-co-ob-en').checked;
				var obEl = document.getElementById('wsp-pv-bump');
				obEl.style.display = obOn ? 'block' : 'none';
				document.getElementById('wsp-pv-bump-badge').textContent = getI18nVal('bump_badge');
				var pct = document.getElementById('wsp-co-ob-pct').value || '20';
				document.getElementById('wsp-pv-bump-desc').textContent = getI18nVal('bump_desc').replace('{discount}', pct);

				var trOn = document.getElementById('wsp-co-trust-en').checked;
				var trEl = document.getElementById('wsp-pv-trust');
				trEl.style.display = trOn ? 'flex' : 'none';
				trEl.innerHTML = [
					getI18nVal('trust_1'),
					getI18nVal('trust_2'),
					getI18nVal('trust_3')
				].filter(Boolean).map(function(t){ return '<span>✓ ' + esc(t) + '</span>'; }).join('');

				// Thank-You live preview values
				var tyBadgeEl = document.getElementById('wsp-ty-pv-badge');
				if (tyBadgeEl) {
					tyBadgeEl.textContent = getTyVal('ty_badge');
					document.getElementById('wsp-ty-pv-head').textContent = replaceTyVars(getTyVal('ty_headline'));
					document.getElementById('wsp-ty-pv-sub').textContent = replaceTyVars(getTyVal('ty_subtitle'));
					var pmMap = { de: 'Nachnahme', fr: 'Paiement à la livraison', fa: 'پرداخت هنگام تحویل', en: 'Cash on delivery' };
					document.getElementById('wsp-ty-pv-pm').textContent = pmMap[activeLang] || 'Cash on delivery';
					document.getElementById('wsp-ty-pv-steps').style.display = document.getElementById('wsp-ty-timeline').checked ? 'grid' : 'none';
					document.getElementById('wsp-ty-pv-s1').textContent = getTyVal('ty_step_1');
					document.getElementById('wsp-ty-pv-s2').textContent = getTyVal('ty_step_2');
					document.getElementById('wsp-ty-pv-s3').textContent = getTyVal('ty_step_3');
					var autoNote = (TY_DICTS[activeLang] && TY_DICTS[activeLang].ty_next_note_cod) || getTyVal('ty_next_note_default');
					var nextNote = document.getElementById('wsp-ty-auto-copy').checked ? autoNote : getTyVal('ty_next_note_default');
					document.getElementById('wsp-ty-pv-next').textContent = replaceTyVars(nextNote);
					var pCode = (document.getElementById('wsp-ty-promo-code').value || '').trim();
					var promoBox = document.getElementById('wsp-ty-pv-promo-box');
					promoBox.style.display = pCode ? 'block' : 'none';
					document.getElementById('wsp-ty-pv-promo-t').textContent = getTyVal('ty_promo_title');
					document.getElementById('wsp-ty-pv-promo-d').textContent = replaceTyVars(getTyVal('ty_promo_desc'));
					document.getElementById('wsp-ty-pv-promo-c').textContent = pCode || 'WELCOME10';
					document.getElementById('wsp-ty-pv-sup-box').style.display = document.getElementById('wsp-ty-support').checked ? 'block' : 'none';
					document.getElementById('wsp-ty-pv-sup-t').textContent = getTyVal('ty_support_title');
					document.getElementById('wsp-ty-pv-sup-b').textContent = getTyVal('ty_support_body');
					document.getElementById('wsp-ty-pv-sup-btn').textContent = getTyVal('ty_support_btn');
					document.getElementById('wsp-ty-pv-shop').textContent = getTyVal('ty_shop_btn');
					document.getElementById('wsp-ty-pv-ord').textContent = getTyVal('ty_orders_btn');
				}
			}

			// Field Builder events
			document.getElementById('wsp-cf-list').addEventListener('input', function(ev){
				var row = ev.target.closest('[data-cf-idx]');
				if (!row) return;
				var idx = parseInt(row.getAttribute('data-cf-idx'), 10);
				if (!fields[idx]) return;
				var i18nProp = ev.target.getAttribute('data-cf-i18n-prop');
				if (i18nProp) {
					if (!fields[idx].i18n || typeof fields[idx].i18n !== 'object') fields[idx].i18n = {};
					if (!fields[idx].i18n[activeLang]) fields[idx].i18n[activeLang] = {};
					fields[idx].i18n[activeLang][i18nProp] = ev.target.value;
					if (Object.keys(LANG_DICTS)[0] === activeLang) {
						fields[idx][i18nProp] = ev.target.value;
					}
					syncJson();
					renderLivePreview();
					return;
				}
				var prop = ev.target.getAttribute('data-cf-prop');
				if (!prop) return;
				if (ev.target.type === 'checkbox') {
					fields[idx][prop] = ev.target.checked ? 'yes' : 'no';
					row.classList.toggle('is-disabled', prop === 'enabled' && !ev.target.checked);
				} else {
					fields[idx][prop] = prop === 'step' ? parseInt(ev.target.value, 10) : ev.target.value;
				}
				syncJson();
				renderLivePreview();
			});

			document.getElementById('wsp-cf-list').addEventListener('click', function(ev){
				var row = ev.target.closest('[data-cf-idx]');
				if (!row) return;
				var idx = parseInt(row.getAttribute('data-cf-idx'), 10);
				var mv = ev.target.getAttribute('data-cf-move');
				if (mv) {
					var nxt = idx + parseInt(mv, 10);
					if (nxt >= 0 && nxt < fields.length) {
						var tmp = fields[idx]; fields[idx] = fields[nxt]; fields[nxt] = tmp;
						syncJson(); renderFieldBuilder(); renderLivePreview();
					}
				} else if (ev.target.getAttribute('data-cf-del')) {
					fields.splice(idx, 1);
					syncJson(); renderFieldBuilder(); renderLivePreview();
				}
			});

			document.getElementById('wsp-cf-add-btn').addEventListener('click', function(){
				var lbl = String(document.getElementById('wsp-cf-new-label').value || '').trim();
				if (!lbl) { document.getElementById('wsp-cf-new-label').focus(); return; }
				var slug = 'wsp_cf_' + lbl.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 24);
				if (slug === 'wsp_cf_') slug = 'wsp_cf_' + Date.now();
				var ph   = document.getElementById('wsp-cf-new-ph').value || '';
				var opts = document.getElementById('wsp-cf-new-opts').value || '';
				var i18nObj = {};
				i18nObj[activeLang] = { custom_lbl: lbl, placeholder: ph, options: opts };
				fields.push({
					key: slug + '_' + (fields.length + 1),
					label: lbl,
					custom_lbl: lbl,
					placeholder: ph,
					type: document.getElementById('wsp-cf-new-type').value || 'text',
					options: opts,
					width: document.getElementById('wsp-cf-new-width').value || 'half',
					step: parseInt(document.getElementById('wsp-cf-new-step').value || '1', 10),
					required: document.getElementById('wsp-cf-new-req').checked ? 'yes' : 'no',
					enabled: 'yes',
					builtin: 'no',
					i18n: i18nObj
				});
				document.getElementById('wsp-cf-new-label').value = '';
				document.getElementById('wsp-cf-new-ph').value = '';
				syncJson(); renderFieldBuilder(); renderLivePreview();
			});

			document.getElementById('wsp-pv-steps').addEventListener('click', function(ev){
				var b = ev.target.closest('[data-pv-step]');
				if (!b) return;
				activePvStep = parseInt(b.getAttribute('data-pv-step') || '1', 10);
				renderLivePreview();
			});

			document.getElementById('wsp-co-studio-form').addEventListener('input', renderLivePreview);
			document.getElementById('wsp-co-studio-form').addEventListener('change', renderLivePreview);

			renderFieldBuilder();
			renderLivePreview();
		})();
		</script>

		<?php
		Admin_Hub::render_surface_widgets_card(
			'checkout',
			array( 'wsp_checkout_builder' ),
			array(
				array(
					'code' => '[veltron_checkout]',
					'desc' => __( 'Render the multi-step Checkout Studio with order bump and custom fields.', 'wsp-elementor-product' ),
				),
				array(
					'code' => '[veltron_thank_you]',
					'desc' => __( 'Render the bespoke Order Confirmation & Receipt Studio on any page.', 'wsp-elementor-product' ),
				),
			)
		);
		?>
		</div>
		<?php
	}
}
