<?php
/**
 * Smart Cart Pairing, Auto-Replenish Queue, Multi-Tier Milestones & Conversion Engine.
 *
 * Powers the transformed Veltron Commerce Smart Cart experience:
 *  - Multi-signal 7-layer Smart Product Pairing engine (explicit Cross-Sells/Upsells,
 *    Custom Admin Pairing Rules without limits, Co-Purchase order history, Collection/Attribute/
 *    Category Complement set matching, Free-Shipping/Milestone gap closers, Sale & Bestseller signals).
 *  - Unlimited auto-replenishing suggestion queue (instant next-item replacement when a shopper
 *    adds or dismisses a pairing, with direct 1-click variant selection for variable products).
 *  - Multi-Tier Cart Reward Milestones (unlimited thresholds with Free Shipping, Auto %/Fixed
 *    Discounts & Auto Free Gift items).
 *  - 1-Click Eligible Store Coupons, Cart-Level Gift Wrapping Bridge, Order Note Session Sync,
 *    Total Savings Banner & Low-Stock Urgency Indicators.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Cart_Smart_Engine {

	const TRANSIENT_COPURCHASE = 'wsp_cart_copurchase_map_v1';
	const SESSION_DISMISSED     = 'wsp_cart_dismissed_pairs';
	const SESSION_SAVED_LATER   = 'wsp_cart_saved_for_later';
	const SESSION_GIFT_WRAP     = 'wsp_cart_gift_wrap_selection';
	const SESSION_ORDER_NOTE    = 'wsp_cart_order_note';
	const SESSION_CONFIRMED     = 'wsp_cart_confirmed';
	const AUTO_GIFT_META_KEY    = '_wsp_auto_milestone_gift';

	/**
	 * Per-request cache of active candidate scores.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $last_eval_cache = null;

	/**
	 * Bootstrap cart conversion hooks cleanly.
	 */
	public static function init(): void {
		add_action( 'woocommerce_new_order', array( __CLASS__, 'invalidate_copurchase_cache' ), 20 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'invalidate_copurchase_cache' ), 20 );

		if ( ! Luxury_Cart::is_enabled() ) {
			return;
		}

		// Import shared bag URL safely before template renders.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_import_shared_bag' ), 8 );

		// Sync automatic milestone free gifts & custom gift/milestone fees across Cart & Checkout.
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'sync_auto_free_gifts_and_prices' ), 15, 1 );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_cart_conversion_fees' ), 25, 1 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_cart_conversion_order_meta' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save_free_gift_order_item_meta' ), 20, 4 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_auto_gift_cart_item_badge' ), 20, 2 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'prefill_checkout_order_note' ), 10, 2 );
	}

	/**
	 * Clear cached co-purchase frequency table when new orders arrive.
	 */
	public static function invalidate_copurchase_cache(): void {
		delete_transient( self::TRANSIENT_COPURCHASE );
	}

	/**
	 * Read Smart Cart config safely.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_cart_admin_cfg(): array {
		return class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ? Luxury_Cart::get_admin_config() : array();
	}

	/**
	 * Multilingual smart UI strings (DE / FR / FA / EN) for conversion elements.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function strings(): array {
		static $dict = null;
		if ( null !== $dict ) {
			return $dict;
		}
		$dict = apply_filters(
			'wsp_cart_smart_strings',
			array(
				'pair_heading'           => array(
					'de' => 'Perfekt dazu passend',
					'fr' => 'Complétez votre sélection',
					'fa' => 'ست‌های پیشنهادی هوشمند برای سبد شما',
					'en' => 'Complete Your Set',
				),
				'pair_subtitle'          => array(
					'de' => 'Automatisch auf Ihren Warenkorb abgestimmt — ein Klick zum Hinzufügen',
					'fr' => 'Assortiments choisis selon votre panier — ajout en un clic',
					'fa' => 'انتخاب‌شده به‌صورت خودکار متناسب با محصولات سبد شما — افزودن با یک کلیک',
					'en' => 'Automatically matched to your bag — adds & refreshes in one click',
				),
				'tab_all'                => array( 'de' => 'Alle Matches', 'fr' => 'Tout voir', 'fa' => 'همه پیشنهادها', 'en' => 'All Matches' ),
				'tab_set'                => array( 'de' => 'Passendes Set', 'fr' => 'Assortiment', 'fa' => 'ست مکمل', 'en' => 'Complete Set' ),
				'tab_reward'             => array( 'de' => 'Vorteil sichern', 'fr' => 'Débloquer bonus', 'fa' => 'تکمیل پاداش', 'en' => 'Unlock Reward' ),
				'tab_bestseller'         => array( 'de' => 'Bestseller', 'fr' => 'Meilleures ventes', 'fa' => 'پرفروش‌ها', 'en' => 'Best Sellers' ),
				'reason_cross'           => array( 'de' => 'Perfektes Duo', 'fr' => 'Duo parfait', 'fa' => 'مکمل عالی', 'en' => 'Pairs Perfectly' ),
				'reason_rule'            => array( 'de' => 'Kuratierter Stil', 'fr' => 'Style assorti', 'fa' => 'ست پیشنهادی ویژه', 'en' => 'Curated Match' ),
				'reason_copurchase'      => array( 'de' => 'Oft zusammen gekauft', 'fr' => 'Souvent achetés ensemble', 'fa' => 'خرید همزمان مشتریان', 'en' => 'Bought Together' ),
				'reason_set'             => array( 'de' => 'Passt zu Ihrem Set', 'fr' => 'Complète votre ensemble', 'fa' => 'ست با کالای سبد شما', 'en' => 'Completes Your Set' ),
				'reason_style'           => array( 'de' => 'Gleiche Kollektion', 'fr' => 'Même collection', 'fa' => 'هم‌سبک و هم‌مجموعه', 'en' => 'Matches Your Style' ),
				'reason_shipping'        => array( 'de' => 'Gratis-Versand sichern', 'fr' => 'Livraison gratuite', 'fa' => 'ارسال رایگان را فعال کنید', 'en' => 'Unlocks Free Shipping' ),
				'reason_reward'          => array( 'de' => 'Nächsten Vorteil freischalten', 'fr' => 'Débloque la récompense', 'fa' => 'فعال‌سازی جایزه بعدی', 'en' => 'Unlocks Next Reward' ),
				'reason_bestseller'      => array( 'de' => 'Beliebte Wahl', 'fr' => 'Choix populaire', 'fa' => 'انتخاب محبوب', 'en' => 'Popular Choice' ),
				'add_instant'            => array( 'de' => '+ Hinzufügen', 'fr' => '+ Ajouter', 'fa' => '+ افزودن سریع', 'en' => '+ Quick Add' ),
				'dismiss_pair'           => array( 'de' => 'Nächsten Vorschlag zeigen', 'fr' => 'Voir une autre suggestion', 'fa' => 'نمایش پیشنهاد بعدی', 'en' => 'Show another match' ),
				'reset_dismissed'        => array( 'de' => 'Ausgeblendete zurücksetzen', 'fr' => 'Réafficher les suggestions', 'fa' => 'بازگردانی پیشنهادهای قبلی', 'en' => 'Reset hidden matches' ),
				'next_batch'             => array( 'de' => 'Weitere laden', 'fr' => 'Voir plus', 'fa' => 'پیشنهادهای بیشتر', 'en' => 'More Matches' ),
				'no_more_matches'        => array( 'de' => 'Alle passenden Artikel befinden sich bereits in Ihrem Warenkorb.', 'fr' => 'Tous les articles assortis sont déjà dans votre panier.', 'fa' => 'تمام گزینه‌های ست با سبد شما اکنون نمایش داده یا اضافه شده‌اند.', 'en' => 'All matched items have been explored for your current bag.' ),
				'booster_title'          => array( 'de' => 'Schneller Vorteil für Ihre Bestellung', 'fr' => 'Bonus rapide pour votre commande', 'fa' => 'تکمیل هوشمند مزایای سفارش', 'en' => 'Smart Order Booster' ),
				'booster_hint_ship'      => array( 'de' => 'Mit diesem passenden Artikel sichern Sie sich kostenlosen Versand:', 'fr' => 'Ajoutez cet article assorti pour obtenir la livraison gratuite :', 'fa' => 'با افزودن این مکمل ست، ارسال سفارش شما رایگان می‌شود:', 'en' => 'Add this matching piece to unlock free shipping:' ),
				'booster_hint_reward'    => array( 'de' => 'Mit diesem Artikel schalten Sie den nächsten Vorteil frei:', 'fr' => 'Ajoutez cet article pour débloquer votre prochain avantage :', 'fa' => 'با افزودن این مورد، جایزه/تخفیف بعدی سبد باز می‌شود:', 'en' => 'Add this piece to unlock your next reward:' ),
				'coupons_heading'        => array( 'de' => 'Verfügbare Vorteile für Sie', 'fr' => 'Codes promo disponibles', 'fa' => 'کدهای تخفیف آماده برای سبد شما', 'en' => 'Available Offers for Your Bag' ),
				'coupon_apply_chip'      => array( 'de' => 'Anwenden', 'fr' => 'Appliquer', 'fa' => 'اعمال آنی', 'en' => 'Apply' ),
				'coupon_applied_chip'    => array( 'de' => 'Aktiv', 'fr' => 'Appliqué', 'fa' => 'فعال شد', 'en' => 'Applied' ),
				'coupon_need_more'       => array( 'de' => 'Noch {remaining}', 'fr' => 'Encore {remaining}', 'fa' => '{remaining} تا فعال‌سازی', 'en' => 'Add {remaining}' ),
				'coupon_min_err'         => array( 'de' => 'Für „{code}“ fehlen noch {remaining} bis zum Mindestbestellwert ({min}).', 'fr' => 'Ajoutez encore {remaining} pour activer le code « {code} » (minimum {min}).', 'fa' => 'برای فعال‌سازی کد «{code}» تنها {remaining} تا حداقل مبلغ خرید ({min}) باقی مانده است.', 'en' => 'Add {remaining} more to unlock code "{code}" (minimum spend: {min}).' ),
				'coupon_zero_err'        => array( 'de' => 'Der Gutschein „{code}“ greift bei den aktuellen Artikeln nicht (z. B. bereits reduzierte Ware oder Mindestbestellwert).', 'fr' => 'Le code « {code} » ne s’applique pas aux articles actuels du panier.', 'fa' => 'کد تخفیف «{code}» برای کالاهای فعلی سبد یا با تخفیف‌های جاری قابل اعمال نیست.', 'en' => 'Code "{code}" cannot be applied to the current items in your bag.' ),
				'coupon_applied_msg'     => array( 'de' => 'Gutschein „{code}“ angewendet (−{discount}).', 'fr' => 'Code promo « {code} » appliqué (−{discount}).', 'fa' => 'کد تخفیف «{code}» با موفقیت اعمال شد (−{discount}).', 'en' => 'Coupon "{code}" applied (−{discount}).' ),
				'coupon_unmet_chip'      => array( 'de' => 'Bedingung offen', 'fr' => 'Non éligible', 'fa' => 'نیازمند تکمیل شرط', 'en' => 'Conditions unmet' ),
				'savings_badge'          => array( 'de' => 'Sie sparen bei dieser Bestellung insgesamt', 'fr' => 'Économie totale sur cette commande', 'fa' => 'سود و صرفه‌جویی کل شما در این خرید', 'en' => 'Total savings on this order' ),
				'low_stock_only'         => array( 'de' => 'Nur noch %d auf Lager', 'fr' => 'Plus que %d en stock', 'fa' => 'تنها %d عدد در انبار باقی مانده', 'en' => 'Only %d left in stock' ),
				'reserved_msg'           => array( 'de' => 'Ihre Auswahl ist reserviert für', 'fr' => 'Votre sélection est réservée pendant', 'fa' => 'محصولات سبد شما با قیمت فعلی رزرو شدند به مدت', 'ar' => 'تشكيلتك المختارة محجوزة لمدة', 'es' => 'Tu selección está reservada por', 'it' => 'La tua selezione è riservata per', 'nl' => 'Uw selectie is gereserveerd voor', 'tr' => 'Seçiminiz şu süre boyunca ayrıldı', 'pt' => 'A sua seleção está reservada por', 'pl' => 'Twój wybór jest zarezerwowany przez', 'ru' => 'Ваш выбор зарезервирован на', 'en' => 'Your curated selection is reserved for' ),
				'gift_wrap_card_title'   => array( 'de' => 'Als luxuriöses Geschenk verpacken', 'fr' => 'Offrir dans un coffret cadeau de luxe', 'fa' => 'ارسال با بسته‌بندی هدیه لوکس و کارت تبریک', 'en' => 'Add Luxury Gift Packaging & Card' ),
				'gift_wrap_card_sub'     => array( 'de' => 'Samtbox, Schleife & persönliche Grußkarte direkt im Paket', 'fr' => 'Coffret velours, ruban et mot personnalisé inclus', 'fa' => 'جعبه مخملی و کارت یادداشت اختصاصی برای کل سفارش', 'en' => 'Signature box, ribbon & personal message for your order' ),
				'gift_wrap_apply'        => array( 'de' => 'Geschenkverpackung hinzufügen', 'fr' => 'Ajouter l\'emballage cadeau', 'fa' => 'افزودن بسته‌بندی هدیه', 'en' => 'Include Gift Packaging' ),
				'gift_wrap_update'       => array( 'de' => 'Auswahl aktualisieren', 'fr' => 'Mettre à jour', 'fa' => 'به‌روزرسانی انتخاب', 'en' => 'Update Packaging' ),
				'gift_wrap_remove'       => array( 'de' => 'Entfernen', 'fr' => 'Retirer', 'fa' => 'حذف کادوپیچ', 'en' => 'Remove' ),
				'gift_wrap_msg_ph'       => array( 'de' => 'Ihre persönliche Nachricht (optional)...', 'fr' => 'Votre message personnel (optionnel)...', 'fa' => 'متن کارت تبریک یا یادداشت هدیه (اختیاری)...', 'en' => 'Write a personal gift message (optional)...' ),
				'order_note_toggle'      => array( 'de' => 'Bestellnotiz / Lieferhinweis hinzufügen', 'fr' => 'Ajouter une note de commande', 'fa' => 'افزودن یادداشت سفارش یا توضیحات ارسال', 'en' => 'Add Order / Delivery Note' ),
				'order_note_ph'          => array( 'de' => 'Besondere Wünsche für Ihre Bestellung...', 'fr' => 'Instructions particulières pour la livraison...', 'fa' => 'توضیحات دلخواه خود برای آماده‌سازی یا ارسال را بنویسید...', 'en' => 'Special instructions for packing or delivery...' ),
				'order_note_save'        => array( 'de' => 'Speichern', 'fr' => 'Enregistrer', 'fa' => 'ذخیره یادداشت', 'en' => 'Save Note' ),
				'order_note_saved'       => array( 'de' => 'Gespeichert', 'fr' => 'Enregistré', 'fa' => 'ذخیره شد', 'en' => 'Saved' ),
				'milestone_unlocked'     => array( 'de' => 'Freigeschaltet', 'fr' => 'Débloqué', 'fa' => 'فعال شد', 'en' => 'Unlocked' ),
				'milestone_away'         => array( 'de' => 'Noch {remaining} bis: {label}', 'fr' => 'Plus que {remaining} pour : {label}', 'fa' => 'تنها {remaining} تا دریافت: {label}', 'en' => 'Add {remaining} to unlock: {label}' ),
				'milestone_all_done'     => array( 'de' => 'Alle Bestellvorteile freigeschaltet', 'fr' => 'Tous les privilèges débloqués', 'fa' => 'تمام پاداش‌های ویژه سبد برای شما فعال شد', 'en' => 'All cart rewards unlocked' ),
				'free_gift_badge'        => array( 'de' => 'Gratis-Geschenk', 'fr' => 'Cadeau offert', 'fa' => 'هدیه رایگان سبد', 'en' => 'Complimentary Gift' ),
				'pts_short'              => array( 'de' => 'Pkt.', 'fr' => 'pts', 'fa' => 'امتیاز', 'en' => 'pts' ),
				'qty_in_pool'            => array( 'de' => 'Vorschläge', 'fr' => 'suggestions', 'fa' => 'پیشنهاد آماده', 'en' => 'matches ready' ),
				// Quick-View Modal, Minimal Carousel, Save for Later, Share Bag, Delivery & Estimator.
				'quick_view_btn'         => array( 'de' => 'Schnellansicht', 'fr' => 'Aperçu rapide', 'fa' => 'مشاهده جزئیات', 'en' => 'Quick View' ),
				'qv_specs'               => array( 'de' => 'Spezifikationen & Details', 'fr' => 'Caractéristiques', 'fa' => 'مشخصات و ویژگی‌ها', 'en' => 'Specifications & Details' ),
				'qv_specs_heading'       => array( 'de' => 'Spezifikationen & Details', 'fr' => 'Caractéristiques', 'fa' => 'مشخصات و ویژگی‌ها', 'en' => 'Specifications & Details' ),
				'qv_desc'                => array( 'de' => 'Produktbeschreibung', 'fr' => 'Description', 'fa' => 'توضیحات محصول', 'en' => 'Description' ),
				'qv_desc_heading'        => array( 'de' => 'Produktbeschreibung', 'fr' => 'Description', 'fa' => 'توضیحات محصول', 'en' => 'Description' ),
				'qv_in_stock'            => array( 'de' => 'Auf Lager — sofort versandfertig', 'fr' => 'En stock — prêt à expédier', 'fa' => 'موجود در انبار — آماده ارسال', 'en' => 'In Stock — Ready to Ship' ),
				'qv_out_stock'           => array( 'de' => 'Derzeit nicht vorrätig', 'fr' => 'Rupture de stock', 'fa' => 'ناموجود', 'en' => 'Out of Stock' ),
				'qv_out_of_stock'        => array( 'de' => 'Derzeit nicht vorrätig', 'fr' => 'Rupture de stock', 'fa' => 'ناموجود', 'en' => 'Out of Stock' ),
				'qv_variant_oos'         => array( 'de' => 'Diese Ausführung ist derzeit ausverkauft', 'fr' => 'Cette option est actuellement épuisée', 'fa' => 'این مدل/سایز در حال حاضر ناموجود است', 'en' => 'This option is currently out of stock' ),
				'qv_select_hint'         => array( 'de' => 'Bitte wählen Sie alle gewünschten Optionen aus', 'fr' => 'Veuillez sélectionner toutes les options', 'fa' => 'لطفاً تمام گزینه‌های محصول را انتخاب کنید', 'en' => 'Please select all product options' ),
				'qv_view_full'           => array( 'de' => 'Vollständige Produktseite ansehen', 'fr' => 'Voir la fiche complète', 'fa' => 'مشاهده صفحه کامل محصول', 'en' => 'View Full Product Page' ),
				'qv_reviews'             => array( 'de' => 'Bewertungen', 'fr' => 'avis', 'fa' => 'دیدگاه', 'en' => 'reviews' ),
				'qv_reviews_lbl'         => array( 'de' => 'Bewertungen', 'fr' => 'avis', 'fa' => 'دیدگاه', 'en' => 'reviews' ),
				'qv_update_bag'          => array( 'de' => 'Im Warenkorb aktualisieren', 'fr' => 'Mettre à jour dans le panier', 'fa' => 'به‌روزرسانی انتخاب در سبد', 'en' => 'Update Selection in Bag' ),
				'qv_choose_variant'      => array( 'de' => 'Option auswählen', 'fr' => 'Choisir une option', 'fa' => 'انتخاب گزینه', 'en' => 'Select option' ),
				'qv_earn_pts'            => array( 'de' => 'Sie sammeln', 'fr' => 'Vous gagnez', 'fa' => 'امتیاز دریافتی', 'en' => 'You earn' ),
				'qv_weight'              => array( 'de' => 'Gewicht', 'fr' => 'Poids', 'fa' => 'وزن', 'en' => 'Weight' ),
				'qv_dimensions'          => array( 'de' => 'Maße', 'fr' => 'Dimensions', 'fa' => 'ابعاد', 'en' => 'Dimensions' ),
				'save_for_later'         => array( 'de' => 'Für später merken', 'fr' => 'Mettre de côté', 'fa' => 'ذخیره برای بعد', 'en' => 'Save for later' ),
				'save_for_later_btn'     => array( 'de' => 'Für später merken', 'fr' => 'Mettre de côté', 'fa' => 'ذخیره برای بعد', 'en' => 'Save for later' ),
				'saved_title'            => array( 'de' => 'Für später gemerkt', 'fr' => 'Articles mis de côté', 'fa' => 'ذخیره‌شده برای خرید بعدی', 'en' => 'Saved for Later' ),
				'saved_later_heading'    => array( 'de' => 'Für später gemerkt', 'fr' => 'Articles mis de côté', 'fa' => 'ذخیره‌شده برای خرید بعدی', 'en' => 'Saved for Later' ),
				'remove_saved'           => array( 'de' => 'Aus Merkliste entfernen', 'fr' => 'Retirer', 'fa' => 'حذف از ذخیره‌ها', 'en' => 'Remove' ),
				'move_to_bag'            => array( 'de' => 'In den Warenkorb', 'fr' => 'Remettre au panier', 'fa' => 'بازگردانی به سبد', 'en' => 'Move to Bag' ),
				'share_bag'              => array( 'de' => 'Warenkorb teilen', 'fr' => 'Partager le panier', 'fa' => 'اشتراک‌گذاری سبد', 'en' => 'Share Bag' ),
				'share_bag_btn'          => array( 'de' => 'Warenkorb teilen', 'fr' => 'Partager le panier', 'fa' => 'اشتراک‌گذاری سبد', 'en' => 'Share Bag' ),
				'share_copied'           => array( 'de' => 'Warenkorb-Link kopiert', 'fr' => 'Lien du panier copié', 'fa' => 'لینک سبد کپی شد', 'en' => 'Bag link copied' ),
				'share_bag_copied'       => array( 'de' => 'Warenkorb-Link kopiert', 'fr' => 'Lien du panier copié', 'fa' => 'لینک سبد کپی شد', 'en' => 'Bag link copied' ),
				'est_delivery'           => array( 'de' => 'Voraussichtliche Lieferung', 'fr' => 'Livraison estimée', 'fa' => 'زمان تخمینی تحویل', 'en' => 'Estimated Delivery' ),
				'est_delivery_label'     => array( 'de' => 'Voraussichtliche Lieferung', 'fr' => 'Livraison estimée', 'fa' => 'زمان تخمینی تحویل', 'en' => 'Estimated Delivery' ),
				'est_delivery_range'     => array( 'de' => '%1$d–%2$d Werktage', 'fr' => '%1$d à %2$d jours ouvrés', 'fa' => '%1$d تا %2$d روز کاری', 'en' => '%1$d–%2$d business days' ),
				'shipping_est_btn'       => array( 'de' => 'Versandkosten berechnen', 'fr' => 'Estimer la livraison', 'fa' => 'محاسبه هزینه ارسال', 'en' => 'Estimate shipping' ),
				'ship_estimator_toggle'  => array( 'de' => 'Versandkosten berechnen', 'fr' => 'Estimer la livraison', 'fa' => 'محاسبه هزینه ارسال', 'en' => 'Estimate shipping' ),
				'shipping_est_country'   => array( 'de' => 'Land', 'fr' => 'Pays', 'fa' => 'کشور', 'en' => 'Country' ),
				'shipping_est_city'      => array( 'de' => 'Stadt', 'fr' => 'Ville', 'fa' => 'شهر', 'en' => 'City' ),
				'shipping_est_zip'       => array( 'de' => 'PLZ / Postleitzahl', 'fr' => 'Code postal', 'fa' => 'کد پستی', 'en' => 'Postcode / ZIP' ),
				'ship_postcode_ph'       => array( 'de' => 'PLZ / Postleitzahl', 'fr' => 'Code postal', 'fa' => 'کد پستی', 'en' => 'Postcode / ZIP' ),
				'shipping_est_update'    => array( 'de' => 'Aktualisieren', 'fr' => 'Calculer', 'fa' => 'محاسبه', 'en' => 'Update Shipping' ),
				'ship_calc_btn'          => array( 'de' => 'Aktualisieren', 'fr' => 'Calculer', 'fa' => 'محاسبه', 'en' => 'Update' ),
				'line_save'              => array( 'de' => 'Sie sparen %s', 'fr' => 'Économie : %s', 'fa' => 'سود شما: %s', 'en' => 'You save %s' ),
				'line_save_label'        => array( 'de' => 'Sie sparen', 'fr' => 'Économie :', 'fa' => 'سود شما:', 'en' => 'You save' ),
				'switch_variant'         => array( 'de' => 'Variante ändern', 'fr' => 'Changer l\'option', 'fa' => 'تغییر مدل/سایز', 'en' => 'Change option' ),
				'switch_variant_btn'     => array( 'de' => 'Variante ändern', 'fr' => 'Changer l\'option', 'fa' => 'تغییر مدل/سایز', 'en' => 'Change option' ),
				'carousel_prev'          => array( 'de' => 'Zurück', 'fr' => 'Précédent', 'fa' => 'قبلی', 'en' => 'Previous' ),
				'carousel_next'          => array( 'de' => 'Weiter', 'fr' => 'Suivant', 'fa' => 'بعدی', 'en' => 'Next' ),
				// Multistep Guided Cart & Pre-Checkout Confirmation Engine.
				'step_bag'               => array( 'de' => 'Warenkorb', 'fr' => 'Panier', 'fa' => 'سبد خرید', 'en' => 'Your Bag' ),
				'step_delivery'          => array( 'de' => 'Versand & Geschenk', 'fr' => 'Livraison & Cadeau', 'fa' => 'ارسال و هدیه', 'en' => 'Delivery & Gift' ),
				'step_rewards'           => array( 'de' => 'Vorteile & Gutscheine', 'fr' => 'Avantages & Codes', 'fa' => 'تخفیف و امتیاز', 'en' => 'Coupons & Rewards' ),
				'step_review'            => array( 'de' => 'Prüfen & Bestätigen', 'fr' => 'Vérifier & Valider', 'fa' => 'تایید نهایی', 'en' => 'Review & Confirm' ),
				'step_of_fmt'            => array( 'de' => 'Schritt %1$d von %2$d', 'fr' => 'Étape %1$d sur %2$d', 'fa' => 'مرحله %1$d از %2$d', 'en' => 'Step %1$d of %2$d' ),
				'step_progress_lbl'      => array( 'de' => 'Bestellfortschritt', 'fr' => 'Progression', 'fa' => 'پیشرفت تا پرداخت', 'en' => 'Checkout Readiness' ),
				'step_prev'              => array( 'de' => 'Zurück', 'fr' => 'Précédent', 'fa' => 'مرحله قبل', 'en' => 'Back' ),
				'step_next'              => array( 'de' => 'Weiter', 'fr' => 'Continuer', 'fa' => 'مرحله بعد', 'en' => 'Continue' ),
				'step_edit'              => array( 'de' => 'Ändern', 'fr' => 'Modifier', 'fa' => 'ویرایش', 'en' => 'Edit' ),
				'step_goto_review'       => array( 'de' => 'Zur Endprüfung', 'fr' => 'Voir le récapitulatif', 'fa' => 'بررسی و تایید نهایی', 'en' => 'Review Order' ),
				'step_confirm_checkout'  => array( 'de' => 'Bestätigen & zur Kasse', 'fr' => 'Confirmer et payer', 'fa' => 'تایید کامل و رفتن به پرداخت', 'en' => 'Confirm & Proceed to Payment' ),
				'quick_notes_lbl'        => array( 'de' => 'Schnellhinweise:', 'fr' => 'Notes rapides :', 'fa' => 'یادداشت‌های آماده با یک کلیک:', 'en' => 'Quick Notes:' ),
				'quick_note_1'           => array( 'de' => 'Bitte vor Lieferung anrufen', 'fr' => 'Appeler avant la livraison', 'fa' => 'لطفاً قبل از ارسال تماس بگیرید', 'en' => 'Please call before delivery' ),
				'quick_note_2'           => array( 'de' => 'Keine Rechnung ins Paket legen', 'fr' => 'Ne pas inclure la facture papier', 'fa' => 'فاکتور کاغذی داخل بسته نباشد (هدیه)', 'en' => 'Do not include paper invoice' ),
				'quick_note_3'           => array( 'de' => 'Vor der Tür abstellen (kontaktlos)', 'fr' => 'Déposer devant la porte', 'fa' => 'تحویل غیرحضوری درب منزل', 'en' => 'Leave at door (contactless)' ),
				'review_heading'         => array( 'de' => 'Endgültige Bestellübersicht', 'fr' => 'Récapitulatif avant paiement', 'fa' => 'مرور نهایی و تایید کامل پیش از پرداخت', 'en' => 'Final Order Review & Confirmation' ),
				'review_sub'             => array( 'de' => 'Bitte prüfen Sie alle Angaben vor dem Wechsel zur Kasse.', 'fr' => 'Vérifiez chaque détail avant de passer au paiement.', 'fa' => 'لطفاً جزئیات سبد، روش ارسال و تخفیف‌ها را بررسی و تایید کنید.', 'en' => 'Verify your items, delivery method, and discounts before entering checkout.' ),
				'review_items_lbl'       => array( 'de' => 'Ausgewählte Artikel', 'fr' => 'Articles sélectionnés', 'fa' => 'اقلام انتخاب‌شده', 'en' => 'Selected Items' ),
				'review_ship_lbl'        => array( 'de' => 'Versandart', 'fr' => 'Mode de livraison', 'fa' => 'روش ارسال', 'en' => 'Shipping Method' ),
				'review_gift_lbl'        => array( 'de' => 'Geschenkverpackung', 'fr' => 'Emballage cadeau', 'fa' => 'بسته‌بندی هدیه', 'en' => 'Gift Packaging' ),
				'review_note_lbl'        => array( 'de' => 'Bestellnotiz', 'fr' => 'Note de commande', 'fa' => 'یادداشت سفارش', 'en' => 'Order Note' ),
				'review_rewards_lbl'     => array( 'de' => 'Gutscheine & Rabatte', 'fr' => 'Codes & remises', 'fa' => 'تخفیف‌ها و کدها', 'en' => 'Coupons & Discounts' ),
				'review_ready_title'     => array( 'de' => 'Bestellprüfung', 'fr' => 'Contrôle de commande', 'fa' => 'وضعیت آمادگی ثبت سفارش', 'en' => 'Pre-Checkout Readiness Check' ),
				'review_stock_ok'        => array( 'de' => 'Alle Artikel verfügbar & reserviert', 'fr' => 'Tous les articles sont disponibles', 'fa' => 'موجودی تمام اقلام سبد تایید شد', 'en' => 'All items in stock & verified' ),
				'review_stock_warn'      => array( 'de' => 'Einige Artikel müssen geprüft werden', 'fr' => 'Certains articles nécessitent votre attention', 'fa' => 'برخی اقلام نیاز به بررسی موجودی دارند', 'en' => 'Check item quantities before continuing' ),
				'review_ship_ok'         => array( 'de' => 'Versand & Gesamtbetrag berechnet', 'fr' => 'Livraison et total calculés', 'fa' => 'روش ارسال و مبلغ نهایی محاسبه شد', 'en' => 'Shipping & final total calculated' ),
				'review_total_ok'        => array( 'de' => 'Sichere SSL-Weiterleitung bereit', 'fr' => 'Paiement SSL sécurisé prêt', 'fa' => 'اتصال امن به درگاه و تسویه‌حساب آماده است', 'en' => 'Encrypted checkout ready' ),
				'confirm_checkbox_text'  => array( 'de' => 'Ich habe meine Artikel, Versandart und den Endbetrag geprüft und bestätige den Übergang zur Kasse.', 'fr' => 'J\'ai vérifié mes articles, le mode de livraison et le total final, et je confirme le passage au paiement.', 'fa' => 'اقلام سبد، روش ارسال و مبلغ نهایی را بررسی و تایید می‌کنم و آماده انتقال به صفحه پرداخت هستم.', 'en' => 'I have reviewed my items, shipping option, and final total and confirm proceeding to payment.' ),
				'confirm_required_err'   => array( 'de' => 'Bitte bestätigen Sie zuerst die obige Prüfungsbox, bevor Sie zur Kasse gehen.', 'fr' => 'Veuillez cocher la case de confirmation ci-dessus avant de continuer.', 'fa' => 'لطفاً ابتدا تیک تایید نهایی سفارش را بزنید و سپس به پرداخت بروید.', 'en' => 'Please check the final confirmation box above before proceeding to payment.' ),
				'confirmed_redirecting'  => array( 'de' => 'Bestätigt! Weiterleitung zur Kasse...', 'fr' => 'Confirmé ! Redirection vers le paiement...', 'fa' => 'تایید شد! در حال انتقال به صفحه پرداخت...', 'en' => 'Confirmed! Redirecting to payment...' ),
				'none_selected'          => array( 'de' => 'Keine Angabe', 'fr' => 'Non défini', 'fa' => 'ثبت نشده', 'en' => 'None' ),
			)
		);
		return $dict;
	}

	/**
	 * Fetch a localized smart cart string.
	 */
	public static function t( string $key, string $lang = 'en' ): string {
		$lang = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
		if ( '' === $lang ) {
			$lang = 'en';
		}
		$dict = self::strings();
		if ( isset( $dict[ $key ][ $lang ] ) && '' !== $dict[ $key ][ $lang ] ) {
			return (string) $dict[ $key ][ $lang ];
		}
		return isset( $dict[ $key ]['en'] ) ? (string) $dict[ $key ]['en'] : '';
	}

	/**
	 * Read active smart pairing rules configured in Admin Hub or widget override (no upper count cap).
	 *
	 * @param array<string, mixed>|null $cfg Optional runtime cfg override.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_pairing_rules( ?array $cfg = null ): array {
		$adm_cfg = self::get_cart_admin_cfg();
		$src     = ( is_array( $cfg ) && ! empty( $cfg['pairing_rules'] ) && is_array( $cfg['pairing_rules'] ) ) ? $cfg : $adm_cfg;
		$rules   = isset( $src['pairing_rules'] ) && is_array( $src['pairing_rules'] ) ? $src['pairing_rules'] : array();
		$clean   = array();
		foreach ( $rules as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$src_cat  = absint( $r['source_cat'] ?? 0 );
			$tgt_cat  = absint( $r['target_cat'] ?? 0 );
			$src_prod = absint( $r['source_product'] ?? 0 );
			$tgt_prod = absint( $r['target_product'] ?? 0 );
			if ( ( $src_cat > 0 || $src_prod > 0 ) && ( $tgt_cat > 0 || $tgt_prod > 0 ) ) {
				$clean[] = array(
					'source_cat'     => $src_cat,
					'target_cat'     => $tgt_cat,
					'source_product' => $src_prod,
					'target_product' => $tgt_prod,
					'badge'          => sanitize_text_field( (string) ( $r['badge'] ?? '' ) ),
					'boost'          => max( 20, min( 300, absint( $r['boost'] ?? 125 ) ) ),
				);
			}
		}
		return $clean;
	}

	/**
	 * Read configured multi-step cart reward milestones (no artificial cap).
	 *
	 * @param array<string, mixed>      $free_ship_info Optional WooCommerce shipping zone free-ship threshold.
	 * @param array<string, mixed>|null $cfg            Optional runtime cfg override.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_milestones( array $free_ship_info = array(), ?array $cfg = null ): array {
		$adm_cfg = self::get_cart_admin_cfg();
		$src     = ( is_array( $cfg ) && ! empty( $cfg['milestones'] ) && is_array( $cfg['milestones'] ) ) ? $cfg : $adm_cfg;
		$raw     = isset( $src['milestones'] ) && is_array( $src['milestones'] ) ? $src['milestones'] : array();
		$parsed  = array();

		foreach ( $raw as $idx => $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$amount = max( 0.0, (float) ( $m['amount'] ?? 0 ) );
			$type   = sanitize_key( (string) ( $m['type'] ?? 'free_shipping' ) );
			if ( ! in_array( $type, array( 'free_shipping', 'discount_percent', 'discount_fixed', 'free_gift', 'badge_only' ), true ) ) {
				$type = 'badge_only';
			}
			$value      = max( 0.0, (float) ( $m['value'] ?? 0 ) );
			$gift_pid   = absint( $m['gift_product_id'] ?? 0 );
			$label      = sanitize_text_field( (string) ( $m['label'] ?? '' ) );
			if ( $amount <= 0 ) {
				continue;
			}
			$parsed[] = array(
				'id'              => sanitize_key( (string) ( $m['id'] ?? 'ms_' . $idx ) ),
				'amount'          => $amount,
				'type'            => $type,
				'value'           => $value,
				'gift_product_id' => $gift_pid,
				'label'           => $label,
			);
		}

		// Ensure free-shipping milestone exists automatically if shipping threshold > 0 and no free_shipping tier defined.
		$ship_thresh = (float) ( $free_ship_info['threshold'] ?? 0 );
		if ( $ship_thresh > 0 ) {
			$has_ship = false;
			foreach ( $parsed as $m ) {
				if ( 'free_shipping' === $m['type'] ) {
					$has_ship = true;
					break;
				}
			}
			if ( ! $has_ship ) {
				$parsed[] = array(
					'id'              => 'auto_free_ship',
					'amount'          => $ship_thresh,
					'type'            => 'free_shipping',
					'value'           => 0.0,
					'gift_product_id' => 0,
					'label'           => '',
				);
			}
		}

		usort(
			$parsed,
			static function ( $a, $b ) {
				return $a['amount'] <=> $b['amount'];
			}
		);
		return $parsed;
	}

	/**
	 * Evaluate progress against all cart milestones for a given cart subtotal amount.
	 *
	 * @param float                $cart_amount     Current subtotal eligible for milestones.
	 * @param array<string, mixed> $free_ship_info  Free shipping settings.
	 * @param string               $lang            Active 2-letter language.
	 * @param bool                 $free_ship_cpn   Whether free shipping coupon is applied.
	/**
	 * Evaluate progress against all cart milestones for a given cart subtotal amount.
	 *
	 * @param float                     $cart_amount     Current subtotal eligible for milestones.
	 * @param array<string, mixed>      $free_ship_info  Free shipping settings.
	 * @param string                    $lang            Active 2-letter language.
	 * @param bool                      $free_ship_cpn   Whether free shipping coupon is applied.
	 * @param array<string, mixed>|null $cfg             Optional widget/runtime config override.
	 * @return array<string, mixed>
	 */
	public static function evaluate_milestones( float $cart_amount, array $free_ship_info = array(), string $lang = 'en', bool $free_ship_cpn = false, ?array $cfg = null ): array {
		$milestones = self::get_milestones( $free_ship_info, $cfg );
		if ( empty( $milestones ) ) {
			return array( 'enabled' => false, 'steps' => array() );
		}

		$max_amount = max( 1.0, (float) end( $milestones )['amount'] );
		$steps      = array();
		$next_step  = null;
		$unlocked   = array();

		foreach ( $milestones as $m ) {
			$reached = ( $cart_amount >= $m['amount'] ) || ( 'free_shipping' === $m['type'] && $free_ship_cpn );
			$label   = $m['label'];
			if ( '' === $label ) {
				if ( 'free_shipping' === $m['type'] ) {
					$label = self::t( 'reason_shipping', $lang );
				} elseif ( 'discount_percent' === $m['type'] ) {
					$label = rtrim( rtrim( number_format( $m['value'], 1, '.', '' ), '0' ), '.' ) . '% ' . Luxury_Cart::i18n( 'discount', $lang );
				} elseif ( 'discount_fixed' === $m['type'] ) {
					$label = html_entity_decode( wp_strip_all_tags( function_exists( 'wc_price' ) ? (string) wc_price( $m['value'] ) : (string) $m['value'] ), ENT_QUOTES, 'UTF-8' ) . ' ' . Luxury_Cart::i18n( 'discount', $lang );
				} elseif ( 'free_gift' === $m['type'] ) {
					$label = self::t( 'free_gift_badge', $lang );
				} else {
					$label = 'VIP';
				}
			}

			$step = array(
				'id'              => $m['id'],
				'amount'          => $m['amount'],
				'type'            => $m['type'],
				'value'           => $m['value'],
				'gift_product_id' => $m['gift_product_id'],
				'label'           => $label,
				'reached'         => $reached,
				'remaining'       => max( 0.0, $m['amount'] - $cart_amount ),
				'pos_percent'     => (int) min( 100, max( 5, round( ( $m['amount'] / $max_amount ) * 100 ) ) ),
			);
			$steps[] = $step;
			if ( $reached ) {
				$unlocked[] = $step;
			} elseif ( null === $next_step ) {
				$next_step = $step;
			}
		}

		$overall_pct = (int) min( 100, max( 0, floor( ( $cart_amount / $max_amount ) * 100 ) ) );
		if ( null === $next_step ) {
			$overall_pct = 100;
		}

		return array(
			'enabled'     => true,
			'steps'       => $steps,
			'next'        => $next_step,
			'unlocked'    => $unlocked,
			'percent'     => $overall_pct,
			'max_amount'  => $max_amount,
			'cart_amount' => $cart_amount,
		);
	}

	/**
	 * Automatically sync unlocked free gift items when cart totals recalculate.
	 *
	 * @param \WC_Cart $cart WooCommerce cart instance.
	 */
	public static function sync_auto_free_gifts_and_prices( $cart ): void {
		if ( ! ( $cart instanceof \WC_Cart ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}

		// Re-zero price on any existing auto milestone free gifts already in cart.
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item[ self::AUTO_GIFT_META_KEY ] ) && ! empty( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
				$item['data']->set_price( 0 );
			}
		}

		static $syncing = false;
		if ( $syncing ) {
			return;
		}
		$syncing = true;

		try {
			$cfg = self::get_cart_admin_cfg();
			if ( 'yes' !== ( $cfg['enable_milestones'] ?? 'yes' ) ) {
				$syncing = false;
				return;
			}

			// Compute eligible non-gift cart subtotal.
			$non_gift_subtotal = 0.0;
			$existing_gifts    = array();
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( ! empty( $item[ self::AUTO_GIFT_META_KEY ] ) ) {
					$pid = absint( $item['product_id'] ?? 0 );
					if ( $pid > 0 ) {
						$existing_gifts[ $pid ] = $key;
					}
					continue;
				}
				if ( ! empty( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
					$line_price = (float) $item['data']->get_price() * max( 1, (int) $item['quantity'] );
					$non_gift_subtotal += $line_price;
				}
			}

			$wanted_gift_pids = array();
			if ( $non_gift_subtotal > 0 ) {
				foreach ( self::get_milestones() as $m ) {
					if ( 'free_gift' === $m['type'] && $m['gift_product_id'] > 0 && $non_gift_subtotal >= $m['amount'] ) {
						$pid = $m['gift_product_id'];
						if ( function_exists( 'pll_get_post' ) ) {
							$tr = pll_get_post( $pid, Luxury_Cart::current_lang() );
							if ( $tr ) {
								$pid = absint( $tr );
							}
						}
						$wanted_gift_pids[ $pid ] = true;
					}
				}
			}

			// Remove auto-gifts whose threshold is no longer met.
			foreach ( $existing_gifts as $pid => $ckey ) {
				if ( empty( $wanted_gift_pids[ $pid ] ) ) {
					$cart->remove_cart_item( $ckey );
				}
			}

			// Add unlocked auto-gifts not yet present.
			foreach ( array_keys( $wanted_gift_pids ) as $pid ) {
				if ( isset( $existing_gifts[ $pid ] ) ) {
					continue;
				}
				$p = wc_get_product( $pid );
				if ( $p && $p->is_purchasable() && $p->is_in_stock() ) {
					$cart->add_to_cart(
						$pid,
						1,
						0,
						array(),
						array(
							self::AUTO_GIFT_META_KEY => 1,
						)
					);
				}
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::record_diagnostic_error( $e, 'Cart_Smart_Engine::sync_auto_free_gifts' );
			}
		}

		$syncing = false;
	}

	/**
	 * Apply unlocked milestone discount fees + Cart-Level Luxury Gift Wrap fee.
	 *
	 * @param \WC_Cart $cart WooCommerce cart instance.
	 */
	public static function apply_cart_conversion_fees( $cart ): void {
		if ( ! ( $cart instanceof \WC_Cart ) || ( is_admin() && ! wp_doing_ajax() ) || $cart->is_empty() ) {
			return;
		}
		$cfg  = self::get_cart_admin_cfg();
		$lang = Luxury_Cart::current_lang();

		// 1. Cart-Level Gift Wrapping fee (validated strictly server-side from Gift_Wrapping config).
		if ( 'yes' === ( $cfg['show_cart_gift_wrap'] ?? 'yes' ) && class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled() ) {
			$gw_sel = self::get_cart_gift_wrap_session();
			if ( ! empty( $gw_sel['enabled'] ) ) {
				$fee_info = self::resolve_cart_gift_wrap_fee( $gw_sel, $lang );
				if ( $fee_info['total'] > 0 ) {
					$cart->add_fee( $fee_info['fee_label'], $fee_info['total'], true );
				}
			}
		}

		// 2. Highest unlocked milestone discount (negative fee).
		if ( 'yes' === ( $cfg['enable_milestones'] ?? 'yes' ) ) {
			$subtotal = (float) $cart->get_displayed_subtotal();
			$best_off = 0.0;
			$best_lbl = '';
			foreach ( self::get_milestones() as $m ) {
				if ( $subtotal < $m['amount'] ) {
					continue;
				}
				$off = 0.0;
				if ( 'discount_percent' === $m['type'] && $m['value'] > 0 ) {
					$off = round( ( $subtotal * min( 95.0, $m['value'] ) ) / 100.0, wc_get_price_decimals() );
				} elseif ( 'discount_fixed' === $m['type'] && $m['value'] > 0 ) {
					$off = min( $subtotal, (float) $m['value'] );
				}
				if ( $off > $best_off ) {
					$best_off = $off;
					$best_lbl = $m['label'] !== '' ? $m['label'] : Luxury_Cart::i18n( 'discount', $lang );
				}
			}
			if ( $best_off > 0 ) {
				$cart->add_fee( $best_lbl, -$best_off, false );
			}
		}
	}

	/**
	 * Display badge inside Cart item row for automatically unlocked free gifts.
	 *
	 * @param array<int, array<string, string>> $item_data Existing item metadata.
	 * @param array<string, mixed>              $cart_item Cart item array.
	 * @return array<int, array<string, string>>
	 */
	public static function display_auto_gift_cart_item_badge( array $item_data, array $cart_item ): array {
		if ( ! empty( $cart_item[ self::AUTO_GIFT_META_KEY ] ) ) {
			$lang = Luxury_Cart::current_lang();
			$item_data[] = array(
				'key'   => self::t( 'free_gift_badge', $lang ),
				'value' => self::t( 'milestone_unlocked', $lang ),
			);
		}
		return $item_data;
	}

	/**
	 * Save auto-gift flag onto Checkout order line items.
	 */
	public static function save_free_gift_order_item_meta( $item, $cart_item_key, $values, $order ): void {
		try {
			if ( ! empty( $values[ self::AUTO_GIFT_META_KEY ] ) && is_object( $item ) && method_exists( $item, 'add_meta_data' ) ) {
				$item->add_meta_data( self::AUTO_GIFT_META_KEY, '1', true );
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'error_log' ) ) {
				error_log( '[Veltron Smart Cart] save_free_gift_order_item_meta error: ' . $e->getMessage() );
			}
		}
	}

	/**
	 * Persist Cart Gift Wrap metadata onto order when placed at Checkout.
	 */
	public static function save_cart_conversion_order_meta( $order, $data ): void {
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		try {
			$gw = self::get_cart_gift_wrap_session();
			if ( ! empty( $gw['enabled'] ) ) {
				$fee_info = self::resolve_cart_gift_wrap_fee( $gw, Luxury_Cart::current_lang() );
				$order->update_meta_data( '_wsp_cart_gift_wrap', $fee_info );
				if ( '' !== (string) $fee_info['message'] ) {
					$order->add_order_note(
						sprintf(
							/* translators: 1: box/card summary, 2: personal gift message */
							__( 'Cart Gift Packaging (%1$s) — Message: %2$s', 'wsp-elementor-product' ),
							$fee_info['fee_label'],
							$fee_info['message']
						)
					);
				}
			}
			self::clear_cart_gift_wrap_session();

			if ( self::get_cart_confirmed_session() ) {
				$order->update_meta_data( '_wsp_cart_confirmed', 'yes' );
				self::set_cart_confirmed_session( false );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Cart_Smart_Engine::save_cart_conversion_order_meta' );
			}
		}
	}

	/**
	 * Pre-fill Checkout order comments field with customer note saved in Cart.
	 *
	 * @param mixed  $value Current checkout field value.
	 * @param string $input Field name.
	 * @return mixed
	 */
	public static function prefill_checkout_order_note( $value, string $input ) {
		if ( 'order_comments' === $input && empty( $value ) ) {
			$note = self::get_order_note_session();
			if ( '' !== $note ) {
				return $note;
			}
		}
		return $value;
	}

	/**
	 * Read & write session dismissed pair IDs cleanly.
	 *
	 * @return int[]
	 */
	public static function get_dismissed_ids(): array {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			$list = WC()->session->get( self::SESSION_DISMISSED, array() );
			return is_array( $list ) ? array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) ) : array();
		}
		return array();
	}

	public static function add_dismissed_id( int $product_id ): void {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}
		$list   = self::get_dismissed_ids();
		$list[] = $product_id;
		WC()->session->set( self::SESSION_DISMISSED, array_values( array_unique( $list ) ) );
	}

	public static function clear_dismissed_ids(): void {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			WC()->session->set( self::SESSION_DISMISSED, array() );
		}
	}

	public static function get_order_note_session(): string {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			return (string) WC()->session->get( self::SESSION_ORDER_NOTE, '' );
		}
		return '';
	}

	public static function set_order_note_session( string $note ): void {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			WC()->session->set( self::SESSION_ORDER_NOTE, sanitize_textarea_field( $note ) );
		}
	}

	public static function get_cart_confirmed_session(): bool {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			return 'yes' === (string) WC()->session->get( self::SESSION_CONFIRMED, 'no' );
		}
		return false;
	}

	public static function set_cart_confirmed_session( bool $confirmed ): void {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			WC()->session->set( self::SESSION_CONFIRMED, $confirmed ? 'yes' : 'no' );
		}
	}

	/**
	 * Pre-built 1-click courier/packaging quick notes.
	 *
	 * @return string[]
	 */
	public static function get_quick_note_chips( string $lang ): array {
		return array(
			self::t( 'quick_note_1', $lang ),
			self::t( 'quick_note_2', $lang ),
			self::t( 'quick_note_3', $lang ),
		);
	}

	/**
	 * Read/set/clear Cart-level Luxury Gift Wrap selection in WC session.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_cart_gift_wrap_session(): array {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			$raw = WC()->session->get( self::SESSION_GIFT_WRAP, array() );
			return is_array( $raw ) ? $raw : array();
		}
		return array();
	}

	public static function set_cart_gift_wrap_session( string $box_id, string $card_id, string $message ): void {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}
		WC()->session->set(
			self::SESSION_GIFT_WRAP,
			array(
				'enabled' => true,
				'box_id'  => sanitize_text_field( $box_id ),
				'card_id' => sanitize_text_field( $card_id ),
				'message' => sanitize_textarea_field( $message ),
			)
		);
	}

	public static function clear_cart_gift_wrap_session(): void {
		if ( function_exists( 'WC' ) && WC() && WC()->session ) {
			WC()->session->set( self::SESSION_GIFT_WRAP, array() );
		}
	}

	/**
	 * Resolve authoritative price and localized labels for selected Cart Gift Wrap.
	 *
	 * @param array<string, mixed> $sel  Session selection.
	 * @param string               $lang Active language.
	 * @return array<string, mixed>
	 */
	public static function resolve_cart_gift_wrap_fee( array $sel, string $lang = 'en' ): array {
		$out = array(
			'enabled'    => false,
			'box_id'     => '',
			'box_title'  => '',
			'box_price'  => 0.0,
			'card_id'    => '',
			'card_title' => '',
			'card_price' => 0.0,
			'message'    => '',
			'total'      => 0.0,
			'fee_label'  => __( 'Luxury Gift Packaging', 'wsp-elementor-product' ),
		);
		if ( empty( $sel['enabled'] ) || ! class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ) {
			return $out;
		}
		$gw_cfg = Gift_Wrapping::get_config();
		$boxes  = is_array( $gw_cfg['boxes'] ?? null ) ? $gw_cfg['boxes'] : array();
		$cards  = is_array( $gw_cfg['cards'] ?? null ) ? $gw_cfg['cards'] : array();

		$box = null;
		foreach ( $boxes as $b ) {
			if ( ! empty( $b['active'] ) && (string) ( $b['id'] ?? '' ) === (string) ( $sel['box_id'] ?? '' ) ) {
				$box = $b;
				break;
			}
		}
		if ( null === $box && ! empty( $boxes ) ) {
			foreach ( $boxes as $b ) {
				if ( ! empty( $b['active'] ) ) {
					$box = $b;
					break;
				}
			}
		}
		if ( $box ) {
			$out['enabled']   = true;
			$out['box_id']    = (string) $box['id'];
			$out['box_title'] = Gift_Wrapping::get_localized_item_text( $box, 'title', $lang );
			$out['box_price'] = max( 0.0, (float) ( $box['price'] ?? 0 ) );
		}

		$card = null;
		if ( ! empty( $sel['card_id'] ) ) {
			foreach ( $cards as $c ) {
				if ( ! empty( $c['active'] ) && (string) ( $c['id'] ?? '' ) === (string) $sel['card_id'] ) {
					$card = $c;
					break;
				}
			}
		}
		if ( $card ) {
			$out['enabled']    = true;
			$out['card_id']    = (string) $card['id'];
			$out['card_title'] = Gift_Wrapping::get_localized_item_text( $card, 'title', $lang );
			$out['card_price'] = max( 0.0, (float) ( $card['price'] ?? 0 ) );
		}

		$max_len        = max( 40, min( 600, (int) ( $gw_cfg['max_message_len'] ?? 250 ) ) );
		$msg            = trim( (string) ( $sel['message'] ?? '' ) );
		$out['message'] = function_exists( 'mb_substr' ) ? mb_substr( $msg, 0, $max_len ) : substr( $msg, 0, $max_len );
		$out['total']   = round( $out['box_price'] + $out['card_price'], 2 );

		$parts = array_filter( array( $out['box_title'], $out['card_title'] ) );
		if ( ! empty( $parts ) ) {
			$out['fee_label'] = __( 'Gift Packaging:', 'wsp-elementor-product' ) . ' ' . implode( ' + ', $parts );
		}
		return $out;
	}

	/**
	 * Build Cart Gift Wrap UI payload (active boxes, cards & current state).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_cart_gift_wrap_ui_data( string $lang = 'en' ): array {
		if ( ! class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) || ! Gift_Wrapping::is_enabled() ) {
			return array( 'available' => false );
		}
		$gw_cfg = Gift_Wrapping::get_config();
		$boxes  = array();
		foreach ( (array) ( $gw_cfg['boxes'] ?? array() ) as $b ) {
			if ( empty( $b['active'] ) ) {
				continue;
			}
			$price   = max( 0.0, (float) ( $b['price'] ?? 0 ) );
			$boxes[] = array(
				'id'         => (string) ( $b['id'] ?? '' ),
				'title'      => Gift_Wrapping::get_localized_item_text( $b, 'title', $lang ),
				'price'      => $price,
				'price_html' => $price > 0 && function_exists( 'wc_price' ) ? '+' . Plugin::clean_price_text( (string) wc_price( $price ) ) : Luxury_Cart::i18n( 'shipping_free', $lang ),
				'image'      => Gift_Wrapping::get_item_image_url( $b, 'box' ),
			);
		}
		$cards = array();
		if ( 'yes' === ( $gw_cfg['allow_cards'] ?? 'yes' ) ) {
			foreach ( (array) ( $gw_cfg['cards'] ?? array() ) as $c ) {
				if ( empty( $c['active'] ) ) {
					continue;
				}
				$price   = max( 0.0, (float) ( $c['price'] ?? 0 ) );
				$cards[] = array(
					'id'         => (string) ( $c['id'] ?? '' ),
					'title'      => Gift_Wrapping::get_localized_item_text( $c, 'title', $lang ),
					'price'      => $price,
					'price_html' => $price > 0 && function_exists( 'wc_price' ) ? '+' . Plugin::clean_price_text( (string) wc_price( $price ) ) : Luxury_Cart::i18n( 'shipping_free', $lang ),
					'image'      => Gift_Wrapping::get_item_image_url( $c, 'card' ),
				);
			}
		}
		if ( empty( $boxes ) && empty( $cards ) ) {
			return array( 'available' => false );
		}
		$sel      = self::get_cart_gift_wrap_session();
		$resolved = ! empty( $sel['enabled'] ) ? self::resolve_cart_gift_wrap_fee( $sel, $lang ) : array( 'enabled' => false );

		return array(
			'available'     => true,
			'boxes'         => $boxes,
			'cards'         => $cards,
			'allow_message' => 'yes' === ( $gw_cfg['allow_message'] ?? 'yes' ),
			'selection'     => $resolved,
		);
	}

	/**
	 * Build co-purchase frequency matrix from recent completed/processing orders (cached 6 hours).
	 *
	 * @return array<int, array<int, int>> Map of product_id => [partner_product_id => co_occurrence_count]
	 */
	public static function get_copurchase_map(): array {
		$cached = get_transient( self::TRANSIENT_COPURCHASE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$map = array();
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $map;
		}

		try {
			$order_ids = wc_get_orders(
				array(
					'status'  => array( 'wc-completed', 'wc-processing' ),
					'limit'   => 180,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
			foreach ( (array) $order_ids as $oid ) {
				$order = wc_get_order( $oid );
				if ( ! $order ) {
					continue;
				}
				$pids = array();
				foreach ( $order->get_items() as $item ) {
					if ( method_exists( $item, 'get_product_id' ) ) {
						$pid = absint( $item->get_product_id() );
						if ( $pid > 0 ) {
							$pids[ $pid ] = true;
						}
					}
				}
				$unique = array_keys( $pids );
				$count  = count( $unique );
				if ( $count < 2 || $count > 16 ) {
					continue;
				}
				for ( $i = 0; $i < $count; $i++ ) {
					$a = $unique[ $i ];
					for ( $j = 0; $j < $count; $j++ ) {
						if ( $i === $j ) {
							continue;
						}
						$b = $unique[ $j ];
						if ( ! isset( $map[ $a ][ $b ] ) ) {
							$map[ $a ][ $b ] = 0;
						}
						$map[ $a ][ $b ]++;
					}
				}
			}
			// Keep top 20 co-purchased partners per product so transient stays compact.
			foreach ( $map as $pid => $partners ) {
				arsort( $partners );
				$map[ $pid ] = array_slice( $partners, 0, 20, true );
			}
			set_transient( self::TRANSIENT_COPURCHASE, $map, 6 * HOUR_IN_SECONDS );
		} catch ( \Throwable $e ) {
			return array();
		}
		return $map;
	}

	/**
	 * Extract normalized semantic word tokens from a product title for collection/model matching.
	 *
	 * @param string $title Product title.
	 * @return string[]
	 */
	public static function extract_title_tokens( string $title ): array {
		static $stop = array(
			'the', 'and', 'for', 'with', 'from', 'set', 'new', 'pro', 'der', 'die', 'das', 'und', 'mit', 'für',
			'aus', 'von', 'les', 'des', 'une', 'pour', 'avec', 'dans', 'par', 'sans', 'edition', 'collection',
			'classic', 'luxury', 'style', 'piece', 'item', 'size', 'color', 'و', 'در', 'با', 'از', 'برای', 'مدل', 'طرح',
		);
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
		$clean = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $lower );
		$parts = preg_split( '/\s+/u', trim( (string) $clean ) );
		$out   = array();
		foreach ( (array) $parts as $w ) {
			$len = function_exists( 'mb_strlen' ) ? mb_strlen( $w, 'UTF-8' ) : strlen( $w );
			if ( $len >= 3 && ! in_array( $w, $stop, true ) && ! ctype_digit( $w ) ) {
				$out[] = $w;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Pure multi-signal candidate scoring function (unit-testable offline & used at runtime).
	 *
	 * @param array<string, mixed> $cand        Candidate profile {id, price, cats[], tags[], attrs[], tokens[], sales, on_sale, featured}.
	 * @param array<string, mixed> $cart_ctx    Cart profile {product_ids[], cross_sell_ids[], upsell_ids[], copurchase_scores[], cat_ids[], leaf_cat_ids[], tag_ids[], attrs[], tokens[], next_gap, rules[]}.
	 * @return array{score: int, reason_key: string, categories: string[]}
	 */
	public static function score_candidate( array $cand, array $cart_ctx ): array {
		$pid       = (int) ( $cand['id'] ?? 0 );
		$price     = (float) ( $cand['price'] ?? 0 );
		$cats      = array_map( 'intval', (array) ( $cand['cats'] ?? array() ) );
		$leaf_cats = array_map( 'intval', (array) ( $cand['leaf_cats'] ?? $cats ) );
		$tags      = array_map( 'intval', (array) ( $cand['tags'] ?? array() ) );
		$attrs     = array_map( 'strval', (array) ( $cand['attrs'] ?? array() ) );
		$tokens    = array_map( 'strval', (array) ( $cand['tokens'] ?? array() ) );

		$score      = 0;
		$reason_key = 'reason_bestseller';
		$buckets    = array();

		// 1. Explicit WooCommerce Cross-Sells.
		if ( in_array( $pid, (array) ( $cart_ctx['cross_sell_ids'] ?? array() ), true ) ) {
			$score      += 145;
			$reason_key = 'reason_cross';
			$buckets[]  = 'set';
		}

		// 2. Explicit Custom Admin Pairing Rules (unlimited).
		foreach ( (array) ( $cart_ctx['rules'] ?? array() ) as $rule ) {
			$src_match = ( ! empty( $rule['source_product'] ) && in_array( (int) $rule['source_product'], (array) ( $cart_ctx['product_ids'] ?? array() ), true ) )
				|| ( ! empty( $rule['source_cat'] ) && in_array( (int) $rule['source_cat'], (array) ( $cart_ctx['cat_ids'] ?? array() ), true ) );
			if ( ! $src_match ) {
				continue;
			}
			$tgt_match = ( ! empty( $rule['target_product'] ) && (int) $rule['target_product'] === $pid )
				|| ( ! empty( $rule['target_cat'] ) && in_array( (int) $rule['target_cat'], $cats, true ) );
			if ( $tgt_match ) {
				$boost      = max( 40, (int) ( $rule['boost'] ?? 125 ) );
				$score     += $boost;
				$reason_key = 'reason_rule';
				$buckets[]  = 'set';
				break;
			}
		}

		// 3. Real Co-Purchase Order History.
		$cp_map = (array) ( $cart_ctx['copurchase_scores'] ?? array() );
		if ( ! empty( $cp_map[ $pid ] ) ) {
			$cp_bonus = min( 125, 55 + ( (int) $cp_map[ $pid ] * 18 ) );
			$score   += $cp_bonus;
			if ( 'reason_bestseller' === $reason_key || $cp_bonus >= 95 ) {
				$reason_key = 'reason_copurchase';
			}
			$buckets[] = 'set';
		}

		// 4. Explicit WooCommerce Upsells.
		if ( in_array( $pid, (array) ( $cart_ctx['upsell_ids'] ?? array() ), true ) ) {
			$score    += 95;
			$buckets[] = 'set';
			if ( 'reason_bestseller' === $reason_key ) {
				$reason_key = 'reason_cross';
			}
		}

		// 5. Smart Collection / Attribute / Complementary Set Matching.
		$shared_tokens = count( array_intersect( $tokens, (array) ( $cart_ctx['tokens'] ?? array() ) ) );
		$shared_attrs  = count( array_intersect( $attrs, (array) ( $cart_ctx['attrs'] ?? array() ) ) );
		$shared_tags   = count( array_intersect( $tags, (array) ( $cart_ctx['tag_ids'] ?? array() ) ) );
		$shared_cats   = count( array_intersect( $cats, (array) ( $cart_ctx['cat_ids'] ?? array() ) ) );
		$same_leaf     = ! empty( array_intersect( $leaf_cats, (array) ( $cart_ctx['leaf_cat_ids'] ?? array() ) ) );

		$style_affinity = ( $shared_tokens * 28 ) + ( $shared_attrs * 22 ) + ( $shared_tags * 18 );
		if ( $style_affinity > 0 ) {
			if ( ! $same_leaf ) {
				// Complementary category from same material/color/collection (e.g., Bracelet -> Matching Necklace/Earrings)!
				$score += min( 115, 45 + $style_affinity );
				if ( in_array( $reason_key, array( 'reason_bestseller' ), true ) ) {
					$reason_key = 'reason_set';
				}
				$buckets[] = 'set';
			} else {
				// Same leaf category, shared collection/material (stacking / layering set).
				$score += min( 80, 20 + $style_affinity );
				if ( 'reason_bestseller' === $reason_key ) {
					$reason_key = 'reason_style';
				}
				$buckets[] = 'set';
			}
		} elseif ( $shared_cats > 0 ) {
			$score += ( ! $same_leaf ) ? 38 : 22;
			if ( 'reason_bestseller' === $reason_key ) {
				$reason_key = 'reason_style';
			}
			$buckets[] = 'set';
		}

		// 6. Reward / Free Shipping Gap Closer.
		$gap      = (float) ( $cart_ctx['next_gap'] ?? 0 );
		$gap_type = (string) ( $cart_ctx['next_gap_type'] ?? 'free_shipping' );
		if ( $gap > 0 && $price > 0 ) {
			if ( $price >= ( $gap * 0.72 ) && $price <= ( $gap * 1.55 ) ) {
				$score    += 88;
				$buckets[] = 'reward';
				if ( in_array( $reason_key, array( 'reason_bestseller', 'reason_style' ), true ) ) {
					$reason_key = ( 'free_shipping' === $gap_type ) ? 'reason_shipping' : 'reason_reward';
				}
			} elseif ( $price > 0 && $price <= ( $gap * 2.5 ) ) {
				$score    += 42;
				$buckets[] = 'reward';
			}
		}

		// 7. Merchandising Velocity (Sales, Sale Badge, Featured).
		$sales = (int) ( $cand['sales'] ?? 0 );
		if ( $sales > 0 ) {
			$score    += (int) min( 30, round( log1p( $sales ) * 6 ) );
			$buckets[] = 'bestseller';
		}
		if ( ! empty( $cand['on_sale'] ) ) {
			$score    += 20;
			$buckets[] = 'bestseller';
		}
		if ( ! empty( $cand['featured'] ) ) {
			$score    += 16;
			$buckets[] = 'bestseller';
		}
		if ( $score <= 0 ) {
			$score = 5;
		}

		return array(
			'score'      => $score,
			'reason_key' => $reason_key,
			'categories' => array_values( array_unique( $buckets ) ),
		);
	}

	/**
	 * Build full ranked queue of smart pairings for the live WooCommerce cart (supports unlimited replenishment).
	 *
	 * @param string               $lang          Active language.
	 * @param array<string, mixed> $cfg           Cart config.
	 * @param string               $filter_tab    'all' | 'set' | 'reward' | 'bestseller'.
	 * @param array<string, mixed> $milestone_ctx Evaluated milestone state.
	 * @return array<string, mixed>
	 */
	public static function get_smart_pairings( string $lang, array $cfg, string $filter_tab = 'all', array $milestone_ctx = array() ): array {
		$empty = array(
			'items'          => array(),
			'total_pool'     => 0,
			'has_more'       => false,
			'dismissed_cnt'  => 0,
			'tabs'           => array(),
			'booster'        => null,
		);
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $empty;
		}

		$cart          = WC()->cart;
		$dismissed_ids = self::get_dismissed_ids();
		$in_cart_pids  = array();
		$cross_ids     = array();
		$upsell_ids    = array();
		$cart_cats     = array();
		$cart_leaf     = array();
		$cart_tags     = array();
		$cart_attrs    = array();
		$cart_tokens   = array();

		$copurchase_all   = self::get_copurchase_map();
		$copurchase_score = array();

		foreach ( $cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			if ( ! ( $product instanceof \WC_Product ) ) {
				continue;
			}
			$pid        = (int) $product->get_id();
			$parent_id  = (int) $product->get_parent_id();
			$base_id    = $parent_id > 0 ? $parent_id : $pid;
			$in_cart_pids[] = $pid;
			$in_cart_pids[] = $base_id;

			foreach ( (array) $product->get_cross_sell_ids() as $cid ) {
				$cross_ids[] = absint( $cid );
			}
			foreach ( (array) $product->get_upsell_ids() as $uid ) {
				$upsell_ids[] = absint( $uid );
			}
			if ( $parent_id > 0 ) {
				$parent_p = wc_get_product( $parent_id );
				if ( $parent_p ) {
					foreach ( (array) $parent_p->get_cross_sell_ids() as $cid ) {
						$cross_ids[] = absint( $cid );
					}
					foreach ( (array) $parent_p->get_upsell_ids() as $uid ) {
						$upsell_ids[] = absint( $uid );
					}
				}
			}

			if ( ! empty( $copurchase_all[ $base_id ] ) ) {
				foreach ( $copurchase_all[ $base_id ] as $partner_id => $cnt ) {
					if ( ! isset( $copurchase_score[ $partner_id ] ) ) {
						$copurchase_score[ $partner_id ] = 0;
					}
					$copurchase_score[ $partner_id ] += (int) $cnt;
				}
			}

			$pcats = function_exists( 'wc_get_product_cat_ids' ) ? wc_get_product_cat_ids( $base_id ) : array();
			foreach ( (array) $pcats as $cat_id ) {
				$cat_id      = absint( $cat_id );
				$cart_leaf[] = $cat_id;
				$cart_cats[] = $cat_id;
				foreach ( (array) get_ancestors( $cat_id, 'product_cat', 'taxonomy' ) as $anc ) {
					$cart_cats[] = absint( $anc );
				}
			}

			$ptags = wp_get_post_terms( $base_id, 'product_tag', array( 'fields' => 'ids' ) );
			if ( is_array( $ptags ) ) {
				foreach ( $ptags as $tid ) {
					$cart_tags[] = absint( $tid );
				}
			}

			foreach ( self::extract_title_tokens( $product->get_name() ) as $tok ) {
				$cart_tokens[] = $tok;
			}

			$base_prod = $parent_id > 0 ? wc_get_product( $parent_id ) : $product;
			if ( $base_prod ) {
				foreach ( $base_prod->get_attributes() as $attr_key => $attr_obj ) {
					if ( is_object( $attr_obj ) && method_exists( $attr_obj, 'get_options' ) ) {
						if ( $attr_obj->is_taxonomy() ) {
							foreach ( (array) $attr_obj->get_options() as $term_id ) {
								$cart_attrs[] = $attr_key . ':' . (int) $term_id;
							}
						} else {
							foreach ( (array) $attr_obj->get_options() as $opt_val ) {
								$cart_attrs[] = $attr_key . ':' . strtolower( trim( (string) $opt_val ) );
							}
						}
					}
				}
			}
		}

		// Also include any Polylang translations of in-cart products so we never suggest the same item.
		if ( function_exists( 'pll_get_post_translations' ) ) {
			foreach ( $in_cart_pids as $icp ) {
				foreach ( (array) pll_get_post_translations( $icp ) as $tr ) {
					$in_cart_pids[] = absint( $tr );
				}
			}
		}
		$exclude_ids = array_values( array_unique( array_filter( array_merge( $in_cart_pids, $dismissed_ids ) ) ) );

		// Determine reward/shipping gap for gap-closer scoring.
		$next_gap      = 0.0;
		$next_gap_type = 'free_shipping';
		if ( ! empty( $milestone_ctx['next'] ) ) {
			$next_gap      = max( 0.0, (float) ( $milestone_ctx['next']['remaining'] ?? 0 ) );
			$next_gap_type = (string) ( $milestone_ctx['next']['type'] ?? 'free_shipping' );
		}

		$rules    = self::get_pairing_rules( $cfg );
		$cart_ctx = array(
			'product_ids'       => array_values( array_unique( $in_cart_pids ) ),
			'cross_sell_ids'    => array_values( array_unique( $cross_ids ) ),
			'upsell_ids'        => array_values( array_unique( $upsell_ids ) ),
			'copurchase_scores' => $copurchase_score,
			'cat_ids'           => array_values( array_unique( $cart_cats ) ),
			'leaf_cat_ids'      => array_values( array_unique( $cart_leaf ) ),
			'tag_ids'           => array_values( array_unique( $cart_tags ) ),
			'attrs'             => array_values( array_unique( $cart_attrs ) ),
			'tokens'            => array_values( array_unique( $cart_tokens ) ),
			'next_gap'          => $next_gap,
			'next_gap_type'     => $next_gap_type,
			'rules'             => $rules,
		);

		// Build broad, high-coverage candidate ID pool from multiple fast sources (unlimited catalog coverage).
		$candidate_ids = array_merge( $cross_ids, $upsell_ids, array_keys( $copurchase_score ) );

		// Rule target IDs & target categories.
		$rule_target_cats = array();
		foreach ( $rules as $r ) {
			if ( ! empty( $r['target_product'] ) ) {
				$candidate_ids[] = (int) $r['target_product'];
			}
			if ( ! empty( $r['target_cat'] ) ) {
				$rule_target_cats[] = (int) $r['target_cat'];
			}
		}

		$tax_base = array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-catalog', 'exclude-from-search' ),
				'operator' => 'NOT IN',
			),
		);
		$meta_in_stock = array(
			array(
				'key'     => '_stock_status',
				'value'   => 'outofstock',
				'compare' => '!=',
			),
		);

		$query_pool_cap = (int) ( $cfg['pairing_pool_limit'] ?? 0 );
		$fetch_batch    = ( $query_pool_cap > 0 ) ? min( 250, max( 40, $query_pool_cap * 2 ) ) : 140;

		// Query A: Category / rule-related / tag-related items.
		$related_cats = array_values( array_unique( array_merge( $cart_cats, $rule_target_cats ) ) );
		if ( ! empty( $related_cats ) ) {
			$qa = get_posts(
				array(
					'post_type'              => 'product',
					'post_status'            => 'publish',
					'posts_per_page'         => min( 90, $fetch_batch ),
					'post__not_in'           => $exclude_ids,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'meta_key'               => 'total_sales',
					'orderby'                => 'meta_value_num',
					'order'                  => 'DESC',
					'tax_query'              => array_merge(
						$tax_base,
						array(
							array(
								'taxonomy' => 'product_cat',
								'field'    => 'term_id',
								'terms'    => $related_cats,
								'operator' => 'IN',
							),
						)
					),
					'meta_query'             => $meta_in_stock,
				)
			);
			$candidate_ids = array_merge( $candidate_ids, (array) $qa );
		}

		// Query B: Storewide top-sellers across ALL categories (ensures cross-category complements & gap closers).
		$qb = get_posts(
			array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'posts_per_page'         => $fetch_batch,
				'post__not_in'           => $exclude_ids,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_key'               => 'total_sales',
				'orderby'                => 'meta_value_num',
				'order'                  => 'DESC',
				'tax_query'              => $tax_base,
				'meta_query'             => $meta_in_stock,
			)
		);
		$candidate_ids = array_merge( $candidate_ids, (array) $qb );

		// Query C: Fallback to latest published catalog items (covers newly imported items lacking total_sales meta).
		if ( count( array_unique( $candidate_ids ) ) < $fetch_batch ) {
			$qc = get_posts(
				array(
					'post_type'              => 'product',
					'post_status'            => 'publish',
					'posts_per_page'         => $fetch_batch,
					'post__not_in'           => $exclude_ids,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'tax_query'              => $tax_base,
					'meta_query'             => $meta_in_stock,
				)
			);
			$candidate_ids = array_merge( $candidate_ids, (array) $qc );
		}

		// Translate IDs to active Polylang language if applicable and deduplicate.
		$normalized_ids = array();
		foreach ( $candidate_ids as $raw_pid ) {
			$raw_pid = absint( $raw_pid );
			if ( $raw_pid <= 0 ) {
				continue;
			}
			if ( function_exists( 'pll_get_post' ) ) {
				$tr = pll_get_post( $raw_pid, $lang );
				if ( $tr ) {
					$raw_pid = absint( $tr );
				}
			}
			if ( ! in_array( $raw_pid, $exclude_ids, true ) ) {
				$normalized_ids[ $raw_pid ] = true;
			}
		}

		$scored = array();
		$lp_on  = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		$allow_var = 'yes' === ( $cfg['pairing_allow_variable'] ?? 'yes' );

		foreach ( array_keys( $normalized_ids ) as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p || ! $p->exists() || ! $p->is_visible() || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
				continue;
			}
			if ( ! $allow_var && $p->is_type( 'variable' ) ) {
				continue;
			}

			$price = (float) $p->get_price();
			if ( $p->is_type( 'variable' ) && $price <= 0 ) {
				$price = (float) $p->get_variation_price( 'min', true );
			}

			$pcats    = function_exists( 'wc_get_product_cat_ids' ) ? wc_get_product_cat_ids( $pid ) : array();
			$all_cats = array();
			foreach ( (array) $pcats as $c ) {
				$all_cats[] = absint( $c );
				foreach ( (array) get_ancestors( absint( $c ), 'product_cat', 'taxonomy' ) as $anc ) {
					$all_cats[] = absint( $anc );
				}
			}
			$ptags = wp_get_post_terms( $pid, 'product_tag', array( 'fields' => 'ids' ) );
			$pattr = array();
			foreach ( $p->get_attributes() as $akey => $aobj ) {
				if ( is_object( $aobj ) && method_exists( $aobj, 'get_options' ) ) {
					if ( $aobj->is_taxonomy() ) {
						foreach ( (array) $aobj->get_options() as $tid ) {
							$pattr[] = $akey . ':' . (int) $tid;
						}
					} else {
						foreach ( (array) $aobj->get_options() as $ov ) {
							$pattr[] = $akey . ':' . strtolower( trim( (string) $ov ) );
						}
					}
				}
			}

			$eval = self::score_candidate(
				array(
					'id'        => $pid,
					'price'     => $price,
					'cats'      => array_values( array_unique( $all_cats ) ),
					'leaf_cats' => array_map( 'absint', (array) $pcats ),
					'tags'      => is_array( $ptags ) ? array_map( 'absint', $ptags ) : array(),
					'attrs'     => $pattr,
					'tokens'    => self::extract_title_tokens( $p->get_name() ),
					'sales'     => (int) $p->get_total_sales(),
					'on_sale'   => $p->is_on_sale(),
					'featured'  => $p->is_featured(),
				),
				$cart_ctx
			);

			// Build quick-add variation options for variable products directly inside Cart!
			$variants = array();
			$is_var   = $p->is_type( 'variable' );
			if ( $is_var && method_exists( $p, 'get_available_variations' ) ) {
				foreach ( array_slice( (array) $p->get_children(), 0, 24 ) as $vid ) {
					$vp = wc_get_product( $vid );
					if ( ! $vp || ! $vp->is_purchasable() || ! $vp->is_in_stock() ) {
						continue;
					}
					$v_attrs = method_exists( $vp, 'get_variation_attributes' ) ? $vp->get_variation_attributes() : array();
					$labels  = array();
					foreach ( $v_attrs as $ak => $av ) {
						if ( '' === $av ) {
							continue;
						}
						$tax_name = str_replace( 'attribute_', '', (string) $ak );
						if ( taxonomy_exists( $tax_name ) ) {
							$term = get_term_by( 'slug', $av, $tax_name );
							$labels[] = $term ? $term->name : $av;
						} else {
							$labels[] = $av;
						}
					}
					$v_label = ! empty( $labels ) ? implode( ' · ', $labels ) : ( '#' . $vid );
					$v_price = (float) $vp->get_price();
					$variants[] = array(
						'id'         => $vid,
						'label'      => $v_label,
						'price_html' => function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( $v_price ) ) : (string) $v_price,
						'attrs'      => $v_attrs,
					);
				}
				if ( empty( $variants ) ) {
					continue;
				}
			}

			$earn_pts = 0;
			if ( $lp_on && method_exists( Loyalty_Points::class, 'get_product_earn_points' ) ) {
				$earn_pts = (int) Loyalty_Points::get_product_earn_points( $p );
			}

			// Allow custom admin rule badge text when matched by rule.
			$reason_text = self::t( $eval['reason_key'], $lang );
			if ( 'reason_rule' === $eval['reason_key'] ) {
				foreach ( $rules as $rule ) {
					if ( ! empty( $rule['badge'] ) && ( (int) $rule['target_product'] === $pid || in_array( (int) $rule['target_cat'], $all_cats, true ) ) ) {
						$reason_text = $rule['badge'];
						break;
					}
				}
			}

			// Secondary gallery image for sleek hover swap inside minimal carousel cards (uncropped woocommerce_single).
			$secondary_img = '';
			$gal_ids       = method_exists( $p, 'get_gallery_image_ids' ) ? (array) $p->get_gallery_image_ids() : array();
			if ( ! empty( $gal_ids ) && function_exists( 'wp_get_attachment_image' ) ) {
				$secondary_img = (string) wp_get_attachment_image( (int) reset( $gal_ids ), 'woocommerce_single', false, array( 'class' => 'wsp-sp-img-alt', 'loading' => 'lazy' ) );
			}

			// Discount percentage calculation for subtle minimal badge.
			$discount_pct = 0;
			if ( $p->is_on_sale() && ! $is_var ) {
				$reg_p = (float) $p->get_regular_price();
				if ( $reg_p > 0 && $price < $reg_p ) {
					$discount_pct = (int) round( ( ( $reg_p - $price ) / $reg_p ) * 100 );
				}
			}

			$main_img_id  = (int) $p->get_image_id();
			$orig_img_url = $main_img_id ? (string) wp_get_attachment_image_url( $main_img_id, 'woocommerce_single' ) : '';

			$scored[] = array(
				'id'            => $pid,
				'name'          => $p->get_name(),
				'link'          => $p->get_permalink(),
				'image'         => $p->get_image( 'woocommerce_single', array( 'class' => 'wsp-sp-img-main', 'loading' => 'lazy' ) ),
				'orig_img_url'  => $orig_img_url,
				'secondary_img' => $secondary_img,
				'price_num'     => $price,
				'price_html'    => $p->get_price_html(),
				'on_sale'       => $p->is_on_sale(),
				'discount_pct'  => $discount_pct,
				'rating_avg'    => (float) $p->get_average_rating(),
				'review_count'  => (int) $p->get_review_count(),
				'is_variable'   => $is_var,
				'variants'      => $variants,
				'swatch_groups' => array(),
				'var_matrix'    => null,
				'ajax_add'      => ( ( $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() ) || ( $is_var && ! empty( $variants ) ) ),
				'score'         => $eval['score'],
				'reason_key'    => $eval['reason_key'],
				'reason_text'   => $reason_text,
				'buckets'       => $eval['categories'],
				'primary_cat'   => ! empty( $pcats ) ? (int) reset( $pcats ) : 0,
				'earn_pts'      => $earn_pts,
			);
		}

		// Sort descending by smart score, keeping mild category diversity at top slots.
		usort(
			$scored,
			static function ( $a, $b ) {
				if ( $b['score'] !== $a['score'] ) {
					return $b['score'] <=> $a['score'];
				}
				return $a['id'] <=> $b['id'];
			}
		);

		$scored = self::diversify_top_slots( $scored, 12 );

		if ( $query_pool_cap > 0 ) {
			$scored = array_slice( $scored, 0, $query_pool_cap );
		}

		// Enrich top variable cards with lightweight plugin showcase swatches (image/color/label dots).
		foreach ( $scored as $s_idx => $s_entry ) {
			if ( $s_idx >= 24 || empty( $s_entry['is_variable'] ) ) {
				continue;
			}
			$vp_obj = wc_get_product( (int) $s_entry['id'] );
			if ( $vp_obj instanceof \WC_Product_Variable ) {
				$bundle = self::build_product_swatch_bundle( $vp_obj, $lang, 1, 5 );
				$scored[ $s_idx ]['swatch_groups'] = $bundle['groups'];
				$scored[ $s_idx ]['var_matrix']    = $bundle['matrix'];
			}
		}

		// Compute available filter tab counts across entire pool.
		$tabs = array(
			'all'        => count( $scored ),
			'set'        => 0,
			'reward'     => 0,
			'bestseller' => 0,
		);
		foreach ( $scored as $it ) {
			foreach ( $it['buckets'] as $b ) {
				if ( isset( $tabs[ $b ] ) ) {
					$tabs[ $b ]++;
				}
			}
		}

		// Filter queue by active tab if not 'all'.
		$filtered = $scored;
		if ( 'all' !== $filter_tab && in_array( $filter_tab, array( 'set', 'reward', 'bestseller' ), true ) ) {
			$filtered = array_values(
				array_filter(
					$scored,
					static function ( $it ) use ( $filter_tab ) {
						return in_array( $filter_tab, $it['buckets'], true );
					}
				)
			);
		}

		// Find single best Summary Booster item when there is an active shipping/reward gap.
		$booster = null;
		if ( $next_gap > 0 && ! empty( $scored ) ) {
			$best_b = null;
			foreach ( $scored as $it ) {
				if ( $it['price_num'] > 0 && $it['price_num'] >= ( $next_gap * 0.70 ) && $it['price_num'] <= ( $next_gap * 1.75 ) ) {
					$best_b = $it;
					break;
				}
			}
			if ( null === $best_b ) {
				foreach ( $scored as $it ) {
					if ( in_array( 'reward', $it['buckets'], true ) ) {
						$best_b = $it;
						break;
					}
				}
			}
			if ( null === $best_b ) {
				$best_b = $scored[0];
			}
			if ( $best_b ) {
				$booster = $best_b;
				$booster['gap_type'] = $next_gap_type;
			}
		}

		$visible_count = max( 1, (int) ( $cfg['pairing_visible_count'] ?? ( $cfg['cross_limit'] ?? 4 ) ) );

		return array(
			'items'         => $filtered,
			'visible_items' => array_slice( $filtered, 0, $visible_count ),
			'total_pool'    => count( $filtered ),
			'has_more'      => count( $filtered ) > $visible_count,
			'dismissed_cnt' => count( $dismissed_ids ),
			'tabs'          => $tabs,
			'active_tab'    => $filter_tab,
			'booster'       => $booster,
		);
	}

	/**
	 * Light diversity reorder so top visible slots aren't dominated by identical leaf categories.
	 *
	 * @param array<int, array<string, mixed>> $items Ranked list.
	 * @param int                              $window Window size to diversify.
	 * @return array<int, array<string, mixed>>
	 */
	public static function diversify_top_slots( array $items, int $window = 8 ): array {
		if ( count( $items ) <= 2 ) {
			return $items;
		}
		$out      = array();
		$deferred = array();
		$cat_seen = array();

		foreach ( $items as $it ) {
			$cat = (int) ( $it['primary_cat'] ?? 0 );
			if ( count( $out ) < $window && $cat > 0 && ( $cat_seen[ $cat ] ?? 0 ) >= 2 ) {
				$deferred[] = $it;
				continue;
			}
			$out[] = $it;
			if ( $cat > 0 ) {
				$cat_seen[ $cat ] = ( $cat_seen[ $cat ] ?? 0 ) + 1;
			}
		}
		return array_merge( $out, $deferred );
	}

	/**
	 * Discover active public store coupons relevant to the current cart for 1-click apply chips.
	 *
	 * @param string $lang Active language.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_eligible_cart_coupons( string $lang = 'en' ): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! wc_coupons_enabled() || ! class_exists( '\WC_Coupon' ) ) {
			return array();
		}
		$cart          = WC()->cart;
		$applied_codes = array_map( 'strtolower', (array) $cart->get_applied_coupons() );
		$subtotal      = (float) $cart->get_displayed_subtotal();
		$now_ts        = time();
		$out           = array();

		try {
			$ids = get_posts(
				array(
					'post_type'        => 'shop_coupon',
					'post_status'      => 'publish',
					'posts_per_page'   => 50,
					'orderby'          => 'date',
					'order'            => 'DESC',
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
				)
			);
			foreach ( (array) $ids as $cid ) {
				$coupon = new \WC_Coupon( (int) $cid );
				$code   = (string) $coupon->get_code();
				if ( '' === $code ) {
					continue;
				}
				// Never leak private email-restricted or personal Loyalty vouchers.
				if ( '1' === (string) $coupon->get_meta( '_wsp_loyalty_coupon', true ) || ! empty( $coupon->get_email_restrictions() ) ) {
					continue;
				}
				$expires = $coupon->get_date_expires();
				if ( $expires instanceof \DateTimeInterface && $expires->getTimestamp() < $now_ts ) {
					continue;
				}
				$ul = (int) $coupon->get_usage_limit();
				if ( $ul > 0 && (int) $coupon->get_usage_count() >= $ul ) {
					continue;
				}
				$amount = (float) $coupon->get_amount();
				if ( $amount <= 0 && ! $coupon->get_free_shipping() ) {
					continue;
				}

				$min_amt = (float) $coupon->get_minimum_amount();
				$max_amt = (float) $coupon->get_maximum_amount();
				if ( $max_amt > 0 && $subtotal > $max_amt ) {
					continue;
				}

				// Verify product/category/sale restrictions against live cart items so only genuinely usable coupons appear.
				$inc_prods   = array_map( 'absint', (array) $coupon->get_product_ids() );
				$exc_prods   = array_map( 'absint', (array) $coupon->get_excluded_product_ids() );
				$inc_cats    = array_map( 'absint', (array) $coupon->get_product_categories() );
				$exc_cats    = array_map( 'absint', (array) $coupon->get_excluded_product_categories() );
				$exc_sale    = method_exists( $coupon, 'get_exclude_sale_items' ) && $coupon->get_exclude_sale_items();
				if ( $exc_sale || ! empty( $inc_prods ) || ! empty( $inc_cats ) || ! empty( $exc_prods ) || ! empty( $exc_cats ) ) {
					$cart_has_eligible = false;
					foreach ( $cart->get_cart() as $citem ) {
						$cp = $citem['data'] ?? null;
						if ( ! ( $cp instanceof \WC_Product ) ) {
							continue;
						}
						if ( $exc_sale && $cp->is_on_sale() ) {
							continue;
						}
						$cpid   = (int) $cp->get_id();
						$cbase  = $cp->get_parent_id() > 0 ? (int) $cp->get_parent_id() : $cpid;
						$cp_ids = array( $cpid, $cbase );
						$ccats  = function_exists( 'wc_get_product_cat_ids' ) ? array_map( 'absint', (array) wc_get_product_cat_ids( $cbase ) ) : array();
						if ( ! empty( $exc_prods ) && ! empty( array_intersect( $cp_ids, $exc_prods ) ) ) {
							continue;
						}
						if ( ! empty( $exc_cats ) && ! empty( array_intersect( $ccats, $exc_cats ) ) ) {
							continue;
						}
						if ( ! empty( $inc_prods ) || ! empty( $inc_cats ) ) {
							$ok_p = ! empty( $inc_prods ) && ! empty( array_intersect( $cp_ids, $inc_prods ) );
							$ok_c = ! empty( $inc_cats ) && ! empty( array_intersect( $ccats, $inc_cats ) );
							if ( ! $ok_p && ! $ok_c ) {
								continue;
							}
						}
						$cart_has_eligible = true;
						break;
					}
					if ( ! $cart_has_eligible ) {
						continue;
					}
				}

				$dtype      = (string) $coupon->get_discount_type();
				$badge_text = '';
				if ( 'percent' === $dtype ) {
					$badge_text = rtrim( rtrim( number_format( $amount, 1, '.', '' ), '0' ), '.' ) . '%';
				} elseif ( $amount > 0 && function_exists( 'wc_price' ) ) {
					$badge_text = html_entity_decode( wp_strip_all_tags( (string) wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
				} elseif ( $coupon->get_free_shipping() ) {
					$badge_text = Luxury_Cart::i18n( 'shipping_free', $lang );
				}

				$is_applied   = in_array( strtolower( $code ), $applied_codes, true );
				$need         = max( 0.0, $min_amt - $subtotal );
				$need_html    = ( $need > 0 && function_exists( 'wc_price' ) ) ? Plugin::clean_price_text( (string) wc_price( $need ) ) : '';
				$min_html     = ( $min_amt > 0 && function_exists( 'wc_price' ) ) ? Plugin::clean_price_text( (string) wc_price( $min_amt ) ) : '';
				$applied_disc = $is_applied ? (float) $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax ) : 0.0;

				// Validate real WooCommerce eligibility (minimum spend, sale exclusion, individual use, etc.).
				$wc_valid_err = '';
				if ( class_exists( '\WC_Discounts' ) ) {
					try {
						$discounts = new \WC_Discounts( $cart );
						$valid_res = $discounts->is_coupon_valid( $coupon );
						if ( is_wp_error( $valid_res ) ) {
							$wc_valid_err = trim( wp_strip_all_tags( (string) $valid_res->get_error_message() ) );
						}
					} catch ( \Throwable $ignored ) {}
				}

				$actually_applied = $is_applied && ( $applied_disc > 0 || $coupon->get_free_shipping() ) && '' === $wc_valid_err;
				$ready            = ( $need <= 0 ) && '' === $wc_valid_err;
				$reason           = '';
				if ( $need > 0 ) {
					$reason = str_replace(
						array( '{code}', '{remaining}', '{min}' ),
						array( strtoupper( $code ), $need_html, $min_html ),
						self::t( 'coupon_min_err', $lang )
					);
				} elseif ( '' !== $wc_valid_err ) {
					$reason = $wc_valid_err;
				} elseif ( $is_applied && ! $actually_applied ) {
					$reason = str_replace( '{code}', strtoupper( $code ), self::t( 'coupon_zero_err', $lang ) );
				}

				$out[] = array(
					'code'       => strtoupper( $code ),
					'label'      => $badge_text,
					'applied'    => $actually_applied,
					'ready'      => $ready,
					'need'       => $need,
					'need_html'  => $need_html,
					'min_html'   => $min_html,
					'reason'     => $reason,
				);
			}
		} catch ( \Throwable $e ) {
			return array();
		}

		return $out;
	}

	/**
	 * Calculate total shopper savings across product sales, applied coupons, and negative milestone fees.
	 */
	public static function calculate_total_savings(): float {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0.0;
		}
		$cart    = WC()->cart;
		$savings = (float) $cart->get_discount_total();
		if ( $cart->display_prices_including_tax() ) {
			$savings += (float) $cart->get_discount_tax();
		}

		// Product sale savings.
		foreach ( $cart->get_cart() as $item ) {
			$p = $item['data'] ?? null;
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			if ( ! empty( $item[ self::AUTO_GIFT_META_KEY ] ) ) {
				$orig = wc_get_product( $p->get_id() );
				if ( $orig ) {
					$savings += max( 0.0, (float) $orig->get_regular_price() ) * $qty;
				}
				continue;
			}
			if ( $p->is_on_sale() ) {
				$reg  = (float) $p->get_regular_price();
				$sale = (float) $p->get_price();
				if ( $reg > $sale ) {
					$savings += ( $reg - $sale ) * $qty;
				}
			}
		}

		// Negative fees (milestone auto-discounts, etc.).
		foreach ( $cart->get_fees() as $fee ) {
			if ( (float) $fee->total < 0 ) {
				$savings += abs( (float) $fee->total );
			}
		}

		return round( max( 0.0, $savings ), function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
	}

	/**
	 * Resolve attribute term color hex/css value (WoodMart + WCBoost + standard swatch plugins).
	 */
	private static function resolve_term_color( int $term_id ): string {
		if ( $term_id <= 0 ) {
			return '';
		}
		foreach ( array( 'color', 'woodmart_color', 'product_attribute_color', '_color' ) as $k ) {
			$v = get_term_meta( $term_id, $k, true );
			if ( is_array( $v ) ) {
				$v = isset( $v['color'] ) ? $v['color'] : ( isset( $v['value'] ) ? $v['value'] : reset( $v ) );
			}
			if ( is_string( $v ) && preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([^)]+\)|hsla?\([^)]+\))$/i', trim( $v ) ) ) {
				return trim( $v );
			}
		}
		return '';
	}

	/**
	 * Resolve attribute term image URL (WoodMart + WCBoost + common swatch plugins).
	 *
	 * @param \WP_Term|false $term Attribute term.
	 */
	private static function resolve_term_image_url( $term, string $size = 'woocommerce_gallery_thumbnail' ): string {
		if ( ! $term || empty( $term->term_id ) ) {
			return '';
		}
		$keys = array( 'image', 'woodmart_image', 'product_attribute_image', 'wvs_product_attribute_image', 'swatch_image', 'thumbnail_id', 'cfvsw_image', 'vi_wpvs_terms_params' );
		foreach ( $keys as $key ) {
			$val = get_term_meta( $term->term_id, $key, true );
			if ( empty( $val ) ) {
				continue;
			}
			$att = 0;
			$url = '';
			if ( is_array( $val ) ) {
				$att = ! empty( $val['id'] ) ? (int) $val['id'] : ( ! empty( $val['img_id'] ) ? (int) $val['img_id'] : 0 );
				if ( ! $att && ! empty( $val['url'] ) && is_string( $val['url'] ) ) {
					$url = (string) $val['url'];
				}
			} elseif ( is_numeric( $val ) && (int) $val > 0 ) {
				$att = (int) $val;
			} elseif ( is_string( $val ) ) {
				$url = (string) $val;
			}
			if ( $att > 0 ) {
				$u = wp_get_attachment_image_url( $att, $size );
				if ( ! $u ) {
					$u = wp_get_attachment_image_url( $att, 'thumbnail' );
				}
				if ( $u ) {
					return (string) $u;
				}
			}
			if ( '' !== $url ) {
				$url = trim( $url );
				if ( 0 === strpos( $url, '//' ) ) {
					$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
				} elseif ( 0 === strpos( $url, '/' ) ) {
					$url = home_url( $url );
				}
				$clean = esc_url_raw( $url );
				if ( filter_var( $clean, FILTER_VALIDATE_URL ) ) {
					return $clean;
				}
			}
		}
		return '';
	}

	/**
	 * Build Showcase-compatible Swatch Groups, Variation Matrix & WoodMart Variation Galleries.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, variations: array<int, array<string, mixed>>, matrix: array<string, mixed>|null, variation_galleries: array<string, array<int, array<string, mixed>>>}
	 */
	public static function build_product_swatch_bundle( \WC_Product_Variable $product, string $lang = 'en', int $max_rows = 6, int $max_items = 24 ): array {
		$attrs = $product->get_variation_attributes();
		if ( empty( $attrs ) ) {
			return array(
				'groups'              => array(),
				'variations'          => array(),
				'matrix'              => null,
				'variation_galleries' => array(),
			);
		}

		$keys = array();
		foreach ( array_keys( $attrs ) as $n ) {
			$keys[] = 'attribute_' . sanitize_title( (string) $n );
		}

		$main_thumb = (int) $product->get_image_id();
		$main_mini  = $main_thumb ? (string) wp_get_attachment_image_url( $main_thumb, 'woocommerce_gallery_thumbnail' ) : '';
		$main_prev  = $main_thumb ? (string) wp_get_attachment_image_url( $main_thumb, 'woocommerce_single' ) : '';

		// Collect WoodMart / WC Additional Variation Galleries once when available.
		$wm_var_galleries = array();
		if ( class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) && method_exists( Woodmart_Compat::class, 'get_variations_gallery_payload' ) ) {
			$wm_payload = Woodmart_Compat::get_variations_gallery_payload( $product );
			if ( ! empty( $wm_payload['variationGalleries'] ) && is_array( $wm_payload['variationGalleries'] ) ) {
				foreach ( $wm_payload['variationGalleries'] as $vid_k => $vgal ) {
					$norm_gal = array();
					foreach ( (array) $vgal as $g ) {
						$u = (string) ( $g['large'] ?? ( $g['full'] ?? '' ) );
						if ( '' === $u ) {
							continue;
						}
						$norm_gal[] = array(
							'id'    => (int) ( $g['id'] ?? 0 ),
							'url'   => $u,
							'large' => $u,
							'thumb' => (string) ( $g['thumb'] ?? $u ),
							'alt'   => (string) ( $g['alt'] ?? $product->get_name() ),
						);
					}
					if ( ! empty( $norm_gal ) ) {
						$wm_var_galleries[ (string) $vid_k ] = $norm_gal;
					}
				}
			}
		}

		$rows              = array();
		$vt                = array();
		$variations_list   = array();
		$avail_vars        = array_slice( (array) $product->get_available_variations(), 0, 80 );
		$lc                = static function ( string $s ): string {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		};

		foreach ( $avail_vars as $v ) {
			$vid = absint( $v['variation_id'] ?? 0 );
			if ( $vid <= 0 ) {
				continue;
			}
			$vp = wc_get_product( $vid );
			if ( ! $vp || ! $vp->is_purchasable() ) {
				continue;
			}
			$v_attrs = isset( $v['attributes'] ) && is_array( $v['attributes'] ) ? $v['attributes'] : ( method_exists( $vp, 'get_variation_attributes' ) ? $vp->get_variation_attributes() : array() );

			$own  = (int) $vp->get_image_id();
			$mini = '';
			$prev = '';
			if ( $own > 0 ) {
				$mini = (string) wp_get_attachment_image_url( $own, 'woocommerce_gallery_thumbnail' );
				if ( '' === $mini ) {
					$mini = (string) wp_get_attachment_image_url( $own, 'thumbnail' );
				}
				$prev = (string) wp_get_attachment_image_url( $own, 'woocommerce_single' );
				if ( '' === $prev ) {
					$prev = $mini;
				}
				// Ensure even without WoodMart gallery plugin, variation featured photo maps cleanly.
				if ( empty( $wm_var_galleries[ (string) $vid ] ) && '' !== $prev ) {
					$wm_var_galleries[ (string) $vid ] = array(
						array(
							'id'    => $own,
							'url'   => $prev,
							'large' => $prev,
							'thumb' => '' !== $mini ? $mini : $prev,
							'alt'   => $vp->get_name(),
						),
					);
				}
			}

			$row      = array( $vid );
			$v_labels = array();
			foreach ( $keys as $k ) {
				$val   = isset( $v_attrs[ $k ] ) ? (string) $v_attrs[ $k ] : '';
				$row[] = $val;
				if ( '' !== $val ) {
					$tax_name = str_replace( 'attribute_', '', $k );
					if ( taxonomy_exists( $tax_name ) ) {
						$term_obj   = get_term_by( 'slug', $val, $tax_name );
						$v_labels[] = $term_obj ? $term_obj->name : $val;
					} else {
						$v_labels[] = $val;
					}
					if ( $own > 0 && '' !== $mini ) {
						$nk   = $lc( sanitize_title( $val ) );
						$diff = ( $own !== $main_thumb );
						if ( ! isset( $vt[ $k ][ $nk ] ) || ( $diff && empty( $vt[ $k ][ $nk ]['diff'] ) ) ) {
							$vt[ $k ][ $nk ] = array( 'mini' => $mini, 'prev' => $prev, 'diff' => $diff );
						}
					}
				}
			}

			$in_stk = ! empty( $v['is_in_stock'] ) && $vp->is_in_stock();
			$max_q  = ( isset( $v['max_qty'] ) && is_numeric( $v['max_qty'] ) ) ? (int) $v['max_qty'] : ( $vp->managing_stock() ? (int) $vp->get_stock_quantity() : 99 );
			if ( ! empty( $v['is_sold_individually'] ) && 'yes' === $v['is_sold_individually'] ) {
				$max_q = 1;
			}
			$stk_qty = $vp->managing_stock() ? (int) $vp->get_stock_quantity() : 0;
			$row[]   = $in_stk ? 1 : 0;
			$row[]   = $max_q;
			$rows[]  = $row;

			$v_price = $vp->get_price_html();
			if ( '' === $v_price && function_exists( 'wc_price' ) ) {
				$v_price = (string) wc_price( (float) $vp->get_price() );
			}

			$variations_list[] = array(
				'id'          => $vid,
				'label'       => ! empty( $v_labels ) ? implode( ' · ', $v_labels ) : ( '#' . $vid ),
				'price_html'  => $v_price,
				'in_stock'    => $in_stk,
				'max_qty'     => max( 1, $max_q ),
				'stock_label' => ! $in_stk
					? self::t( 'qv_out_of_stock', $lang )
					: ( ( $stk_qty > 0 && $stk_qty <= 5 ) ? sprintf( self::t( 'low_stock_only', $lang ), $stk_qty ) : self::t( 'qv_in_stock', $lang ) ),
				'sku'         => (string) $vp->get_sku(),
				'image'       => '' !== $prev ? $prev : ( ! empty( $wm_var_galleries[ (string) $vid ][0]['url'] ) ? (string) $wm_var_galleries[ (string) $vid ][0]['url'] : '' ),
				'attrs'       => $v_attrs,
			);
		}

		if ( empty( $rows ) ) {
			return array(
				'groups'              => array(),
				'variations'          => array(),
				'matrix'              => null,
				'variation_galleries' => array(),
			);
		}

		$sidx    = count( $keys ) + 1;
		$size_re = '/groesse|größe|size|laenge|länge|length|ring|umfang|weite|taille|longueur|misura|lunghezza|talla|longitud|maat|lengte|rozmiar|dlugosc|długość|tamanho|comprimento|سایز|طول|اندازه|beden|durchmesser|diam[eè]tre|pointure/iu';

		$image_rows = array();
		$other_rows = array();

		foreach ( $attrs as $name => $opts ) {
			$key = 'attribute_' . sanitize_title( (string) $name );
			$ci  = array_search( $key, $keys, true );
			if ( false === $ci ) {
				continue;
			}
			$options = array_values( array_filter( (array) $opts, 'strlen' ) );
			if ( empty( $options ) ) {
				continue;
			}

			$attr_label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name, $product ) : (string) $name;
			$is_size    = (bool) preg_match( $size_re, $lc( $name . ' ' . $attr_label ) );
			$is_tax     = taxonomy_exists( $name );

			$resolved  = array();
			$term_imgs = 0;
			$seen      = 0;
			$all_col   = true;

			foreach ( $options as $idx => $opt ) {
				$term = $is_tax ? get_term_by( 'slug', $opt, $name ) : false;
				if ( is_wp_error( $term ) ) {
					$term = false;
				}
				$disp = $term ? trim( $term->name ) : (string) $opt;
				$timg = $term ? self::resolve_term_image_url( $term ) : '';
				if ( '' !== $timg ) {
					++$term_imgs;
				}
				$col = $term ? self::resolve_term_color( (int) $term->term_id ) : '';
				if ( '' === $col ) {
					$all_col = false;
				}
				$nk      = $lc( sanitize_title( (string) $opt ) );
				$vt_item = isset( $vt[ $key ][ $nk ] ) ? $vt[ $key ][ $nk ] : null;
				if ( $vt_item ) {
					++$seen;
				}

				$has_stock = false;
				foreach ( $rows as $r ) {
					$cell = (string) $r[ $ci + 1 ];
					if ( ( '' === $cell || 0 === strcasecmp( $cell, (string) $opt ) ) && 1 === (int) $r[ $sidx ] ) {
						$has_stock = true;
						break;
					}
				}
				$resolved[] = array(
					'idx'  => $idx,
					'raw'  => (string) $opt,
					'disp' => $disp,
					'timg' => $timg,
					'col'  => $col,
					'vt'   => $vt_item,
					'oos'  => ! $has_stock,
					'slug' => $term ? $term->slug : sanitize_title( (string) $opt ),
				);
			}

			$as_image = ( $term_imgs > 0 ) || ( ! $is_size && $seen > 0 );
			$as_color = ( ! $as_image && $all_col && ! $is_size );
			$items    = array();

			foreach ( $resolved as $ro ) {
				if ( count( $items ) >= $max_items ) {
					break;
				}
				$vt_item = $ro['vt'];
				if ( $as_image ) {
					$img  = '';
					$prev = '';
					if ( $vt_item && ! empty( $vt_item['mini'] ) ) {
						$img  = $vt_item['mini'];
						$prev = $vt_item['prev'];
					}
					if ( '' !== $ro['timg'] && ( '' === $img || ! $vt_item || empty( $vt_item['diff'] ) ) ) {
						$img = $ro['timg'];
					}
					if ( '' === $img && $main_mini ) {
						$img  = $main_mini;
						$prev = $main_prev;
					}
					if ( '' === $img ) {
						$as_image = false;
						break;
					}
					$items[] = array(
						'raw'     => $ro['raw'],
						'slug'    => $ro['slug'],
						'name'    => $ro['disp'],
						'mode'    => 'image',
						'img'     => $img,
						'color'   => '',
						'preview' => $prev,
						'oos'     => $ro['oos'],
					);
				} elseif ( $as_color ) {
					$items[] = array(
						'raw'     => $ro['raw'],
						'slug'    => $ro['slug'],
						'name'    => $ro['disp'],
						'mode'    => 'color',
						'img'     => '',
						'color'   => $ro['col'],
						'preview' => ( $vt_item && ! empty( $vt_item['diff'] ) ) ? $vt_item['prev'] : '',
						'oos'     => $ro['oos'],
					);
				} else {
					$items[] = array(
						'raw'     => $ro['raw'],
						'slug'    => $ro['slug'],
						'name'    => $ro['disp'],
						'mode'    => 'label',
						'img'     => '',
						'color'   => '',
						'preview' => ( $vt_item && ! empty( $vt_item['diff'] ) ) ? $vt_item['prev'] : '',
						'oos'     => $ro['oos'],
					);
				}
			}

			// Fallback cleanly to label pills if an image attribute missed a thumbnail.
			if ( ! $as_image && empty( $items ) ) {
				foreach ( array_slice( $resolved, 0, $max_items ) as $ro ) {
					$vt_item = $ro['vt'];
					$items[] = array(
						'raw'     => $ro['raw'],
						'slug'    => $ro['slug'],
						'name'    => $ro['disp'],
						'mode'    => $ro['col'] ? 'color' : 'label',
						'img'     => '',
						'color'   => $ro['col'],
						'preview' => ( $vt_item && ! empty( $vt_item['diff'] ) ) ? $vt_item['prev'] : '',
						'oos'     => $ro['oos'],
					);
				}
			}

			if ( empty( $items ) ) {
				continue;
			}

			$mode_final = $items[0]['mode'];
			$group      = array(
				'key'     => $key,
				'label'   => wp_strip_all_tags( (string) $attr_label ),
				'mode'    => $mode_final,
				'is_size' => $is_size,
				'items'   => $items,
			);
			if ( 'image' === $mode_final || 'color' === $mode_final ) {
				$image_rows[] = $group;
			} else {
				$other_rows[] = $group;
			}
		}

		$groups = array_slice( array_merge( $image_rows, $other_rows ), 0, max( 1, $max_rows ) );

		return array(
			'groups'              => $groups,
			'variations'          => $variations_list,
			'matrix'              => array( 'k' => $keys, 'v' => $rows, 's' => 1 ),
			'variation_galleries' => $wm_var_galleries,
		);
	}

	/**
	 * Build a rich Quick-View product payload (gallery, WoodMart/WCBoost swatches, variations matrix, specs, stock, ratings, loyalty)
	 * so both Smart Carousel items and live Cart items can be inspected and configured inside an interactive minimalist modal.
	 *
	 * @param int                  $product_id  Product ID (or parent ID).
	 * @param string               $lang        Active 2-letter language.
	 * @param array<string, mixed> $cfg         Cart runtime cfg.
	 * @param string               $cart_key    Optional live cart item key (for switching/updating inside Cart).
	 * @param int                  $current_vid Optional active variation ID when opened from a Cart row.
	 * @param bool                 $allow_demo  Explicitly allow Elementor demo mockups ONLY when inside editor demo mode.
	 * @return array<string, mixed>
	 */
	public static function get_quick_view_payload( int $product_id, string $lang = 'en', array $cfg = array(), string $cart_key = '', int $current_vid = 0, bool $allow_demo = false ): array {
		if ( ! function_exists( 'wc_get_product' ) || $product_id <= 0 ) {
			return array( 'ok' => false );
		}

		if ( $allow_demo && $product_id >= 9001 && $product_id <= 9010 ) {
			$ph = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_single' ) : '';
			return array(
				'ok'               => true,
				'id'               => $product_id,
				'name'             => 'Signature Atelier Gold Piece #' . $product_id,
				'link'             => '#',
				'permalink'        => '#',
				'sku'              => 'WSP-DEMO-' . $product_id,
				'categories'       => array( 'Fine Jewelry', 'Atelier Collection' ),
				'type'             => ( 9003 === $product_id ) ? 'variable' : 'simple',
				'is_variable'      => ( 9003 === $product_id ),
				'price_html'       => wc_price( 185 ),
				'discount_pct'     => 15,
				'in_stock'         => true,
				'stock_label'      => self::t( 'qv_in_stock', $lang ),
				'rating_avg'       => 4.9,
				'review_count'     => 28,
				'short_desc'       => 'Handcrafted 18K gold atelier creation with mirror-polished finish, hypoallergenic clasp, and signature velvet presentation box.',
				'gallery'          => array(
					array( 'id' => 1, 'url' => $ph, 'thumb' => $ph, 'large' => $ph, 'alt' => 'Preview' ),
					array( 'id' => 2, 'url' => $ph, 'thumb' => $ph, 'large' => $ph, 'alt' => 'Detail' ),
				),
				'specs'            => array(
					array( 'label' => 'Material', 'value' => '750 Solid Gold (18K)' ),
					array( 'label' => 'Finish', 'value' => 'Hand-Polished Satin & Mirror' ),
					array( 'label' => self::t( 'qv_weight', $lang ), 'value' => '4.8 g' ),
				),
				'attributes'       => array(
					array( 'label' => 'Material', 'value' => '750 Solid Gold (18K)' ),
					array( 'label' => 'Finish', 'value' => 'Hand-Polished Satin & Mirror' ),
					array( 'label' => self::t( 'qv_weight', $lang ), 'value' => '4.8 g' ),
				),
				'variations'       => ( 9003 === $product_id ) ? array(
					array( 'id' => 9101, 'label' => '18K Gold · 42 cm', 'price_html' => wc_price( 240 ), 'in_stock' => true, 'stock_label' => self::t( 'qv_in_stock', $lang ), 'max_qty' => 5, 'image' => $ph, 'attrs' => array( 'attribute_pa_color' => 'gold', 'attribute_pa_size' => '42cm' ) ),
					array( 'id' => 9102, 'label' => 'Rose Gold · 45 cm', 'price_html' => wc_price( 255 ), 'in_stock' => true, 'stock_label' => self::t( 'qv_in_stock', $lang ), 'max_qty' => 3, 'image' => $ph, 'attrs' => array( 'attribute_pa_color' => 'rosegold', 'attribute_pa_size' => '45cm' ) ),
				) : array(),
				'variants'         => ( 9003 === $product_id ) ? array(
					array( 'id' => 9101, 'label' => '18K Gold · 42 cm', 'price_html' => wc_price( 240 ), 'in_stock' => true, 'stock_label' => self::t( 'qv_in_stock', $lang ), 'max_qty' => 5, 'image' => $ph, 'attrs' => array( 'attribute_pa_color' => 'gold', 'attribute_pa_size' => '42cm' ) ),
					array( 'id' => 9102, 'label' => 'Rose Gold · 45 cm', 'price_html' => wc_price( 255 ), 'in_stock' => true, 'stock_label' => self::t( 'qv_in_stock', $lang ), 'max_qty' => 3, 'image' => $ph, 'attrs' => array( 'attribute_pa_color' => 'rosegold', 'attribute_pa_size' => '45cm' ) ),
				) : array(),
				'swatch_groups'    => array(),
				'var_matrix'       => null,
				'variation_galleries' => array(),
				'earn_pts'         => 185,
				'cart_key'         => $cart_key,
				'current_vid'      => $current_vid,
				'selected_attrs'   => array(),
				'ajax_add'         => true,
			);
		}

		$p = wc_get_product( $product_id );
		if ( ! $p || ! $p->exists() ) {
			return array( 'ok' => false );
		}
		if ( $p->is_type( 'variation' ) && $p->get_parent_id() > 0 ) {
			if ( $current_vid <= 0 ) {
				$current_vid = (int) $p->get_id();
			}
			$p = wc_get_product( $p->get_parent_id() );
			if ( ! $p ) {
				return array( 'ok' => false );
			}
			$product_id = (int) $p->get_id();
		}

		// Gallery (main + all gallery images using uncropped woocommerce_single via Woodmart_Compat).
		$gallery = array();
		try {
			if ( class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) && method_exists( Woodmart_Compat::class, 'get_default_gallery_images' ) ) {
				foreach ( Woodmart_Compat::get_default_gallery_images( $p ) as $g ) {
					$l_url = (string) ( $g['large'] ?? ( $g['full'] ?? '' ) );
					if ( '' !== $l_url ) {
						$gallery[] = array(
							'id'    => (int) ( $g['id'] ?? 0 ),
							'url'   => $l_url,
							'large' => $l_url,
							'thumb' => (string) ( $g['thumb'] ?? $l_url ),
							'alt'   => (string) ( $g['alt'] ?? $p->get_name() ),
						);
					}
				}
			}
		} catch ( \Throwable $e ) {
			$gallery = array();
		}
		if ( empty( $gallery ) ) {
			$img_ids = array();
			if ( $p->get_image_id() ) {
				$img_ids[] = (int) $p->get_image_id();
			}
			foreach ( (array) $p->get_gallery_image_ids() as $gid ) {
				$gid = (int) $gid;
				if ( $gid > 0 && ! in_array( $gid, $img_ids, true ) ) {
					$img_ids[] = $gid;
				}
			}
			foreach ( $img_ids as $aid ) {
				$t_url = (string) wp_get_attachment_image_url( $aid, 'woocommerce_gallery_thumbnail' );
				$l_url = (string) wp_get_attachment_image_url( $aid, 'woocommerce_single' );
				if ( '' === $l_url ) {
					$l_url = (string) wp_get_attachment_image_url( $aid, 'large' );
				}
				if ( '' !== $l_url ) {
					$gallery[] = array(
						'id'    => $aid,
						'url'   => $l_url,
						'thumb' => '' !== $t_url ? $t_url : $l_url,
						'large' => $l_url,
						'alt'   => (string) get_post_meta( $aid, '_wp_attachment_image_alt', true ) ?: $p->get_name(),
					);
				}
			}
		}
		if ( empty( $gallery ) && function_exists( 'wc_placeholder_img_src' ) ) {
			$ph = wc_placeholder_img_src( 'woocommerce_single' );
			$gallery[] = array( 'id' => 0, 'url' => $ph, 'thumb' => $ph, 'large' => $ph, 'alt' => $p->get_name() );
		}

		// Categories.
		$cats      = array();
		$cat_terms = get_the_terms( $product_id, 'product_cat' );
		if ( is_array( $cat_terms ) ) {
			foreach ( $cat_terms as $ct ) {
				$cats[] = $ct->name;
			}
		}

		// Specifications & Attributes table.
		$specs = array();
		foreach ( $p->get_attributes() as $attr_key => $attr_obj ) {
			if ( ! is_object( $attr_obj ) || ! method_exists( $attr_obj, 'get_visible' ) || ! $attr_obj->get_visible() ) {
				continue;
			}
			$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $attr_key, $p ) : (string) $attr_key;
			$vals  = array();
			if ( $attr_obj->is_taxonomy() ) {
				$terms = wc_get_product_terms( $product_id, $attr_key, array( 'fields' => 'names' ) );
				if ( is_array( $terms ) ) {
					$vals = $terms;
				}
			} else {
				$vals = (array) $attr_obj->get_options();
			}
			if ( ! empty( $vals ) ) {
				$specs[] = array(
					'label' => wp_strip_all_tags( (string) $label ),
					'value' => implode( ', ', array_map( 'wp_strip_all_tags', $vals ) ),
				);
			}
		}
		if ( $p->has_weight() ) {
			$specs[] = array(
				'label' => self::t( 'qv_weight', $lang ),
				'value' => function_exists( 'wc_format_weight' ) ? wc_format_weight( (float) $p->get_weight() ) : ( $p->get_weight() . ' ' . get_option( 'woocommerce_weight_unit', 'kg' ) ),
			);
		}
		if ( $p->has_dimensions() ) {
			$specs[] = array(
				'label' => self::t( 'qv_dimensions', $lang ),
				'value' => function_exists( 'wc_format_dimensions' ) ? wc_format_dimensions( $p->get_dimensions( false ) ) : '',
			);
		}

		// Variations + Showcase-grade Swatch Bundle (image/color/label swatches + WoodMart variation gallery).
		$is_var = $p instanceof \WC_Product_Variable || $p->is_type( 'variable' );
		$bundle = array( 'groups' => array(), 'variations' => array(), 'matrix' => null, 'variation_galleries' => array() );
		if ( $is_var && $p instanceof \WC_Product_Variable ) {
			try {
				$bundle = self::build_product_swatch_bundle( $p, $lang, 6, 36 );
			} catch ( \Throwable $e ) {
				$bundle = array( 'groups' => array(), 'variations' => array(), 'matrix' => null, 'variation_galleries' => array() );
			}
		}
		$variations     = $bundle['variations'];
		$selected_attrs = array();

		if ( $is_var ) {
			if ( $current_vid > 0 ) {
				foreach ( $variations as $vr ) {
					if ( (int) $vr['id'] === $current_vid && ! empty( $vr['attrs'] ) ) {
						$selected_attrs = $vr['attrs'];
						break;
					}
				}
			}
			if ( empty( $selected_attrs ) && method_exists( $p, 'get_default_attributes' ) ) {
				foreach ( (array) $p->get_default_attributes() as $dk => $dv ) {
					if ( '' !== (string) $dv ) {
						$selected_attrs[ 'attribute_' . sanitize_title( (string) $dk ) ] = (string) $dv;
					}
				}
			}
			if ( empty( $selected_attrs ) ) {
				foreach ( $variations as $vr ) {
					if ( ! empty( $vr['in_stock'] ) && ! empty( $vr['attrs'] ) ) {
						$selected_attrs = $vr['attrs'];
						if ( $current_vid <= 0 ) {
							$current_vid = (int) $vr['id'];
						}
						break;
					}
				}
			}
		}

		// Clean plain short description (no raw HTML entities/tags printed verbatim).
		$short_raw = trim( (string) $p->get_short_description() );
		if ( '' === $short_raw ) {
			$short_raw = trim( (string) $p->get_description() );
		}
		$short_plain = wp_strip_all_tags( strip_shortcodes( $short_raw ) );
		$short_plain = preg_replace( '/\s+/u', ' ', trim( (string) $short_plain ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $short_plain, 'UTF-8' ) > 360 ) {
			$short_plain = mb_substr( $short_plain, 0, 360, 'UTF-8' ) . '…';
		}

		// Stock & Discount.
		$in_stock    = $p->is_in_stock();
		$stk_qty     = $p->managing_stock() ? (int) $p->get_stock_quantity() : 0;
		$low_thresh  = max( 1, (int) ( $cfg['low_stock_threshold'] ?? 5 ) );
		$stock_label = ! $in_stock
			? self::t( 'qv_out_of_stock', $lang )
			: ( ( $stk_qty > 0 && $stk_qty <= $low_thresh )
				? sprintf( self::t( 'low_stock_only', $lang ), $stk_qty )
				: self::t( 'qv_in_stock', $lang ) );

		$discount_pct = 0;
		$sale_p       = (float) $p->get_price();
		$reg_p        = (float) $p->get_regular_price();
		if ( ! $is_var && $p->is_on_sale() && $reg_p > 0 && $sale_p < $reg_p ) {
			$discount_pct = (int) round( ( ( $reg_p - $sale_p ) / $reg_p ) * 100 );
		}

		$earn_pts = 0;
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled() && method_exists( Loyalty_Points::class, 'get_product_earn_points' ) ) {
			$earn_pts = (int) Loyalty_Points::get_product_earn_points( $p );
		}

		$permalink = (string) $p->get_permalink();

		return array(
			'ok'                  => true,
			'id'                  => $product_id,
			'name'                => $p->get_name(),
			'link'                => $permalink,
			'permalink'           => $permalink,
			'sku'                 => (string) $p->get_sku(),
			'categories'          => array_slice( $cats, 0, 4 ),
			'type'                => $is_var ? 'variable' : (string) $p->get_type(),
			'is_variable'         => $is_var,
			'price_html'          => $p->get_price_html(),
			'discount_pct'        => $discount_pct,
			'in_stock'            => $in_stock,
			'stock_label'         => $stock_label,
			'rating_avg'          => (float) $p->get_average_rating(),
			'review_count'        => (int) $p->get_review_count(),
			'short_desc'          => $short_plain,
			'gallery'             => $gallery,
			'specs'               => $specs,
			'attributes'          => $specs,
			'variations'          => $variations,
			'variants'            => $variations,
			'swatch_groups'       => $bundle['groups'],
			'var_matrix'          => $bundle['matrix'],
			'variation_galleries' => $bundle['variation_galleries'],
			'selected_attrs'      => $selected_attrs,
			'earn_pts'            => $earn_pts,
			'cart_key'            => $cart_key,
			'current_vid'         => $current_vid,
			'ajax_add'            => ( ( $p->is_type( 'simple' ) && $p->is_purchasable() && $in_stock ) || ( $is_var && ! empty( $variations ) ) ),
		);
	}

	/**
	 * Save a Cart item into WooCommerce Session ("Saved for Later") so shoppers can hold items without deleting permanently.
	 * Accepts either a WooCommerce cart_item_key (removing it from live cart) or a direct product ID.
	 *
	 * @param int|string            $product_or_cart_key Cart key string or product ID.
	 * @param int                   $variation_id        Variation ID (0 for simple).
	 * @param array<string, string> $variation_attrs     Variation attribute slugs.
	 */
	public static function save_item_for_later( $product_or_cart_key, int $variation_id = 0, array $variation_attrs = array() ): void {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}
		$qty        = 1;
		$product_id = 0;

		if ( is_string( $product_or_cart_key ) && '' !== $product_or_cart_key && WC()->cart ) {
			$item = WC()->cart->get_cart_item( $product_or_cart_key );
			if ( is_array( $item ) && ! empty( $item ) ) {
				$product_id      = absint( $item['product_id'] ?? 0 );
				$variation_id    = absint( $item['variation_id'] ?? 0 );
				$variation_attrs = is_array( $item['variation'] ?? null ) ? $item['variation'] : array();
				$qty             = max( 1, absint( $item['quantity'] ?? 1 ) );
				WC()->cart->remove_cart_item( $product_or_cart_key );
			} else {
				$product_id = absint( $product_or_cart_key );
			}
		} else {
			$product_id = absint( $product_or_cart_key );
		}

		if ( $product_id <= 0 ) {
			return;
		}
		$saved = WC()->session->get( self::SESSION_SAVED_LATER, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$skey = sanitize_key( $product_id . '_' . $variation_id );
		$saved[ $skey ] = array(
			'key'             => $skey,
			'product_id'      => $product_id,
			'variation_id'    => $variation_id,
			'variation'       => $variation_attrs,
			'variation_attrs' => $variation_attrs,
			'qty'             => $qty,
			'saved_at'        => time(),
		);
		WC()->session->set( self::SESSION_SAVED_LATER, $saved );
	}

	/**
	 * Pop or remove an item from the "Saved for Later" list.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function pop_saved_item( string $saved_key, bool $discard = true ): ?array {
		if ( '' === $saved_key || ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return null;
		}
		$saved = WC()->session->get( self::SESSION_SAVED_LATER, array() );
		if ( ! is_array( $saved ) || empty( $saved[ $saved_key ] ) ) {
			return null;
		}
		$entry = $saved[ $saved_key ];
		if ( $discard ) {
			unset( $saved[ $saved_key ] );
			WC()->session->set( self::SESSION_SAVED_LATER, $saved );
		}
		return is_array( $entry ) ? $entry : null;
	}

	/**
	 * Retrieve enriched Saved-for-Later items for rendering.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_saved_items( string $lang = 'en' ): array {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$raw = WC()->session->get( self::SESSION_SAVED_LATER, array() );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $skey => $entry ) {
			$pid = absint( $entry['product_id'] ?? 0 );
			$vid = absint( $entry['variation_id'] ?? 0 );
			$p   = wc_get_product( $vid > 0 ? $vid : $pid );
			if ( ! $p || ! $p->exists() ) {
				continue;
			}
			$img_html = $p->get_image( 'woocommerce_single', array( 'loading' => 'lazy' ) );
			$vlabels  = array();
			$v_attrs  = is_array( $entry['variation_attrs'] ?? null ) ? $entry['variation_attrs'] : ( is_array( $entry['variation'] ?? null ) ? $entry['variation'] : array() );
			foreach ( $v_attrs as $ak => $av ) {
				if ( '' === (string) $av ) {
					continue;
				}
				$tax_name = str_replace( 'attribute_', '', (string) $ak );
				if ( taxonomy_exists( $tax_name ) ) {
					$term      = get_term_by( 'slug', (string) $av, $tax_name );
					$vlabels[] = $term ? $term->name : (string) $av;
				} else {
					$vlabels[] = (string) $av;
				}
			}
			$out[] = array(
				'id'           => (string) $skey,
				'saved_key'    => (string) $skey,
				'product_id'   => $pid,
				'variation_id' => $vid,
				'name'         => $p->get_name(),
				'var_label'    => implode( ' · ', $vlabels ),
				'permalink'    => $p->get_permalink(),
				'image'        => $img_html,
				'thumb'        => $img_html,
				'price_html'   => $p->get_price_html(),
				'in_stock'     => $p->is_in_stock() && $p->is_purchasable(),
				'stock_label'  => $p->is_in_stock() ? self::t( 'qv_in_stock', $lang ) : self::t( 'qv_out_of_stock', $lang ),
			);
		}
		return $out;
	}

	/**
	 * Build a single-use, HMAC-signed Shareable Cart URL (?wsp_share_bag=<token>) from live cart contents.
	 */
	public static function build_share_bag_url(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		}
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::AUTO_GIFT_META_KEY ] ) ) {
				continue;
			}
			$pid = absint( $item['product_id'] ?? 0 );
			$vid = absint( $item['variation_id'] ?? 0 );
			$qty = max( 1, min( 99, absint( $item['quantity'] ?? 1 ) ) );
			if ( $pid > 0 ) {
				$items[] = array(
					'pid' => $pid,
					'vid' => $vid,
					'qty' => $qty,
				);
			}
		}
		$base = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		if ( empty( $items ) ) {
			return $base;
		}
		$payload_json = (string) wp_json_encode( $items );
		$payload_hash = md5( $payload_json );

		$token = '';
		if ( WC()->session && method_exists( WC()->session, 'get' ) ) {
			$cached = WC()->session->get( 'wsp_share_bag_ref' );
			if ( is_array( $cached ) && ( $cached['hash'] ?? '' ) === $payload_hash && ! empty( $cached['token'] ) ) {
				$existing = get_transient( 'wsp_share_bag_' . sanitize_key( (string) $cached['token'] ) );
				if ( is_array( $existing ) && ! empty( $existing['sig'] ) ) {
					$token = sanitize_key( (string) $cached['token'] );
				}
			}
		}

		if ( '' === $token ) {
			try {
				$token = bin2hex( random_bytes( 16 ) );
			} catch ( \Throwable $e ) {
				$token = strtolower( wp_generate_password( 32, false, false ) );
			}
			$sig = hash_hmac( 'sha256', $payload_json, wp_salt( 'nonce' ) );
			set_transient(
				'wsp_share_bag_' . $token,
				array(
					'items' => $items,
					'sig'   => $sig,
				),
				DAY_IN_SECONDS
			);
			if ( WC()->session && method_exists( WC()->session, 'set' ) ) {
				WC()->session->set(
					'wsp_share_bag_ref',
					array(
						'hash'  => $payload_hash,
						'token' => $token,
					)
				);
			}
		}

		return add_query_arg( 'wsp_share_bag', $token, $base );
	}

	/**
	 * Safely import a single-use, HMAC-verified shared cart link (?wsp_share_bag=<token>).
	 */
	public static function maybe_import_shared_bag(): void {
		if ( is_admin() || empty( $_GET['wsp_share_bag'] ) || ! function_exists( 'WC' ) || ! Luxury_Cart::ensure_cart() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = sanitize_key( wp_unslash( (string) $_GET['wsp_share_bag'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $token || strlen( $token ) < 16 ) {
			return;
		}
		$transient_key = 'wsp_share_bag_' . $token;
		$stored        = get_transient( $transient_key );
		// Single-use: consume token immediately upon lookup so replay hits are rejected.
		delete_transient( $transient_key );

		if ( ! is_array( $stored ) || empty( $stored['items'] ) || ! is_array( $stored['items'] ) || empty( $stored['sig'] ) ) {
			return;
		}
		$expected_sig = hash_hmac( 'sha256', (string) wp_json_encode( $stored['items'] ), wp_salt( 'nonce' ) );
		if ( ! hash_equals( $expected_sig, (string) $stored['sig'] ) ) {
			return;
		}

		$added = 0;
		foreach ( array_slice( $stored['items'], 0, 50 ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pid = absint( $row['pid'] ?? 0 );
			$vid = absint( $row['vid'] ?? 0 );
			$qty = max( 1, min( 99, absint( $row['qty'] ?? 1 ) ) );
			if ( $pid <= 0 ) {
				continue;
			}
			$p = wc_get_product( $vid > 0 ? $vid : $pid );
			if ( ! $p || ! $p->exists() || 'publish' !== get_post_status( $pid ) || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
				continue;
			}
			$attrs = ( $vid > 0 && method_exists( $p, 'get_variation_attributes' ) ) ? $p->get_variation_attributes() : array();
			WC()->cart->add_to_cart( $pid, $qty, $vid, $attrs );
			$added++;
		}
		if ( $added > 0 ) {
			WC()->cart->maybe_set_cart_cookies();
			wp_safe_redirect( remove_query_arg( 'wsp_share_bag' ) );
			exit;
		}
	}

	/**
	 * Format an accurate Estimated Delivery Window badge string across supported languages.
	 */
	public static function get_estimated_delivery_text( int $min_days, int $max_days, string $lang = 'en' ): string {
		$min_days = max( 1, $min_days );
		$max_days = max( $min_days, $max_days );
		return sprintf( self::t( 'est_delivery_range', $lang ), $min_days, $max_days );
	}
}
