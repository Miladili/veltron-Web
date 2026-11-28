<?php
/**
 * Veltron AI Catalog Engine — the semantic brain behind the internal (no-API) mode.
 *
 * Responsibilities:
 *  - Build a cached, language-aware snapshot of the live WooCommerce catalog
 *    (title, SKU, categories, tags, attributes, price, stock, rating, sales).
 *  - Understand free-text shopping requests in EN / DE / FR / FA / AR / NL / ES / IT / TR / RU
 *    through a cross-language concept lexicon (colours, materials, product types,
 *    occasions, seasons, scent families, audiences, price intents).
 *  - Extract hard constraints (max/min price, in-stock only, on-sale only).
 *  - Recover from typos using trigram similarity + Levenshtein distance.
 *  - Rank candidates with a transparent, explainable score.
 *  - Render product-card payloads that the concierge, smart search and quiz
 *    widgets can inject straight into the DOM.
 *
 * This class deliberately contains no network calls: it is the zero-cost engine
 * that keeps working when no API key is configured.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Catalog {

	const INDEX_TTL  = 900; // 15 minutes.
	const INDEX_LIMIT = 1200;

	/**
	 * In-request memoised index.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $index_memo = null;

	/* ---------------------------------------------------------------------
	 * Text normalisation
	 * ------------------------------------------------------------------ */

	/**
	 * Normalise Arabic/Persian glyph variants and strip diacritics/ZWNJ.
	 *
	 * @param string $text Raw text.
	 */
	public static function normalize_script( string $text ): string {
		$text = preg_replace( '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $text ); // Tashkeel / harakat.
		$text = str_replace( array( 'ي', 'ى', 'ئ' ), 'ی', (string) $text );
		$text = str_replace( array( 'ك' ), 'ک', (string) $text );
		$text = str_replace( array( 'ة', 'ۀ' ), 'ه', (string) $text );
		$text = str_replace( array( "\xE2\x80\x8C", "\xE2\x80\x8D" ), ' ', (string) $text ); // ZWNJ / ZWJ.
		$text = preg_replace( '/[\x{200B}-\x{200F}\x{FEFF}]/u', '', (string) $text ); // Zero-width & bidi marks.
		return (string) $text;
	}

	/**
	 * Full pipeline: script normalise → ASCII fold → collapse whitespace.
	 *
	 * @param string $text Raw text.
	 */
	public static function normalize( string $text ): string {
		$text = self::normalize_script( $text );
		$text = function_exists( 'wsp_ascii_fold' ) ? wsp_ascii_fold( $text ) : mb_strtolower( $text );
		$text = preg_replace( '/[^\p{L}\p{N}\s+\-]/u', ' ', (string) $text );
		$text = preg_replace( '/\s+/u', ' ', (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Split normalised text into meaningful tokens (removing stopwords).
	 *
	 * @param string $text Normalised text.
	 * @param string $lang Language hint.
	 * @return array<int, string>
	 */
	public static function tokens( string $text, string $lang = 'en' ): array {
		$parts = preg_split( '/[\s\-]+/u', self::normalize( $text ) );
		$parts = array_values( array_filter( array_map( 'trim', (array) $parts ) ) );
		$stop  = self::stopwords( $lang );
		$out   = array();
		foreach ( $parts as $p ) {
			if ( '' === $p ) {
				continue;
			}
			if ( in_array( $p, $stop, true ) && strlen( $p ) <= 4 ) {
				continue;
			}
			$out[] = $p;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Multilingual stopword list.
	 *
	 * @param string $lang Language code.
	 * @return array<int, string>
	 */
	public static function stopwords( string $lang = 'en' ): array {
		$base = array(
			'a', 'an', 'the', 'of', 'for', 'to', 'and', 'or', 'in', 'on', 'at', 'with', 'is', 'are', 'am', 'be',
			'i', 'me', 'my', 'we', 'you', 'your', 'it', 'this', 'that', 'some', 'any', 'please', 'would', 'like',
			'want', 'need', 'looking', 'look', 'show', 'find', 'give', 'recommend', 'suggest', 'something', 'best',
			'good', 'buy', 'under', 'below', 'max', 'until', 'lt', 'up',
		);
		$map  = array(
			'de' => array( 'ein', 'eine', 'einen', 'einem', 'der', 'die', 'das', 'den', 'dem', 'des', 'und', 'oder', 'für', 'fur', 'mit', 'zu', 'zum', 'zur', 'ich', 'mir', 'mich', 'mein', 'meine', 'suche', 'suchen', 'möchte', 'moechte', 'will', 'brauche', 'empfehlen', 'empfehlung', 'etwas', 'was', 'gibt', 'es', 'ist', 'sind', 'bis', 'unter', 'haben', 'hätte', 'haette' ),
			'fr' => array( 'un', 'une', 'des', 'le', 'la', 'les', 'de', 'du', 'et', 'ou', 'pour', 'avec', 'je', 'me', 'moi', 'mon', 'ma', 'mes', 'cherche', 'recherche', 'voudrais', 'veux', 'besoin', 'recommandez', 'conseille', 'quelque', 'chose', 'qui', 'est', 'sont', 'jusqu', 'sous', 'moins', 'de', 'recommande' ),
			'fa' => array( 'یک', 'یه', 'برای', 'تا', 'با', 'از', 'که', 'را', 'می', 'میخوام', 'می‌خوام', 'میخواهم', 'می‌خواهم', 'میخواستم', 'پیدا', 'کن', 'کنم', 'چی', 'چیه', 'چیزی', 'دارید', 'دارین', 'چی', 'چه', 'من', 'منو', 'به', 'بهترین', 'پیشنهاد', 'معرفی', 'کنید', 'هست', 'است', 'بودجه', 'زیر', 'حدود', 'دنبال', 'هستم', 'میگردم', 'می‌گردم', 'لطفا', 'لطفاً', 'میخوام' ),
			'ar' => array( 'في', 'من', 'إلى', 'الى', 'على', 'مع', 'أن', 'ان', 'أو', 'او', 'هو', 'هي', 'أنا', 'انا', 'أريد', 'اريد', 'أبحث', 'ابحث', 'عن', 'اقترح', 'اقترحي', 'شيء', 'شي', 'ما', 'هل', 'لديكم', 'تحت', 'حتى' ),
			'nl' => array( 'een', 'de', 'het', 'van', 'voor', 'met', 'en', 'of', 'ik', 'mij', 'mijn', 'zoek', 'zoeken', 'wil', 'wil graag', 'nodig', 'raad', 'aanbevelen', 'iets', 'wat', 'is', 'zijn', 'tot', 'onder', 'max' ),
			'es' => array( 'el', 'la', 'los', 'las', 'un', 'una', 'de', 'del', 'y', 'o', 'para', 'con', 'yo', 'mi', 'busco', 'quiero', 'necesito', 'recomienda', 'algo', 'que', 'es', 'son', 'hasta', 'bajo', 'menos' ),
			'it' => array( 'il', 'lo', 'la', 'i', 'gli', 'le', 'un', 'una', 'di', 'del', 'e', 'o', 'per', 'con', 'io', 'mio', 'cerco', 'voglio', 'ho bisogno', 'consiglia', 'qualcosa', 'che', 'è', 'sono', 'fino', 'sotto', 'meno' ),
			'tr' => array( 'bir', 've', 'veya', 'için', 'ile', 'ben', 'benim', 'arıyorum', 'istiyorum', 'ihtiyacım', 'öner', 'tavsiye', 'birşey', 'ne', 'var', 'kadar', 'altında', 'en' ),
			'ru' => array( 'и', 'или', 'для', 'с', 'я', 'мне', 'мой', 'ищу', 'хочу', 'нужен', 'посоветуйте', 'что', 'до', 'под', 'менее', 'есть' ),
		);
		$lang_stop = $map[ strtolower( substr( $lang, 0, 2 ) ) ] ?? array();
		return array_values( array_unique( array_merge( $base, $lang_stop ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Concept lexicon (cross-language)
	 * ------------------------------------------------------------------ */

	/**
	 * Canonical concepts with multilingual trigger words.
	 *
	 * Each entry: concept => [ group, [ words... ] ].
	 * Matching happens in both directions: a query word can expand to a concept,
	 * and product text is checked for any word of the concept.
	 *
	 * @return array<string, array{0:string, 1:array<int, string>}>
	 */
	public static function lexicon(): array {
		static $lex = null;
		if ( null !== $lex ) {
			return $lex;
		}
		$lex = array(
			// ---- Colours ----
			'black'      => array( 'color', array( 'black', 'schwarz', 'noir', 'negro', 'nero', 'siyah', 'مشکی', 'سیاه', 'أسود', 'zwart' ) ),
			'white'      => array( 'color', array( 'white', 'weiss', 'weiß', 'blanc', 'blanco', 'bianco', 'beyaz', 'سفید', 'أبيض', 'wit' ) ),
			'gold'       => array( 'color', array( 'gold', 'golden', 'vergoldet', 'or', 'oro', 'altin', 'altın', 'طلایی', 'طلا', 'ذهبي', 'goud' ) ),
			'silver'     => array( 'color', array( 'silver', 'silber', 'argent', 'plata', 'argento', 'gumus', 'gümüş', 'نقره', 'نقره‌ای', 'فضي', 'zilver' ) ),
			'rose_gold'  => array( 'color', array( 'rose gold', 'rosegold', 'rosé', 'rosenquarz', 'oro rosa', 'طلای رز', 'روزگلد', 'وردي ذهبي' ) ),
			'blue'       => array( 'color', array( 'blue', 'blau', 'bleu', 'azul', 'blu', 'mavi', 'آبی', 'ابی', 'أزرق', 'blauw' ) ),
			'navy'       => array( 'color', array( 'navy', 'marine', 'marino', 'dunkelblau', 'سرمه‌ای', 'سرمه ای', 'كحلي' ) ),
			'red'        => array( 'color', array( 'red', 'rot', 'rouge', 'rojo', 'rosso', 'kirmizi', 'kırmızı', 'قرمز', 'أحمر', 'rood' ) ),
			'green'      => array( 'color', array( 'green', 'grun', 'grün', 'vert', 'verde', 'yesil', 'yeşil', 'سبز', 'أخضر', 'groen' ) ),
			'pink'       => array( 'color', array( 'pink', 'rosa', 'rose', 'rosado', 'pembe', 'صورتی', 'وردي', 'roze' ) ),
			'brown'      => array( 'color', array( 'brown', 'braun', 'marron', 'cafe', 'café', 'kahverengi', 'قهوه‌ای', 'قهوه ای', 'بني', 'bruin' ) ),
			'beige'      => array( 'color', array( 'beige', 'sand', 'cream', 'creme', 'crème', 'nude', 'کرم', 'بژ', 'بيج' ) ),
			'gray'       => array( 'color', array( 'grey', 'gray', 'grau', 'gris', 'grigio', 'gri', 'خاکستری', 'خاکستري', 'رمادي', 'grijs' ) ),
			'purple'     => array( 'color', array( 'purple', 'violet', 'lila', 'morado', 'viola', 'mor', 'بنفش', 'أرجواني', 'paars' ) ),
			'orange'     => array( 'color', array( 'orange', 'naranja', 'arancio', 'turuncu', 'نارنجی', 'برتقالي', 'oranje' ) ),
			'turquoise'  => array( 'color', array( 'turquoise', 'turkis', 'turquesa', 'فیروزه‌ای', 'فيروزي', 'turkoois' ) ),
			'yellow'     => array( 'color', array( 'yellow', 'gelb', 'jaune', 'amarillo', 'giallo', 'sari', 'sarı', 'زرد', 'أصفر', 'geel' ) ),
			'multicolor' => array( 'color', array( 'multicolor', 'multicolour', 'mehrfarbig', 'multi', 'رنگارنگ', 'متعدد الألوان' ) ),

			// ---- Materials ----
			'leather'    => array( 'material', array( 'leather', 'leder', 'cuir', 'cuero', 'pelle', 'deri', 'چرم', 'جلد', 'leer' ) ),
			'suede'      => array( 'material', array( 'suede', 'wildleder', 'daim', 'ante', 'جیر', 'شامواه', 'شامواه' ) ),
			'cotton'     => array( 'material', array( 'cotton', 'baumwolle', 'coton', 'algodon', 'algodón', 'cotone', 'pamuk', 'پنبه', 'قطن', 'katoen' ) ),
			'silk'       => array( 'material', array( 'silk', 'seide', 'soie', 'seda', 'seta', 'ipek', 'ابریشم', 'حرير', 'zijde' ) ),
			'wool'       => array( 'material', array( 'wool', 'wolle', 'laine', 'lana', 'pashmina', 'پشم', 'صوف', 'wol' ) ),
			'cashmere'   => array( 'material', array( 'cashmere', 'kaschmir', 'cachemire', 'cachemira', 'کشمیر', 'كشمير' ) ),
			'linen'      => array( 'material', array( 'linen', 'leinen', 'lin', 'lino', 'keten', 'کتان', 'كتان', 'linnen' ) ),
			'velvet'     => array( 'material', array( 'velvet', 'samt', 'velours', 'terciopelo', 'vendetta', 'مخمل', 'مخمل' ) ),
			'denim'      => array( 'material', array( 'denim', 'jeans', 'جین', 'دنیم' ) ),
			'gold_metal' => array( 'material', array( '18k', '18kt', '14k', '22k', 'gold plated', 'vergoldet', 'plaqué', 'طلای ۱۸', 'طلا ۱۸', 'قیراط' ) ),
			'silver_925' => array( 'material', array( '925', 'sterling', 'sterlingsilber', 'نقره ۹۲۵', 'نقره 925', 'فضة ٩٢٥' ) ),
			'steel'      => array( 'material', array( 'steel', 'stahl', 'acier', 'acero', 'acciaio', 'celik', 'çelik', 'فولاد', 'استیل', 'صلب' ) ),
			'wood'       => array( 'material', array( 'wood', 'wooden', 'holz', 'bois', 'madera', 'legno', 'ahşap', 'چوب', 'خشب', 'hout' ) ),
			'glass'      => array( 'material', array( 'glass', 'glas', 'verre', 'vidrio', 'vetro', 'cam', 'شیشه', 'زجاج', 'glas' ) ),
			'ceramic'    => array( 'material', array( 'ceramic', 'keramik', 'ceramique', 'cerámica', 'ceramica', 'seramik', 'سرامیک', 'سيراميك' ) ),
			'plastic'    => array( 'material', array( 'plastic', 'plastik', 'plastique', 'plastico', 'plastica', 'پلاستیک', 'بلاستيك', 'plastic' ) ),
			'metal'      => array( 'material', array( 'metal', 'metall', 'metallo', 'metálico', 'فلز', 'معدن', 'metaal' ) ),

			// ---- Product types ----
			'bag'        => array( 'product', array( 'bag', 'tasche', 'handtasche', 'sac', 'bolso', 'bolsa', 'borsa', 'canta', 'çanta', 'کیف', 'حقيبة', 'handtas', 'tote', 'shopper' ) ),
			'backpack'   => array( 'product', array( 'backpack', 'rucksack', 'sac a dos', 'mochila', 'zaino', 'sirt cantasi', 'sırt çantası', 'کوله', 'کوله‌پشتی', 'حقيبة ظهر', 'rugzak' ) ),
			'wallet'     => array( 'product', array( 'wallet', 'geldbörse', 'portemonnaie', 'portefeuille', 'billetera', 'portafoglio', 'cuzdan', 'cüzdan', 'کیف پول', 'محفظة', 'portemonnee' ) ),
			'watch'      => array( 'product', array( 'watch', 'uhr', 'armbanduhr', 'montre', 'reloj', 'orologio', 'saat', 'ساعت', 'ساعة', 'horloge' ) ),
			'necklace'   => array( 'product', array( 'necklace', 'halskette', 'collier', 'collar', 'collana', 'kolye', 'گردنبند', 'قلادة', 'ketting' ) ),
			'ring'       => array( 'product', array( 'ring', 'ringe', 'bague', 'anillo', 'anello', 'yuzuk', 'یüzük', 'انگشتر', 'خاتم', 'ring' ) ),
			'bracelet'   => array( 'product', array( 'bracelet', 'armband', 'armreif', 'pulsera', 'bracciale', 'bileklik', 'دستبند', 'سوار', 'إسوارة', 'armband' ) ),
			'earrings'   => array( 'product', array( 'earring', 'earrings', 'ohrring', 'ohrringe', 'boucles', 'pendientes', 'orecchini', 'küpe', 'kupe', 'گوشواره', 'أقراط', 'oorbellen' ) ),
			'perfume'    => array( 'product', array( 'perfume', 'fragrance', 'parfum', 'parfuem', 'parfüm', 'parfum', 'perfume', 'عطر', 'ادکلن', 'عطر', 'geur', 'eau de parfum', 'edp', 'edt', 'cologne' ) ),
			'skincare'   => array( 'product', array( 'skincare', 'creme', 'cream', 'crème', 'serum', 'lotion', 'hydrating', 'moisturizer', 'مرطوب', 'کرم', 'سرم', 'كريم', 'سيروم', 'huidverzorging' ) ),
			'makeup'     => array( 'product', array( 'makeup', 'make-up', 'lipstick', 'mascara', 'foundation', 'eyeshadow', 'blush', 'آرایش', 'رژ', 'ریمل', 'أحمر شفاه', 'make-up' ) ),
			'shoes'      => array( 'product', array( 'shoe', 'shoes', 'schuh', 'schuhe', 'chaussure', 'zapato', 'scarpa', 'ayakkabi', 'ayakkabı', 'کفش', 'حذاء', 'schoen', 'sneaker', 'sneakers', 'boot', 'boots', 'stiefel', 'bottes', 'botas', 'stivali', 'چکمه', 'بوت' ) ),
			'dress'      => array( 'product', array( 'dress', 'kleid', 'robe', 'vestido', 'abito', 'elbise', 'پیراهن', 'لباس', 'فستان', 'jurk' ) ),
			'shirt'      => array( 'product', array( 'shirt', 'hemd', 'chemise', 'camisa', 'camicia', 'gomlek', 'gömlek', 'پیراهن', 'قميص', 'overhemd', 'blouse' ) ),
			'tshirt'     => array( 'product', array( 't-shirt', 'tshirt', 'tee', 'polo', 'تیشرت', 'تی‌شرت', 'قميص قطني' ) ),
			'jacket'     => array( 'product', array( 'jacket', 'jacke', 'veste', 'chaqueta', 'giacca', 'ceket', 'کاپشن', 'ژاکت', 'سترة', 'jas' ) ),
			'hoodie'     => array( 'product', array( 'hoodie', 'kapuzenpullover', 'sweat', 'sudadera', 'felpa', 'kapsonlu', 'هودی', 'سويت شيرت' ) ),
			'jeans'      => array( 'product', array( 'jeans', 'denim', 'jean', 'vaquero', 'شلوار جین', 'بنطال جينز' ) ),
			'hat'        => array( 'product', array( 'hat', 'hut', 'cap', 'casquette', 'sombrero', 'cappello', 'sapka', 'şapka', 'کلاه', 'قبعة', 'hoed' ) ),
			'scarf'      => array( 'product', array( 'scarf', 'schal', 'echarpe', 'échappe', 'bufanda', 'sciarpa', 'atki', 'atkı', 'شال', 'روسری', 'وشاح', 'sjaal' ) ),
			'gloves'     => array( 'product', array( 'gloves', 'handschuh', 'gants', 'guantes', 'guanti', 'eldiven', 'دستکش', 'قفازات', 'handschoenen' ) ),
			'sunglasses' => array( 'product', array( 'sunglasses', 'sonnenbrille', 'lunettes', 'gafas', 'occhiali', 'gunes gozlugu', 'عینک آفتابی', 'نظارات شمسية', 'zonnebril' ) ),
			'laptop'     => array( 'product', array( 'laptop', 'notebook', 'macbook', 'لپ‌تاپ', 'لپ تاپ', 'لابتاپ', 'حاسوب محمول', 'laptop' ) ),
			'phone'      => array( 'product', array( 'phone', 'smartphone', 'handy', 'telefon', 'موبایل', 'گوشی', 'هاتف', 'telefoon' ) ),
			'mug'        => array( 'product', array( 'mug', 'cup', 'tasse', 'becher', 'taza', 'tazza', 'kupa', 'ماگ', 'لیوان', 'كوب', 'mok' ) ),
			'candle'     => array( 'product', array( 'candle', 'kerze', 'bougie', 'vela', 'candela', 'mum', 'شمع', 'شمعة', 'kaars' ) ),
			'lamp'       => array( 'product', array( 'lamp', 'lampe', 'lampara', 'lampada', 'lamba', 'چراغ', 'لامپ', 'مصباح', 'lamp' ) ),
			'pillow'     => array( 'product', array( 'pillow', 'kissen', 'oreiller', 'almohada', 'cuscino', 'yastik', 'بالش', 'وسادة', 'kussen' ) ),
			'blanket'    => array( 'product', array( 'blanket', 'decke', 'couverture', 'manta', 'coperta', 'battaniye', 'پتو', 'بطانية', 'deken' ) ),
			'coffee'     => array( 'product', array( 'coffee', 'kaffee', 'cafe', 'café', 'caffe', 'kahve', 'قهوه', 'قهوة', 'koffie' ) ),
			'tea'        => array( 'product', array( 'tea', 'tee', 'the', 'té', 'te', 'cay', 'çay', 'چای', 'شاي', 'thee' ) ),
			'chocolate'  => array( 'product', array( 'chocolate', 'schokolade', 'chocolat', 'chocolatina', 'cioccolato', 'cikolata', 'çikolata', 'شکلات', 'شوكولاتة', 'chocolade' ) ),
			'notebook'   => array( 'product', array( 'notebook', 'diary', 'journal', 'notizbuch', 'carnet', 'cuaderno', 'taccuino', 'defter', 'دفتر', 'مفكرة', 'notitieboek' ) ),
			'lighter'    => array( 'product', array( 'lighter', 'feuerzeug', 'briquet', 'encendedor', 'accendino', 'cakmak', 'çakmak', 'فندک', 'ولاعة', 'aansteker' ) ),
			'vape'       => array( 'product', array( 'vape', 'pod', 'vaporizer', 'e-cigarette', 'vape', 'eliquid', 'e-liquid', 'پاد', 'ویپ', 'سيجارة إلكترونية' ) ),

			// ---- Occasions ----
			'birthday'   => array( 'occasion', array( 'birthday', 'geburtstag', 'anniversaire', 'cumpleanos', 'cumpleaños', 'compleanno', 'dogum gunu', 'doğum günü', 'تولد', 'عيد ميلاد', 'verjaardag' ) ),
			'wedding'    => array( 'occasion', array( 'wedding', 'hochzeit', 'mariage', 'boda', 'matrimonio', 'dugun', 'düğün', 'عروسی', 'زفاف', 'bruiloft' ) ),
			'anniversary' => array( 'occasion', array( 'anniversary', 'jahrestag', 'jubilaum', 'jubiläum', 'aniversario', 'anniversario', 'yildonumu', 'yıldönümü', 'سالگرد', 'ذكرى', 'jubileum' ) ),
			'graduation' => array( 'occasion', array( 'graduation', 'abschluss', 'diplome', 'graduacion', 'graduación', 'mezuniyet', 'فارغ التحصیلی', 'تخرج', 'afstuderen' ) ),
			'valentine'  => array( 'occasion', array( 'valentine', 'valentinstag', 'saint-valentin', 'san valentin', 'sevgililer', 'ولنتاین', 'عيد الحب', 'valentijn' ) ),
			'christmas'  => array( 'occasion', array( 'christmas', 'weihnachten', 'noel', 'noël', 'navidad', 'natale', 'noel', 'کریسمس', 'عيد الميلاد', 'kerst' ) ),
			'newyear'    => array( 'occasion', array( 'new year', 'neujahr', 'nouvel an', 'ano nuevo', 'capodanno', 'yeni yil', 'yeni yıl', 'سال نو', 'راس السنة', 'nieuwjaar' ) ),
			'nowruz'     => array( 'occasion', array( 'nowruz', 'نوروز', 'عید نوروز', 'نوروزی' ) ),
			'gift'       => array( 'occasion', array( 'gift', 'present', 'geschenk', 'cadeau', 'regalo', 'regalo', 'hediye', 'هدیه', 'کادو', 'هدية', 'cadeau', 'kado' ) ),
			'business'   => array( 'occasion', array( 'business gift', 'firmengeschenk', 'cadeau entreprise', 'regalo empresa', 'kurumsal hediye', 'هدیه سازمانی', 'هدية عمل' ) ),
			'thankyou'   => array( 'occasion', array( 'thank you', 'danke', 'merci', 'gracias', 'grazie', 'tesekkur', 'teşekkür', 'تشکر', 'شكرا', 'bedankt' ) ),

			// ---- Audiences ----
			'women'      => array( 'audience', array( 'women', 'woman', 'damen', 'frau', 'femme', 'mujer', 'donna', 'kadin', 'kadın', 'زنانه', 'زن', 'نساء', 'dames', 'her' ) ),
			'men'        => array( 'audience', array( 'men', 'man', 'herren', 'mann', 'homme', 'hombre', 'uomo', 'erkek', 'مردانه', 'مرد', 'رجالي', 'heren', 'his' ) ),
			'kids'       => array( 'audience', array( 'kids', 'children', 'child', 'kinder', 'enfant', 'nino', 'niño', 'bambini', 'cocuk', 'çocuk', 'کودک', 'بچه', 'أطفال', 'kinderen' ) ),
			'unisex'     => array( 'audience', array( 'unisex', 'یونیسکس', 'للجنسين' ) ),
			'baby'       => array( 'audience', array( 'baby', 'newborn', 'baby', 'bebe', 'bebé', 'neugeboren', 'نوزاد', 'نوزاد', 'مولود' ) ),

			// ---- Attributes ----
			'waterproof' => array( 'attr', array( 'waterproof', 'water resistant', 'wasserdicht', 'wasserfest', 'imperméable', 'impermeable', 'antipioggia', 'su gecirmez', 'ضدآب', 'ضد آب', 'ضدآب', 'مقاوم للماء', 'waterdicht' ) ),
			'windproof'  => array( 'attr', array( 'windproof', 'winddicht', 'coupe-vent', 'cortavientos', 'antivento', 'ruzgara dayanikli', 'ضد باد', 'مقاوم للرياح' ) ),
			'organic'    => array( 'attr', array( 'organic', 'bio', 'biologisch', 'organique', 'organico', 'organico', 'organik', 'ارگانیک', 'آلی', 'عضوي', 'biologisch' ) ),
			'vegan'      => array( 'attr', array( 'vegan', 'vegan', 'vegane', 'végane', 'vegano', 'vegan', 'وگان', 'نباتي', 'veganistisch' ) ),
			'handmade'   => array( 'attr', array( 'handmade', 'handgemacht', 'fait main', 'hecho a mano', 'fatto a mano', 'el yapimi', 'el yapımı', 'دست ساز', 'دست‌ساز', 'صناعة يدوية', 'handgemaakt' ) ),
			'luxury'     => array( 'attr', array( 'luxury', 'luxus', 'luxe', 'lujo', 'lusso', 'luks', 'lüks', 'لوکس', 'لاکچری', 'فاخر', 'فخم', 'luxe' ) ),
			'premium'    => array( 'attr', array( 'premium', 'premium', 'hochwertig', 'haut de gamme', 'alta gama', 'ust seviye', 'پریمیوم', 'ممتاز', 'premium' ) ),
			'cheap'      => array( 'attr', array( 'cheap', 'budget', 'gunstig', 'günstig', 'billig', 'pas cher', 'economique', 'économique', 'barato', 'economico', 'ekonomik', 'ارزان', 'اقتصادی', 'رخيص', 'goedkoop' ) ),
			'new'        => array( 'attr', array( 'new', 'neu', 'nouveau', 'nuevo', 'nuovo', 'yeni', 'جدید', 'جديد', 'nieuw' ) ),
			'bestseller' => array( 'attr', array( 'bestseller', 'best seller', 'best-seller', 'beliebt', 'populaire', 'popular', 'populair', 'پرفروش', 'محبوب', 'الأكثر مبيعاً' ) ),
			'wireless'   => array( 'attr', array( 'wireless', 'kabellos', 'sans fil', 'inalambrico', 'inalámbrico', 'senza fili', 'kablosuz', 'بی سیم', 'بی‌سیم', 'لاسلكي', 'draadloos' ) ),
			'bluetooth'  => array( 'attr', array( 'bluetooth', 'بلوتوث', 'bluetooth' ) ),
			'antitheft'  => array( 'attr', array( 'anti-theft', 'antitheft', 'diebstahlschutz', 'antivol', 'antirrobo', 'hirsizlik', 'ضد سرقت', 'مضاد للسرقة' ) ),
			'mini'       => array( 'attr', array( 'mini', 'small', 'klein', 'petit', 'pequeno', 'piccolo', 'kucuk', 'küçük', 'کوچک', 'صغير', 'klein' ) ),
			'large'      => array( 'attr', array( 'large', 'big', 'gross', 'groß', 'grand', 'grande', 'buyuk', 'büyük', 'بزرگ', 'كبير', 'groot' ) ),
			'eco'        => array( 'attr', array( 'eco', 'sustainable', 'nachhaltig', 'durable', 'sostenible', 'sostenibile', 'surdulebilir', 'سازگار با محیط زیست', 'مستدام' ) ),
			'longlasting' => array( 'attr', array( 'long lasting', 'long-lasting', 'langanhaltend', 'longue tenue', 'larga duracion', 'larga duración', 'uzun omurlu', 'ماندگار', 'ماندگاری بالا', 'طويل الأمد' ) ),

			// ---- Seasons ----
			'summer'     => array( 'season', array( 'summer', 'sommer', 'ete', 'été', 'verano', 'estate', 'yaz', 'تابستان', 'تابستانی', 'صيف', 'zomer' ) ),
			'winter'     => array( 'season', array( 'winter', 'hiver', 'invierno', 'inverno', 'kis', 'kış', 'زمستان', 'زمستانی', 'شتاء', 'winter' ) ),
			'spring'     => array( 'season', array( 'spring', 'fruhling', 'frühling', 'printemps', 'primavera', 'ilkbahar', 'بهار', 'بهاری', 'ربيع', 'lente' ) ),
			'autumn'     => array( 'season', array( 'autumn', 'fall', 'herbst', 'automne', 'otono', 'otoño', 'autunno', 'sonbahar', 'پاییز', 'پاییزی', 'خريف', 'herfst' ) ),

			// ---- Scent families ----
			'fresh'      => array( 'scent', array( 'fresh', 'frisch', 'frais', 'fresco', 'fresca', 'ferah', 'خنک', 'تازه', 'منعش', 'fris' ) ),
			'woody'      => array( 'scent', array( 'woody', 'wood', 'holzig', 'boise', 'boisé', 'amaderado', 'legnoso', 'odunsu', 'چوبی', 'خشبي', 'houtachtig' ) ),
			'floral'     => array( 'scent', array( 'floral', 'flowery', 'blumig', 'floreale', 'فلورال', 'گلی', 'زهري', 'bloemig' ) ),
			'citrus'     => array( 'scent', array( 'citrus', 'zitrus', 'agrumes', 'citrico', 'cítrico', 'narenciye', 'مرکبات', 'حمضيات' ) ),
			'musk'       => array( 'scent', array( 'musk', 'moschus', 'musc', 'almizcle', 'miski', 'مusk', 'مشک', 'مسك' ) ),
			'amber'      => array( 'scent', array( 'amber', 'ambra', 'ambar', 'anbar', 'عنبر', 'عنبر' ) ),
			'vanilla'    => array( 'scent', array( 'vanilla', 'vanille', 'vainilla', 'vaniglia', 'vanilya', 'وانیل', 'فانيليا' ) ),
			'oud'        => array( 'scent', array( 'oud', 'oudh', 'agarwood', 'عود', 'اود', 'عود' ) ),
			'sweet'      => array( 'scent', array( 'sweet', 'sus', 'süß', 'sucré', 'dulce', 'dolce', 'tatli', 'tatlı', 'شیرین', 'حلو', 'zoet' ) ),
			'heavy'      => array( 'scent', array( 'heavy', 'strong', 'intense', 'intensiv', 'forte', 'intenso', 'yogun', 'yoğun', 'غلیظ', 'قوی', 'قوي', 'intens' ) ),

			// ---- Sizes & units ----
			'size_s'     => array( 'size', array( 'small size', 'size s', 'xs', 'groesse s', 'größe s', 'taille s', 'سایز کوچک', 'سایز s', 'مقاس صغير' ) ),
			'size_m'     => array( 'size', array( 'size m', 'medium', 'mittel', 'taille m', 'talla m', 'beden m', 'سایز متوسط', 'سایز m', 'مقاس متوسط' ) ),
			'size_l'     => array( 'size', array( 'size l', 'large size', 'gross', 'groß', 'taille l', 'talla l', 'beden l', 'سایز بزرگ', 'سایز l', 'مقاس كبير' ) ),
			'size_xl'    => array( 'size', array( 'xl', 'xxl', '2xl', '3xl', 'سایز xl', 'سایز خیلی بزرگ', 'مقاس كبير جدا' ) ),
			'kids_size'  => array( 'size', array( 'age 3', 'age 5', 'kids size', 'kinder große', 'kinder größe', 'سایز کودک', 'مقاس أطفال' ) ),
		);
		return $lex;
	}

	/**
	 * Reverse lookup: word → list of concepts.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function word_to_concepts(): array {
		static $rev = null;
		if ( null !== $rev ) {
			return $rev;
		}
		$rev = array();
		foreach ( self::lexicon() as $concept => $data ) {
			foreach ( $data[1] as $word ) {
				$key = self::normalize( $word );
				if ( '' === $key ) {
					continue;
				}
				$rev[ $key ][] = $concept;
			}
		}
		return $rev;
	}

	/* ---------------------------------------------------------------------
	 * Indexing
	 * ------------------------------------------------------------------ */

	/**
	 * Build (or read from cache) the catalog index.
	 *
	 * @param bool $force Rebuild even if cached.
	 * @return array<int, array<string, mixed>>
	 */
	public static function index( bool $force = false ): array {
		if ( ! $force && null !== self::$index_memo ) {
			return self::$index_memo;
		}
		$cache_key = 'wsp_ai_catalog_idx_' . md5( (string) get_option( 'woocommerce_currency' ) . '|' . (int) get_option( 'wsp_ai_catalog_rev', 1 ) );
		if ( ! $force ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				self::$index_memo = $cached;
				return $cached;
			}
		}
		if ( ! function_exists( 'wc_get_products' ) ) {
			self::$index_memo = array();
			return array();
		}

		$lang  = wsp_detect_lang();
		$items = array();

		$query = new \WP_Query(
			array(
				'post_type'           => 'product',
				'post_status'         => 'publish',
				'posts_per_page'      => (int) apply_filters( 'wsp_ai_catalog_limit', self::INDEX_LIMIT ),
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'suppress_filters'    => false,
				'orderby'             => 'date',
				'order'               => 'DESC',
			)
		);

		foreach ( (array) $query->posts as $pid ) {
			$pid  = (int) $pid;
			$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
			if ( ! $prod instanceof \WC_Product ) {
				continue;
			}
			if ( $prod->is_type( 'variation' ) ) {
				continue;
			}

			$title = $prod->get_name();
			$sku   = (string) $prod->get_sku();
			$desc  = wp_strip_all_tags( (string) $prod->get_short_description() . ' ' . (string) $prod->get_description() );

			$cats       = array();
			$cat_tokens = array();
			foreach ( (array) wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'all' ) ) as $term ) {
				if ( is_object( $term ) ) {
					$cats[]       = (string) $term->name;
					$cat_tokens[] = self::normalize( (string) $term->name );
				}
			}
			$tags = array();
			foreach ( (array) wp_get_post_terms( $pid, 'product_tag', array( 'fields' => 'names' ) ) as $tag ) {
				$tags[] = (string) $tag;
			}

			$attr_tokens = array();
			$attrs       = $prod->get_attributes();
			foreach ( (array) $attrs as $attr ) {
				if ( ! is_object( $attr ) ) {
					continue;
				}
				if ( $attr->is_taxonomy() ) {
					$values = wc_get_product_terms( $pid, $attr->get_name(), array( 'fields' => 'names' ) );
					foreach ( (array) $values as $v ) {
						$attr_tokens[] = self::normalize( (string) $v );
					}
				} else {
					foreach ( (array) $attr->get_options() as $v ) {
						$attr_tokens[] = self::normalize( (string) $v );
					}
				}
			}

			$image_id  = (int) $prod->get_image_id();
			$image_url = '';
			if ( $image_id > 0 ) {
				$src = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );
				if ( is_array( $src ) ) {
					$image_url = (string) $src[0];
				}
			}
			if ( '' === $image_url && function_exists( 'wc_placeholder_img_src' ) ) {
				$image_url = (string) wc_placeholder_img_src( 'woocommerce_thumbnail' );
			}

			$stock_qty  = $prod->get_stock_quantity();
			$in_stock   = $prod->is_in_stock();
			$regular    = (float) $prod->get_regular_price();
			$sale       = (float) $prod->get_sale_price();
			$effective  = (float) $prod->get_price();
			$rating     = (float) $prod->get_average_rating();
			$rating_cnt = (int) $prod->get_rating_count();
			$sales      = (int) $prod->get_total_sales();

			$haystack = implode(
				' ',
				array(
					strtolower( $title ),
					strtolower( $sku ),
					strtolower( implode( ' ', $cats ) ),
					strtolower( implode( ' ', $tags ) ),
					strtolower( $desc ),
					implode( ' ', $attr_tokens ),
				)
			);

			$items[] = array(
				'id'               => $pid,
				'title'            => $title,
				'sku'              => $sku,
				'url'              => (string) get_permalink( $pid ),
				'image'            => $image_url,
				'price'            => $effective,
				'regular_price'    => $regular,
				'sale_price'       => $sale,
				'on_sale'          => $prod->is_on_sale(),
				'price_html'       => (string) $prod->get_price_html(),
				'price_html_plain' => wp_strip_all_tags( (string) $prod->get_price_html() ),
				'stock'            => $in_stock ? 'in' : 'out',
				'stock_qty'        => null === $stock_qty ? null : (int) $stock_qty,
				'type'             => $prod->get_type(),
				'rating'           => $rating,
				'rating_count'     => $rating_cnt,
				'sales'            => $sales,
				'cats'             => $cats,
				'cat_tokens'       => $cat_tokens,
				'tags'             => $tags,
				'short'            => wp_trim_words( wp_strip_all_tags( (string) $prod->get_short_description() ), 28, '…' ),
				'desc'             => wp_trim_words( $desc, 70, '…' ),
				'haystack'         => self::normalize( $haystack ),
				'featured'         => $prod->is_featured(),
				'virtual'          => $prod->is_virtual(),
				'lang'             => $lang,
				'purchasable'      => $prod->is_purchasable(),
				'variation_count'  => count( (array) $prod->get_children() ),
			);
		}

		set_transient( $cache_key, $items, self::INDEX_TTL );
		self::$index_memo = $items;
		return $items;
	}

	/**
	 * Register catalog cache invalidation hooks.
	 */
	public static function init(): void {
		add_action( 'woocommerce_update_product', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_delete_product', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_reduce_order_stock', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_restore_order_stock', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'flush' ), 20 );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'flush' ), 20 );
		add_action( 'save_post_product', array( __CLASS__, 'flush' ), 30 );
		add_action( 'edited_product_cat', array( __CLASS__, 'flush' ), 20 );
		add_action( 'created_product_cat', array( __CLASS__, 'flush' ), 20 );
		add_action( 'switch_theme', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Invalidate catalog caches (called on product save / stock change).
	 */
	public static function flush(): void {
		self::$index_memo = null;
		$rev = (int) get_option( 'wsp_ai_catalog_rev', 1 );
		update_option( 'wsp_ai_catalog_rev', $rev + 1, false );
	}

	/**
	 * Product card payload used by every AI widget.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $reason     Why it was recommended (optional).
	 * @return array<string, mixed>|null
	 */
	public static function card( int $product_id, string $reason = '' ): ?array {
		if ( ! function_exists( 'wc_get_product' ) || $product_id <= 0 ) {
			return null;
		}
		$prod = wc_get_product( $product_id );
		if ( ! $prod instanceof \WC_Product || ! $prod->is_visible() ) {
			return null;
		}
		$image_id  = (int) $prod->get_image_id();
		$image_url = '';
		if ( $image_id > 0 ) {
			$src = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );
			if ( is_array( $src ) ) {
				$image_url = (string) $src[0];
			}
		}
		if ( '' === $image_url && function_exists( 'wc_placeholder_img_src' ) ) {
			$image_url = (string) wc_placeholder_img_src( 'woocommerce_thumbnail' );
		}
		$cats = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );

		return array(
			'id'         => $product_id,
			'title'      => $prod->get_name(),
			'url'        => get_permalink( $product_id ),
			'image'      => $image_url,
			'price_html' => $prod->get_price_html(),
			'price'      => (float) $prod->get_price(),
			'on_sale'    => $prod->is_on_sale(),
			'in_stock'   => $prod->is_in_stock(),
			'stock_qty'  => $prod->get_stock_quantity(),
			'rating'     => (float) $prod->get_average_rating(),
			'reviews'    => (int) $prod->get_rating_count(),
			'cats'       => array_values( (array) $cats ),
			'type'       => $prod->get_type(),
			'addable'    => $prod->is_purchasable() && $prod->is_in_stock() && $prod->is_type( 'simple' ),
			'reason'     => $reason,
		);
	}

	/**
	 * Cards for a list of IDs preserving order.
	 *
	 * @param array<int, int>         $ids    Product IDs.
	 * @param array<int, string>|string $reason Reason or reasons by id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function cards( array $ids, $reason = '' ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$r    = is_array( $reason ) ? (string) ( $reason[ (int) $id ] ?? '' ) : (string) $reason;
			$card = self::card( (int) $id, $r );
			if ( null !== $card ) {
				$out[] = $card;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Constraint extraction
	 * ------------------------------------------------------------------ */

	/**
	 * Detect price ceilings / floors from natural language.
	 *
	 * Handles "under 100", "bis 100 €", "تا ۱۰۰ یورو", "moins de 100", "1.5k".
	 *
	 * @param string $query Raw query.
	 * @return array{max: ?float, min: ?float, currency: string}
	 */
	public static function extract_price_bounds( string $query ): array {
		$q       = self::normalize_script( $query );
		$q_norm  = wsp_ascii_fold( $q );
		$max     = null;
		$min     = null;
		$currency = '';

		$currency_words = '(eur|euro|euros|€|dollar|dollars|\$|usd|gbp|£|toman|تومان|ریال|rial|درهم|aed)';
		$max_words      = '(under|below|less than|max|up to|within|budget|unter|bis|höchstens|hoechstens|maximal|moins de|jusqu.?a|sous|menos de|hasta|bajo|sotto|fino a|meno di|altinda|altında|kadar|en fazla|زیر|تا|حداکثر|حداکثرا|کمتر از|اقل من|حتى|تحت|onder|tot|maximaal)';
		$min_words      = '(over|above|more than|from|uber|über|mehr als|ab|plus de|a partir de|mas de|más de|sopra|piu di|üzeri|üstü|بالای|بیشتر از|بیش از|از|أكثر من|فوق|boven|vanaf)';

		$num = '(?:[0-9۰-۹٠-٩]{1,3}(?:[.,٬][0-9۰-۹٠-٩]{3})+(?:[.,][0-9]{1,2})?|[0-9۰-۹٠-٩]+(?:[.,][0-9۰-۹٠-٩]{1,2})?|[0-9۰-۹٠-٩]+[kK])';

		// Max bound.
		if ( preg_match( '/' . $max_words . '\s*' . $currency_words . '?\s*' . $num . '/ui', $q_norm, $m ) ) {
			$max = self::parse_money( $m[ count( $m ) - 1 ] );
		}
		if ( null === $max && preg_match( '/' . $num . '\s*' . $currency_words . '\s*' . $max_words . '/ui', $q_norm, $m ) ) {
			$max = self::parse_money( $m[1] );
		}
		// Min bound.
		if ( preg_match( '/' . $min_words . '\s*' . $currency_words . '?\s*' . $num . '/ui', $q_norm, $m ) ) {
			$min = self::parse_money( $m[ count( $m ) - 1 ] );
		}
		if ( preg_match( '/' . $currency_words . '/ui', $q_norm, $cm ) ) {
			$currency = strtolower( $cm[1] );
		}
		return array(
			'max'      => $max,
			'min'      => $min,
			'currency' => $currency,
		);
	}

	/**
	 * Parse a money-ish token, handling k / K multipliers and localised separators.
	 *
	 * @param string $raw Token.
	 */
	private static function parse_money( string $raw ): float {
		$raw = trim( $raw );
		if ( preg_match( '/([0-9۰-۹٠-٩.,٬]+)\s*[kK]/u', $raw, $m ) ) {
			return wsp_parse_localized_number( $m[1] ) * 1000;
		}
		return wsp_parse_localized_number( $raw );
	}

	/* ---------------------------------------------------------------------
	 * Semantic search
	 * ------------------------------------------------------------------ */

	/**
	 * Full semantic search over the live catalog.
	 *
	 * @param string               $query   Shopper request.
	 * @param array<string, mixed> $options {
	 *     @type int   $limit        Max results (default 8).
	 *     @type bool  $in_stock     Only in-stock products.
	 *     @type bool  $on_sale      Only products on sale.
	 *     @type float $max_price    Hard ceiling.
	 *     @type float $min_price    Hard floor.
	 *     @type bool  $typo_tolerant Typo recovery (default true).
	 *     @type int   $category_id  Restrict to a product_cat term.
	 * }
	 * @return array{items: array<int, array<string, mixed>>, tokens: array<int, string>, concepts: array<int, string>, bounds: array<string, mixed>, total: int}
	 */
	public static function search( string $query, array $options = array() ): array {
		$limit      = max( 1, min( 40, (int) ( $options['limit'] ?? 8 ) ) );
		$typo       = (bool) ( $options['typo_tolerant'] ?? true );
		$products   = self::index();
		$query      = trim( $query );
		$normalised = self::normalize( $query );
		$tokens     = self::tokens( $query );

		$bounds = self::extract_price_bounds( $query );
		if ( isset( $options['max_price'] ) && null !== $options['max_price'] ) {
			$bounds['max'] = null === $bounds['max'] ? (float) $options['max_price'] : min( (float) $bounds['max'], (float) $options['max_price'] );
		}
		if ( isset( $options['min_price'] ) && null !== $options['min_price'] ) {
			$bounds['min'] = max( (float) ( $bounds['min'] ?? 0 ), (float) $options['min_price'] );
		}
		$only_stock = ! empty( $options['in_stock'] );
		$only_sale  = ! empty( $options['on_sale'] );
		$cat_filter = (int) ( $options['category_id'] ?? 0 );

		// Resolve concepts from tokens (multi-word lexicon entries included).
		$concepts   = array();
		$rev        = self::word_to_concepts();
		$query_keys = array();
		foreach ( $tokens as $t ) {
			if ( isset( $rev[ $t ] ) ) {
				foreach ( $rev[ $t ] as $c ) {
					$concepts[ $c ] = true;
					$query_keys[]   = $t;
				}
			}
		}
		// Multi-word concept scan (e.g. "rose gold", "anti theft", "long lasting").
		foreach ( self::lexicon() as $concept => $data ) {
			foreach ( $data[1] as $word ) {
				$w = self::normalize( $word );
				if ( '' === $w || false === strpos( $w, ' ' ) ) {
					continue;
				}
				if ( false !== strpos( $normalised, $w ) ) {
					$concepts[ $concept ] = true;
				}
			}
		}
		$concept_list = array_keys( $concepts );

		// Concept → keyword sets grouped by category for scoring.
		$concept_groups = array();
		foreach ( $concept_list as $c ) {
			$data = self::lexicon()[ $c ] ?? null;
			if ( ! $data ) {
				continue;
			}
			$concept_groups[ $data[0] ][] = $c;
		}

		$scored = array();
		foreach ( $products as $p ) {
			if ( $only_stock && 'in' !== $p['stock'] ) {
				continue;
			}
			if ( $only_sale && empty( $p['on_sale'] ) ) {
				continue;
			}
			if ( null !== $bounds['max'] && (float) $p['price'] > (float) $bounds['max'] ) {
				continue;
			}
			if ( null !== $bounds['min'] && (float) $p['price'] < (float) $bounds['min'] ) {
				continue;
			}
			if ( $cat_filter > 0 && ! has_term( $cat_filter, 'product_cat', $p['id'] ) ) {
				continue;
			}

			$score   = 0.0;
			$reasons = array();
			$title   = self::normalize( $p['title'] );
			$hay     = (string) $p['haystack'];

			// 1) Direct token hits.
			foreach ( $tokens as $t ) {
				if ( strlen( $t ) < 2 ) {
					continue;
				}
				if ( false !== strpos( $title, $t ) ) {
					$score += 14;
					$reasons['title'] = true;
				} elseif ( false !== strpos( ' ' . $hay . ' ', $t ) ) {
					$score += 5;
					$reasons['catalog'] = true;
				} elseif ( $typo && strlen( $t ) >= 4 ) {
					if ( self::fuzzy_word_hit( $t, $hay ) ) {
						$score += 3.4;
						$reasons['typo'] = true;
					}
				}
			}

			// 2) Concept coverage.
			$hits = 0;
			$miss = 0;
			foreach ( $concept_list as $c ) {
				if ( self::product_has_concept( $p, $c ) ) {
					$hits++;
				} else {
					$miss++;
				}
			}
			if ( $hits > 0 ) {
				$score += 9 * $hits;
				if ( $hits >= 2 ) {
					$score += 4 * ( $hits - 1 );
				}
				$reasons['concept'] = true;
				if ( $miss > 0 ) {
					$score -= 2.5 * $miss;
				}
			} elseif ( ! empty( $concept_list ) && empty( $reasons ) ) {
				continue; // Concept-only query with zero concept coverage and no token hit.
			}

			// 3) Popularity & trust nudges (never outrank explicit matches).
			$score += min( 6.0, log10( 1 + max( 0, (int) $p['sales'] ) ) * 2.2 );
			if ( $p['rating'] > 0 ) {
				$score += (float) $p['rating'] * 0.6;
			}
			if ( ! empty( $p['on_sale'] ) ) {
				$score += 1.2;
			}
			if ( ! empty( $p['featured'] ) ) {
				$score += 1.0;
			}
			if ( 'in' === $p['stock'] ) {
				$score += 1.5;
			} else {
				$score -= 4.0;
			}

			// 4) Price intent cues.
			$intent_cheap   = isset( $concepts['cheap'] ) || isset( $concepts['budget'] );
			$intent_premium = isset( $concepts['luxury'] ) || isset( $concepts['premium'] );
			if ( $intent_cheap ) {
				$score += max( 0, 10 - ( (float) $p['price'] / 10 ) );
			}
			if ( $intent_premium ) {
				$score += min( 10, (float) $p['price'] / 30 );
			}

			if ( $score <= 0 ) {
				continue;
			}

			$scored[] = array(
				'id'    => (int) $p['id'],
				'score' => $score,
				'why'   => self::reason_label( $reasons, $concepts, $bounds ),
			);
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				if ( abs( $b['score'] - $a['score'] ) < 0.0001 ) {
					return 0;
				}
				return $b['score'] > $a['score'] ? 1 : -1;
			}
		);

		$top   = array_slice( $scored, 0, $limit );
		$ids   = wp_list_pluck( $top, 'id' );
		$reasons = array();
		foreach ( $top as $row ) {
			$reasons[ (int) $row['id'] ] = $row['why'];
		}

		return array(
			'items'    => self::cards( $ids, $reasons ),
			'tokens'   => $tokens,
			'concepts' => $concept_list,
			'bounds'   => $bounds,
			'total'    => count( $scored ),
		);
	}

	/**
	 * Whether a product matches a concept through any of its keywords.
	 *
	 * @param array<string, mixed> $p       Product row.
	 * @param string               $concept Concept key.
	 */
	public static function product_has_concept( array $p, string $concept ): bool {
		$lex = self::lexicon();
		if ( ! isset( $lex[ $concept ] ) ) {
			return false;
		}
		$hay = ' ' . (string) $p['haystack'] . ' ';
		foreach ( $lex[ $concept ][1] as $word ) {
			$w = self::normalize( $word );
			if ( '' === $w ) {
				continue;
			}
			if ( false !== strpos( $hay, ' ' . $w . ' ' ) ) {
				return true;
			}
			// Prefix match for compound product titles ("perfume" → "perfumes").
			if ( strlen( $w ) >= 4 && preg_match( '/\b' . preg_quote( $w, '/' ) . '/u', $hay ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Trigram-based typo recovery against a product haystack.
	 *
	 * @param string $token    Query token.
	 * @param string $haystack Normalised product text.
	 */
	public static function fuzzy_word_hit( string $token, string $haystack ): bool {
		$words = preg_split( '/\s+/u', $haystack );
		$words = array_slice( array_filter( (array) $words ), 0, 900 );
		$t_grams = self::trigrams( $token );
		if ( empty( $t_grams ) ) {
			return false;
		}
		foreach ( $words as $w ) {
			if ( strlen( $w ) < 3 ) {
				continue;
			}
			if ( abs( strlen( $w ) - strlen( $token ) ) > 3 ) {
				continue;
			}
			if ( self::trigram_similarity( $t_grams, self::trigrams( $w ) ) >= 0.62 ) {
				return true;
			}
			if ( levenshtein( $token, $w ) <= 1 && strlen( $token ) >= 5 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build a character trigram set.
	 *
	 * @param string $word Word.
	 * @return array<string, bool>
	 */
	private static function trigrams( string $word ): array {
		$word = ' ' . preg_replace( '/\s+/u', '', $word ) . ' ';
		$len  = strlen( $word );
		$set  = array();
		if ( $len < 3 ) {
			return $len > 0 ? array( $word => true ) : array();
		}
		for ( $i = 0; $i <= $len - 3; $i++ ) {
			$set[ substr( $word, $i, 3 ) ] = true;
		}
		return $set;
	}

	/**
	 * Jaccard similarity between two trigram sets.
	 *
	 * @param array<string, bool> $a Set A.
	 * @param array<string, bool> $b Set B.
	 */
	private static function trigram_similarity( array $a, array $b ): float {
		if ( empty( $a ) || empty( $b ) ) {
			return 0.0;
		}
		$inter = count( array_intersect_key( $a, $b ) );
		$union = count( $a + $b );
		return $union > 0 ? $inter / $union : 0.0;
	}

	/**
	 * Human readable "why this product" label.
	 *
	 * @param array<string, bool>  $reasons  Reason flags.
	 * @param array<int, string>   $concepts Matched concepts.
	 * @param array<string, mixed> $bounds   Price bounds.
	 */
	private static function reason_label( array $reasons, array $concepts, array $bounds ): string {
		$parts = array();
		if ( ! empty( $reasons['title'] ) ) {
			$parts[] = __( 'Matches your words', 'wsp-elementor-product' );
		}
		if ( ! empty( $reasons['catalog'] ) ) {
			$parts[] = __( 'Described in the catalog', 'wsp-elementor-product' );
		}
		if ( ! empty( $reasons['typo'] ) ) {
			$parts[] = __( 'Close spelling found', 'wsp-elementor-product' );
		}
		if ( ! empty( $concepts ) ) {
			$labels = array_slice( array_map( 'ucfirst', $concepts ), 0, 2 );
			$parts[] = implode( ' · ', $labels );
		}
		if ( null !== ( $bounds['max'] ?? null ) ) {
			$parts[] = __( 'In budget', 'wsp-elementor-product' );
		}
		return implode( ' — ', $parts );
	}

	/* ---------------------------------------------------------------------
	 * Recommendation helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Product suggestions for the admin live-chat product picker.
	 *
	 * @param string $query Search string.
	 * @param int    $limit Max results.
	 * @return array<int, array<string, mixed>>
	 */
	public static function suggest( string $query, int $limit = 12 ): array {
		if ( '' === trim( $query ) ) {
			$fallback = get_transient( 'wsp_ai_suggest_fallback' );
			if ( is_array( $fallback ) ) {
				return $fallback;
			}
			$best = array();
			foreach ( self::index() as $p ) {
				$best[] = array(
					'id'    => (int) $p['id'],
					'score' => (float) $p['sales'] + (float) $p['rating'] * 5,
				);
			}
			usort(
				$best,
				static function ( $a, $b ) {
					return $b['score'] <=> $a['score'];
				}
			);
			$items = self::cards( array_slice( wp_list_pluck( $best, 'id' ), 0, $limit ) );
			set_transient( 'wsp_ai_suggest_fallback', $items, 300 );
			return $items;
		}
		$res = self::search(
			$query,
			array(
				'limit' => $limit,
				'typo_tolerant' => true,
			)
		);
		return $res['items'];
	}

	/**
	 * IDs of products related to the current cart (used by concierge upsell prompts).
	 *
	 * @param array<int, int> $exclude_ids Products to skip.
	 * @param int             $limit       Max results.
	 * @return array<int, int>
	 */
	public static function cart_complements( array $exclude_ids = array(), int $limit = 6 ): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}
		$in_cart = array_map( 'absint', wp_list_pluck( (array) WC()->cart->get_cart(), 'product_id' ) );
		$cats    = array();
		foreach ( $in_cart as $pid ) {
			foreach ( (array) wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) ) as $tid ) {
				$cats[ (int) $tid ] = true;
			}
		}
		$exclude = array_unique( array_merge( $in_cart, array_map( 'absint', $exclude_ids ) ) );
		$cands   = array();
		foreach ( self::index() as $p ) {
			if ( in_array( (int) $p['id'], $exclude, true ) || 'in' !== $p['stock'] ) {
				continue;
			}
			$overlap = 0;
			foreach ( (array) $p['cat_tokens'] as $ct ) {
				foreach ( array_keys( $cats ) as $tid ) {
					$term = get_term( $tid, 'product_cat' );
					if ( $term && ! is_wp_error( $term ) && self::normalize( $term->name ) === $ct ) {
						$overlap++;
					}
				}
			}
			$cands[] = array(
				'id'    => (int) $p['id'],
				'score' => (float) $p['sales'] * 0.1 + (float) $p['rating'] + $overlap * 3,
			);
		}
		usort(
			$cands,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return array_map( 'intval', array_slice( wp_list_pluck( $cands, 'id' ), 0, $limit ) );
	}

	/**
	 * Compact context block handed to an external LLM so answers stay grounded.
	 *
	 * @param array<int, array<string, mixed>> $cards Product cards.
	 */
	public static function grounding( array $cards ): string {
		$rows = array();
		foreach ( $cards as $c ) {
			$rows[] = sprintf(
				'[#%d] %s | %s | %s | %s',
				(int) $c['id'],
				$c['title'],
				wp_strip_all_tags( (string) $c['price_html'] ),
				! empty( $c['in_stock'] ) ? 'in stock' : 'out of stock',
				implode( ', ', (array) $c['cats'] )
			);
		}
		return implode( "\n", $rows );
	}

	/**
	 * Category tree for prompts & quiz builders.
	 *
	 * @param int $max Max terms.
	 * @return array<int, array<string, mixed>>
	 */
	public static function category_tree( int $max = 60 ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => $max,
			)
		);
		$out = array();
		if ( is_wp_error( $terms ) ) {
			return $out;
		}
		foreach ( $terms as $t ) {
			$out[] = array(
				'id'     => (int) $t->term_id,
				'name'   => (string) $t->name,
				'slug'   => (string) $t->slug,
				'count'  => (int) $t->count,
				'parent' => (int) $t->parent,
			);
		}
		return $out;
	}

	/**
	 * Detect the language a shopper wrote in (cheap heuristic, no API needed).
	 *
	 * @param string $text Free text.
	 */
	public static function detect_language( string $text ): string {
		if ( preg_match( '/[\x{0600}-\x{06FF}]/u', $text ) ) {
			// Persian-specific letters vs Arabic-only letters.
			if ( preg_match( '/[پچژگکی]/u', $text ) ) {
				return 'fa';
			}
			return 'ar';
		}
		if ( preg_match( '/[\x{0400}-\x{04FF}]/u', $text ) ) {
			return 'ru';
		}
		if ( preg_match( '/[\x{0590}-\x{05FF}]/u', $text ) ) {
			return 'he';
		}
		$low = ' ' . strtolower( $text ) . ' ';
		$dict = array(
			'de' => array( ' und ', ' für ', ' ich ', ' nicht ', ' mit ', ' ein ', ' eine ', ' habe ', ' suche ', ' möchte ', ' ist ' ),
			'fr' => array( ' et ', ' pour ', ' je ', ' pas ', ' avec ', ' une ', ' des ', ' cherche ', ' voudrais ', ' suis ' ),
			'nl' => array( ' en ', ' voor ', ' ik ', ' niet ', ' met ', ' een ', ' zoek ', ' wil ', ' heb ', ' graag ' ),
			'es' => array( ' y ', ' para ', ' yo ', ' no ', ' con ', ' una ', ' busco ', ' quiero ', ' necesito ', ' por ' ),
			'it' => array( ' e ', ' per ', ' io ', ' non ', ' con ', ' una ', ' cerco ', ' voglio ', ' sono ', ' del ' ),
			'tr' => array( ' ve ', ' için ', ' ben ', ' değil ', ' ile ', ' bir ', ' arıyorum ', ' istiyorum ', ' var ' ),
		);
		$best      = 'en';
		$best_hits = 0;
		foreach ( $dict as $lang => $words ) {
			$hits = 0;
			foreach ( $words as $w ) {
				if ( false !== strpos( $low, $w ) ) {
					$hits++;
				}
			}
			if ( $hits > $best_hits ) {
				$best_hits = $hits;
				$best      = $lang;
			}
		}
		return $best;
	}
}
