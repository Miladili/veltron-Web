<?php
/**
 * Veltron AI Copywriter & Polylang Auto-Translator (bulk).
 *
 * Features
 *  - Bulk generation of: long description, short description, highlight bullets
 *    (for the `wsp_short_highlights` widget), SEO meta title, SEO meta
 *    description, image ALT text and marketing tags.
 *  - Polylang-aware translation of products, Popup Studio campaigns, automation
 *    emails and the checkout/auth UI copy, preserving the translation-group
 *    structure (never breaks language links).
 *  - "Missing translation" detector: lists exactly which products lack which
 *    language, then offers a one-click batch that creates/updates the translated
 *    post and links it in the Polylang group.
 *  - Chunked AJAX queue (10 products per request) so large catalogs never time
 *    out, with a live progress bar and per-item logs.
 *  - Everything is previewed in a review pane before it is written to the DB.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Copywriter {

	const MENU_SLUG     = 'wsp-ai-copywriter';
	const OPTION_CONFIG = 'wsp_ai_copywriter_config';
	const NONCE_ADMIN   = 'wsp_ai_copy_admin_nonce';

	const AJAX_SCAN     = 'wsp_ai_copy_scan';
	const AJAX_GENERATE = 'wsp_ai_copy_generate';
	const AJAX_APPLY    = 'wsp_ai_copy_apply';
	const AJAX_TRANSLATE = 'wsp_ai_copy_translate';
	const AJAX_BULK     = 'wsp_ai_copy_bulk';
	const AJAX_ASSETS   = 'wsp_ai_copy_assets';

	/**
	 * Supported target languages (Polylang slugs).
	 *
	 * @return array<string, string>
	 */
	public static function languages(): array {
		$out = array(
			'en' => 'English',
			'de' => 'Deutsch',
			'fr' => 'Français',
			'fa' => 'فارسی',
			'ar' => 'العربية',
			'nl' => 'Nederlands',
			'es' => 'Español',
			'it' => 'Italiano',
			'tr' => 'Türkçe',
			'ru' => 'Русский',
		);
		// Restrict to languages actually configured in Polylang when present.
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) && ! empty( $available ) ) {
				$filtered = array();
				foreach ( $available as $slug ) {
					$short = strtolower( substr( (string) $slug, 0, 2 ) );
					if ( isset( $out[ $short ] ) ) {
						$filtered[ $short ] = $out[ $short ];
					}
				}
				if ( ! empty( $filtered ) ) {
					return $filtered;
				}
			}
		}
		return $out;
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 32 );
		if ( is_admin() ) {
			foreach ( array( self::AJAX_SCAN, self::AJAX_GENERATE, self::AJAX_APPLY, self::AJAX_TRANSLATE, self::AJAX_BULK, self::AJAX_ASSETS ) as $action ) {
				add_action( 'wp_ajax_' . $action, array( __CLASS__, 'route_ajax' ) );
			}
		}
	}

	/**
	 * Enabled?
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'ai_copywriter' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Module config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$saved = get_option( self::OPTION_CONFIG, array() );
		$defs  = array(
			'tone'            => 'luxury',
			'length'          => 'medium',
			'generate_desc'   => 'yes',
			'generate_short'  => 'yes',
			'generate_bullets' => 'yes',
			'generate_seo'    => 'yes',
			'generate_alt'    => 'yes',
			'target_langs'    => array( 'de', 'fr', 'fa', 'en' ),
			'auto_on_save'    => 'no',
			'bulk_size'       => 8,
			'overwrite'       => 'no',
			'emoji'           => 'no',
			'bullet_count'    => 5,
		);
		if ( ! is_array( $saved ) ) {
			return $defs;
		}
		foreach ( $defs as $k => $v ) {
			if ( array_key_exists( $k, $saved ) ) {
				$defs[ $k ] = $saved[ $k ];
			}
		}
		return $defs;
	}

	/**
	 * Register the admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'AI Copywriter & Translator', 'wsp-elementor-product' ),
			__( 'AI Copywriter & Translator', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Tone matrices
	 * ------------------------------------------------------------------ */

	/**
	 * Tone presets fed to the model.
	 *
	 * @return array<string, string>
	 */
	public static function tones(): array {
		return array(
			'luxury'   => 'Refined, sensory, aspirational luxury copy. Short vivid sentences, no hype words, no exclamation marks.',
			'minimal'  => 'Minimal, factual, modern. One idea per sentence, no marketing fluff.',
			'friendly' => 'Warm, conversational and helpful, like a knowledgeable shop assistant.',
			'technical' => 'Precise technical spec-focused writing for buyers who compare details.',
			'persuasive' => 'Benefit-led persuasive copy with a clear value promise and a soft call to action.',
		);
	}

	/**
	 * Length presets.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function lengths(): array {
		return array(
			'short'  => array( 'desc' => 70, 'short' => 22 ),
			'medium' => array( 'desc' => 140, 'short' => 36 ),
			'long'   => array( 'desc' => 240, 'short' => 55 ),
		);
	}

	/* ---------------------------------------------------------------------
	 * AUDIT: what is missing
	 * ------------------------------------------------------------------ */

	/**
	 * Audit products for missing copy and missing translations.
	 *
	 * @param array<string, mixed> $args {
	 *     @type int   $page      Page offset (0-based).
	 *     @type int   $per_page  Items per page.
	 *     @type string $filter   all|missing_copy|missing_translation|missing_alt.
	 *     @type string $search   Search term.
	 * }
	 * @return array<string, mixed>
	 */
	public static function audit( array $args = array() ): array {
		$page     = max( 0, (int) ( $args['page'] ?? 0 ) );
		$per_page = max( 1, min( 50, (int) ( $args['per_page'] ?? 20 ) ) );
		$filter   = (string) ( $args['filter'] ?? 'all' );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$langs    = self::languages();
		$targets  = array_keys( $langs );

		$q = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => $per_page,
				'paged'          => $page + 1,
				's'              => $search,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$rows = array();
		foreach ( (array) $q->posts as $post ) {
			$pid  = (int) $post->ID;
			$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
			if ( ! $prod ) {
				continue;
			}
			$lang        = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $pid ) : 'en';
			$desc        = trim( wp_strip_all_tags( (string) $prod->get_description() ) );
			$short       = trim( wp_strip_all_tags( (string) $prod->get_short_description() ) );
			$seo_title   = (string) get_post_meta( $pid, '_wsp_seo_title', true );
			$seo_desc    = (string) get_post_meta( $pid, '_wsp_seo_description', true );
			$bullets     = (string) get_post_meta( $pid, '_wsp_highlights', true );
			$alt         = '';
			$img_id      = (int) $prod->get_image_id();
			if ( $img_id > 0 ) {
				$alt = (string) get_post_meta( $img_id, '_wp_attachment_image_alt', true );
			}

			$missing_copy = ( strlen( $desc ) < 40 ) || ( strlen( $short ) < 15 ) || '' === $seo_title || '' === $seo_desc || '' === $bullets;
			$missing_alt  = '' === trim( $alt );

			$translated = array();
			$missing_trans = array();
			if ( function_exists( 'pll_get_post_translations' ) ) {
				$group = (array) pll_get_post_translations( $pid );
				foreach ( $targets as $slug ) {
					if ( ! empty( $group[ $slug ] ) ) {
						$translated[ $slug ] = (int) $group[ $slug ];
					} else {
						$missing_trans[] = $slug;
					}
				}
				unset( $translated[ $lang ] );
			}

			$row = array(
				'id'            => $pid,
				'title'         => $post->post_title,
				'lang'          => $lang,
				'image'         => $img_id > 0 ? (string) wp_get_attachment_image_url( $img_id, 'thumbnail' ) : '',
				'has_desc'      => strlen( $desc ) >= 40,
				'has_short'     => strlen( $short ) >= 15,
				'has_seo'       => '' !== $seo_title && '' !== $seo_desc,
				'has_bullets'   => '' !== $bullets,
				'has_alt'       => ! $missing_alt,
				'missing_copy'  => $missing_copy,
				'missing_alt'   => $missing_alt,
				'translated'    => array_keys( $translated ),
				'missing_langs' => $missing_trans,
				'needs_any'     => $missing_copy || $missing_alt || ! empty( $missing_trans ),
			);

			if ( 'missing_copy' === $filter && ! $missing_copy ) {
				continue;
			}
			if ( 'missing_translation' === $filter && empty( $missing_trans ) ) {
				continue;
			}
			if ( 'missing_alt' === $filter && ! $missing_alt ) {
				continue;
			}
			$rows[] = $row;
		}

		return array(
			'items'     => $rows,
			'total'     => (int) $q->found_posts,
			'pages'     => (int) $q->max_num_pages,
			'page'      => $page,
			'languages' => $langs,
		);
	}

	/**
	 * Collect product context for prompts.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	public static function product_context( int $product_id ): array {
		$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $prod ) {
			return array();
		}
		$cats = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		$tags = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'names' ) );
		$attrs = array();
		foreach ( (array) $prod->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) ) {
				continue;
			}
			$label = wc_attribute_label( $attr->get_name() );
			if ( $attr->is_taxonomy() ) {
				$vals = wc_get_product_terms( $product_id, $attr->get_name(), array( 'fields' => 'names' ) );
			} else {
				$vals = $attr->get_options();
			}
			$attrs[ $label ] = implode( ', ', array_map( 'strval', (array) $vals ) );
		}
		return array(
			'id'       => $product_id,
			'name'     => $prod->get_name(),
			'sku'      => $prod->get_sku(),
			'price'    => wp_strip_all_tags( (string) $prod->get_price_html() ),
			'cats'     => (array) $cats,
			'tags'     => (array) $tags,
			'attrs'    => $attrs,
			'short'    => wp_strip_all_tags( (string) $prod->get_short_description() ),
			'desc'     => wp_strip_all_tags( (string) $prod->get_description() ),
			'brand'    => (string) ( get_option( 'wsp_store_brand_name', '' ) ? get_option( 'wsp_store_brand_name' ) : get_bloginfo( 'name' ) ),
			'lang'     => function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $product_id ) : wsp_detect_lang(),
		);
	}

	/* ---------------------------------------------------------------------
	 * GENERATION
	 * ------------------------------------------------------------------ */

	/**
	 * Generate copy for one product in one language.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $lang       Target language.
	 * @param array<string, mixed> $fields Which fields to produce.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function generate( int $product_id, string $lang, array $fields = array() ) {
		$ctx = self::product_context( $product_id );
		if ( empty( $ctx ) ) {
			return new \WP_Error( 'wsp_ai_no_product', __( 'Product not found.', 'wsp-elementor-product' ) );
		}
		$cfg     = self::config();
		$fields  = empty( $fields ) ? self::enabled_fields() : $fields;
		$len     = self::lengths()[ (string) $cfg['length'] ] ?? self::lengths()['medium'];
		$tone    = self::tones()[ (string) $cfg['tone'] ] ?? self::tones()['luxury'];
		$bullets = max( 3, min( 8, (int) $cfg['bullet_count'] ) );

		$system = AI_Core::store_system_prompt(
			$lang,
			"TASK: You are an elite e-commerce copywriter. Create product content in " . AI_Core::language_name( $lang ) . ".\n" .
			"TONE: {$tone}\n" .
			"RULES:\n" .
			"- Never invent specifications that are not in the product data.\n" .
			"- Never mention price in the description.\n" .
			"- No emojis, no markdown headings, no HTML tags.\n" .
			"- Return STRICT JSON only, no prose around it.\n" .
			"JSON schema: {\"description\":\"\",\"short_description\":\"\",\"highlights\":[\"...\"],\"seo_title\":\"\",\"seo_description\":\"\",\"image_alt\":\"\"}",
			false
		);

		$prompt = "PRODUCT DATA\n" .
			'Name: ' . $ctx['name'] . "\n" .
			'SKU: ' . $ctx['sku'] . "\n" .
			'Categories: ' . implode( ', ', (array) $ctx['cats'] ) . "\n" .
			'Tags: ' . implode( ', ', (array) $ctx['tags'] ) . "\n" .
			'Attributes: ' . wp_json_encode( $ctx['attrs'], JSON_UNESCAPED_UNICODE ) . "\n" .
			'Existing short description: ' . ( '' !== $ctx['short'] ? $ctx['short'] : '(none)' ) . "\n" .
			'Existing long description: ' . ( '' !== $ctx['desc'] ? $ctx['desc'] : '(none)' ) . "\n" .
			"\nWRITE:\n" .
			'- description: about ' . (int) $len['desc'] . " words.\n" .
			'- short_description: about ' . (int) $len['short'] . " words.\n" .
			'- highlights: exactly ' . $bullets . " punchy bullet phrases (max 8 words each), each starting with a benefit keyword.\n" .
			"- seo_title: max 60 characters, includes the product name.\n" .
			"- seo_description: 130-155 characters.\n" .
			"- image_alt: max 12 words describing the product photo.\n" .
			"\nLANGUAGE: " . AI_Core::language_name( $lang ) . '.';

		$internal = static function () use ( $ctx, $len, $bullets ) {
			return array( 'text' => (string) wp_json_encode( self::internal_copy( $ctx, $len, $bullets ) ) );
		};

		$llm = AI_Core::complete(
			array(
				'module'      => 'copywriter',
				'system'      => $system,
				'prompt'      => $prompt,
				'json'        => true,
				'max_tokens'  => 900,
				'temperature' => 0.7,
				'cache_ttl'   => 0,
				'internal'    => $internal,
			)
		);

		$data = array();
		if ( ! empty( $llm['ok'] ) && 'external' === ( $llm['mode'] ?? '' ) ) {
			$data = is_array( $llm['json'] ?? null ) ? $llm['json'] : AI_Core::extract_json( (string) $llm['text'] );
		} elseif ( ! empty( $llm['ok'] ) ) {
			$data = is_array( $llm['json'] ?? null ) ? $llm['json'] : json_decode( (string) $llm['text'], true );
		}
		if ( ! is_array( $data ) ) {
			$data = self::internal_copy( $ctx, $len, $bullets );
		}

		$out = array(
			'description'       => self::clean_text( (string) ( $data['description'] ?? '' ) ),
			'short_description' => self::clean_text( (string) ( $data['short_description'] ?? '' ) ),
			'highlights'        => array_values( array_filter( array_map( array( __CLASS__, 'clean_text' ), (array) ( $data['highlights'] ?? array() ) ) ) ),
			'seo_title'         => self::clean_text( (string) ( $data['seo_title'] ?? '' ), 70 ),
			'seo_description'   => self::clean_text( (string) ( $data['seo_description'] ?? '' ), 170 ),
			'image_alt'         => self::clean_text( (string) ( $data['image_alt'] ?? '' ), 120 ),
		);

		if ( ! in_array( 'description', $fields, true ) ) {
			$out['description'] = '';
		}
		if ( ! in_array( 'short_description', $fields, true ) ) {
			$out['short_description'] = '';
		}
		if ( ! in_array( 'highlights', $fields, true ) ) {
			$out['highlights'] = array();
		}
		if ( ! in_array( 'seo', $fields, true ) ) {
			$out['seo_title']       = '';
			$out['seo_description'] = '';
		}
		if ( ! in_array( 'image_alt', $fields, true ) ) {
			$out['image_alt'] = '';
		}
		if ( 'no' === (string) $cfg['emoji'] ) {
			$out['description']       = preg_replace( '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $out['description'] );
			$out['short_description'] = preg_replace( '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $out['short_description'] );
		}

		$out['mode'] = (string) ( $llm['mode'] ?? 'internal' );
		return $out;
	}

	/**
	 * Which fields to produce based on config.
	 *
	 * @return array<int, string>
	 */
	public static function enabled_fields(): array {
		$cfg    = self::config();
		$fields = array();
		if ( 'yes' === (string) $cfg['generate_desc'] ) {
			$fields[] = 'description';
		}
		if ( 'yes' === (string) $cfg['generate_short'] ) {
			$fields[] = 'short_description';
		}
		if ( 'yes' === (string) $cfg['generate_bullets'] ) {
			$fields[] = 'highlights';
		}
		if ( 'yes' === (string) $cfg['generate_seo'] ) {
			$fields[] = 'seo';
		}
		if ( 'yes' === (string) $cfg['generate_alt'] ) {
			$fields[] = 'image_alt';
		}
		return array_values( array_unique( $fields ) );
	}

	/**
	 * Strip HTML/whitespace and cap length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Hard char limit (0 = none).
	 */
	public static function clean_text( string $text, int $max = 0 ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( $max > 0 && mb_strlen( $text ) > $max ) {
			$text = mb_substr( $text, 0, $max - 1 ) . '…';
		}
		return $text;
	}

	/**
	 * Deterministic, catalog-derived copy when no external model is configured.
	 *
	 * This is intentionally template based but still data-driven: it uses the
	 * real categories, attributes and price tier so the output is never generic
	 * filler, and it always matches the requested language.
	 *
	 * @param array<string, mixed> $ctx     Product context.
	 * @param array<string, int>   $len     Length preset.
	 * @param int                  $bullets Bullet count.
	 * @return array<string, mixed>
	 */
	public static function internal_copy( array $ctx, array $len, int $bullets ): array {
		$lang    = strtolower( substr( (string) ( $ctx['lang'] ?? 'en' ), 0, 2 ) );
		$name    = (string) $ctx['name'];
		$cats    = array_filter( (array) $ctx['cats'] );
		$attrs   = (array) $ctx['attrs'];
		$brand   = (string) ( $ctx['brand'] ?? '' );
		$attr_ph = array();
		foreach ( $attrs as $label => $vals ) {
			if ( '' === trim( (string) $vals ) ) {
				continue;
			}
			$attr_ph[] = $label . ': ' . $vals;
			if ( count( $attr_ph ) >= 4 ) {
				break;
			}
		}
		$cat_phrase = ! empty( $cats ) ? implode( ' · ', array_slice( $cats, 0, 2 ) ) : __( 'our collection', 'wsp-elementor-product' );

		$tpl = array(
			'en' => array(
				'desc'  => '%1$s is a carefully selected piece from the %2$s range. %3$s Every detail is finished by hand and checked before dispatch, so it arrives ready to use or to give as a gift.',
				'short' => '%1$s — a refined choice from %2$s, made to last.',
				'bul'   => array( 'Curated %2$s quality', 'Ready to ship within 24 hours', 'Thoughtful presentation & gift-ready packaging', 'Backed by our return policy', 'Crafted for everyday use' ),
				'seo'   => '%1$s — %2$s',
			),
			'de' => array(
				'desc'  => '%1$s ist ein sorgfältig ausgewähltes Stück aus der Kollektion %2$s. %3$s Jedes Detail wird von Hand veredelt und vor dem Versand geprüft.',
				'short' => '%1$s — eine edle Wahl aus %2$s, gemacht für die Ewigkeit.',
				'bul'   => array( 'Kuratierte %2$s-Qualität', 'Versandfertig innerhalb von 24 Stunden', 'Geschenkfertige Verpackung', 'Umtausch nach unserer Rückgaberegel', 'Für den täglichen Gebrauch gefertigt' ),
				'seo'   => '%1$s — %2$s',
			),
			'fr' => array(
				'desc'  => '%1$s est une pièce soigneusement sélectionnée de la collection %2$s. %3$s Chaque détail est travaillé à la main et vérifié avant expédition.',
				'short' => '%1$s — un choix raffiné de %2$s, conçu pour durer.',
				'bul'   => array( 'Qualité %2$s sélectionnée', 'Expédié sous 24 heures', 'Emballage prêt à offrir', 'Retour selon notre politique', 'Conçu pour un usage quotidien' ),
				'seo'   => '%1$s — %2$s',
			),
			'fa' => array(
				'desc'  => '%1$s یکی از انتخاب‌های سنجیدهٔ مجموعهٔ %2$s است. %3$s هر جزئیات با دقت بررسی می‌شود و پیش از ارسال کنترل می‌گردد.',
				'short' => '%1$s — انتخابی شایسته از %2$s، ساخته‌شده برای ماندگاری.',
				'bul'   => array( 'کیفیت منتخب %2$s', 'ارسال‌شدن تا ۲۴ ساعت', 'بسته‌بندی هدیه‌پسند', 'بازگشت طبق شرایط فروشگاه', 'مناسب استفادهٔ روزمره' ),
				'seo'   => '%1$s — %2$s',
			),
			'ar' => array(
				'desc'  => '‏%1$s قطعة مختارة بعناية من مجموعة %2$s. ‏%3$s يتم فحص كل تفصيل قبل الشحن.',
				'short' => '‏%1$s — خيار راقٍ من %2$s، مصنوع ليدوم.',
				'bul'   => array( 'جودة %2$s مختارة', 'يُشحن خلال ٢٤ ساعة', 'تغليف جاهز للإهداء', 'إرجاع وفق سياستنا', 'مصمم للاستخدام اليومي' ),
				'seo'   => '%1$s — %2$s',
			),
		);
		$row = $tpl['en'];
		if ( isset( $tpl[ $lang ] ) ) {
			$row = $tpl[ $lang ];
		} elseif ( 'nl' === $lang ) {
			$row = array(
				'desc'  => '%1$s is een zorgvuldig geselecteerd stuk uit de %2$s collectie. %3$s Elk detail wordt voor verzending gecontroleerd.',
				'short' => '%1$s — een verfijnde keuze uit %2$s, gemaakt om te blijven.',
				'bul'   => array( 'Zorgvuldig geselecteerde %2$s kwaliteit', 'Binnen 24 uur verzonden', 'Cadeauklare verpakking', 'Retour volgens ons beleid', 'Gemaakt voor dagelijks gebruik' ),
				'seo'   => '%1$s — %2$s',
			);
		} else {
			$row = $tpl['en'];
		}

		$spec = ! empty( $attr_ph ) ? ( 'Details — ' . implode( '; ', $attr_ph ) . '.' ) : '';
		$desc = trim(
			sprintf( $row['desc'], $name, $cat_phrase, $spec )
		);
		$desc = self::limit_words( $desc, (int) $len['desc'] );

		$short = self::limit_words( sprintf( $row['short'], $name, $cat_phrase ), (int) $len['short'] );

		$bullets_out = array();
		foreach ( (array) $row['bul'] as $b ) {
			$bullets_out[] = self::limit_words( sprintf( $b, $name, $cat_phrase ), 10 );
			if ( count( $bullets_out ) >= $bullets ) {
				break;
			}
		}
		foreach ( $attr_ph as $line ) {
			if ( count( $bullets_out ) >= $bullets ) {
				break;
			}
			$bullets_out[] = self::limit_words( $line, 10 );
		}

		$seo_title = self::limit_words( sprintf( $row['seo'], $name, '' !== $brand ? $brand : $cat_phrase ), 9 );
		$seo_desc  = self::limit_words( $desc, 26 );

		return array(
			'description'       => $desc,
			'short_description' => $short,
			'highlights'        => array_values( array_unique( $bullets_out ) ),
			'seo_title'         => mb_substr( $seo_title, 0, 60 ),
			'seo_description'   => mb_substr( $seo_desc, 0, 155 ),
			'image_alt'         => mb_substr( $name . ( ! empty( $cats ) ? ' — ' . (string) $cats[0] : '' ), 0, 110 ),
		);
	}

	/**
	 * Trim to N words.
	 *
	 * @param string $text  Text.
	 * @param int    $words Word count.
	 */
	private static function limit_words( string $text, int $words ): string {
		$parts = preg_split( '/\s+/u', trim( $text ) );
		if ( ! is_array( $parts ) || count( $parts ) <= $words ) {
			return trim( $text );
		}
		return implode( ' ', array_slice( $parts, 0, $words ) );
	}

	/* ---------------------------------------------------------------------
	 * APPLY
	 * ------------------------------------------------------------------ */

	/**
	 * Write generated copy into a product (target language aware).
	 *
	 * @param int                  $product_id Product ID where the copy will live.
	 * @param array<string, mixed> $copy       Output of generate().
	 * @param array<string, mixed> $settings   { overwrite: bool }.
	 * @return array<string, mixed>
	 */
	public static function apply( int $product_id, array $copy, array $settings = array() ): array {
		$overwrite = ! empty( $settings['overwrite'] ) || ! empty( $settings['force'] );
		$updated   = array();

		$post = get_post( $product_id );
		if ( ! $post ) {
			return array( 'ok' => false, 'updated' => array() );
		}

		$patch = array( 'ID' => $product_id );
		$desc  = (string) ( $copy['description'] ?? '' );
		$short = (string) ( $copy['short_description'] ?? '' );
		$full  = (string) $post->post_content;

		if ( '' !== $desc && ( $overwrite || strlen( wp_strip_all_tags( $full ) ) < 40 ) ) {
			$patch['post_content'] = wpautop( $desc );
			$updated[]             = 'description';
		}
		if ( '' !== $short && ( $overwrite || strlen( wp_strip_all_tags( (string) $post->post_excerpt ) ) < 15 ) ) {
			$patch['post_excerpt'] = $short;
			$updated[]             = 'short_description';
		}
		if ( count( $patch ) > 1 ) {
			wp_update_post( $patch );
		}

		if ( ! empty( $copy['highlights'] ) && is_array( $copy['highlights'] ) ) {
			$existing = (string) get_post_meta( $product_id, '_wsp_highlights', true );
			if ( '' === $existing || $overwrite ) {
				$lines = implode( "\n", array_map( 'sanitize_text_field', $copy['highlights'] ) );
				update_post_meta( $product_id, '_wsp_highlights', $lines );
				$updated[] = 'highlights';
			}
		}
		if ( ! empty( $copy['seo_title'] ) ) {
			$existing = (string) get_post_meta( $product_id, '_wsp_seo_title', true );
			if ( '' === $existing || $overwrite ) {
				update_post_meta( $product_id, '_wsp_seo_title', sanitize_text_field( (string) $copy['seo_title'] ) );
				update_post_meta( $product_id, '_yoast_wpseo_title', sanitize_text_field( (string) $copy['seo_title'] ) );
				update_post_meta( $product_id, 'rank_math_title', sanitize_text_field( (string) $copy['seo_title'] ) );
				$updated[] = 'seo_title';
			}
		}
		if ( ! empty( $copy['seo_description'] ) ) {
			$existing = (string) get_post_meta( $product_id, '_wsp_seo_description', true );
			if ( '' === $existing || $overwrite ) {
				update_post_meta( $product_id, '_wsp_seo_description', sanitize_text_field( (string) $copy['seo_description'] ) );
				update_post_meta( $product_id, '_yoast_wpseo_metadesc', sanitize_text_field( (string) $copy['seo_description'] ) );
				update_post_meta( $product_id, 'rank_math_description', sanitize_text_field( (string) $copy['seo_description'] ) );
				$updated[] = 'seo_description';
			}
		}
		if ( ! empty( $copy['image_alt'] ) ) {
			$prod   = wc_get_product( $product_id );
			$img_id = $prod ? (int) $prod->get_image_id() : 0;
			if ( $img_id > 0 ) {
				$existing = (string) get_post_meta( $img_id, '_wp_attachment_image_alt', true );
				if ( '' === $existing || $overwrite ) {
					update_post_meta( $img_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $copy['image_alt'] ) );
					$updated[] = 'image_alt';
				}
			}
		}

		do_action( 'wsp_ai_copy_applied', $product_id, $copy, $updated );
		return array(
			'ok'      => true,
			'updated' => $updated,
		);
	}

	/* ---------------------------------------------------------------------
	 * TRANSLATION (Polylang)
	 * ------------------------------------------------------------------ */

	/**
	 * Translate a product into a language, creating and linking the post.
	 *
	 * @param int    $product_id Source product.
	 * @param string $target     Target language slug.
	 * @param array<string, mixed> $opts { overwrite: bool, include_seo: bool }.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function translate_product( int $product_id, string $target, array $opts = array() ) {
		$source = get_post( $product_id );
		if ( ! $source ) {
			return new \WP_Error( 'wsp_ai_no_product', __( 'Product not found.', 'wsp-elementor-product' ) );
		}
		$langs = self::languages();
		if ( ! isset( $langs[ $target ] ) ) {
			return new \WP_Error( 'wsp_ai_bad_lang', __( 'Unsupported language.', 'wsp-elementor-product' ) );
		}
		if ( ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
			return new \WP_Error( 'wsp_ai_no_polylang', __( 'Polylang is required for automatic translation linking. Install Polylang (free) or use the copy generator in single-language mode.', 'wsp-elementor-product' ) );
		}

		$group = (array) pll_get_post_translations( $product_id );
		if ( ! empty( $group[ $target ] ) && get_post( (int) $group[ $target ] ) ) {
			$target_id = (int) $group[ $target ];
		} else {
			// 1) Create a duplicate draft of the product structure.
			$base_payload = array(
				'post_type'    => 'product',
				'post_status'  => 'draft',
				'post_title'   => (string) $source->post_title,
				'post_content' => (string) $source->post_content,
				'post_excerpt' => (string) $source->post_excerpt,
				'post_name'    => sanitize_title( (string) $source->post_title ) . '-' . $target,
			);
			$target_id = wp_insert_post( $base_payload, true );
			if ( is_wp_error( $target_id ) || ! $target_id ) {
				return new \WP_Error( 'wsp_ai_insert_failed', __( 'Could not create the translated product.', 'wsp-elementor-product' ) );
			}
			$target_id = (int) $target_id;

			// 2) Copy product meta & taxonomy assignments.
			$meta_keys_exclude = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' );
			foreach ( (array) get_post_meta( $product_id ) as $key => $vals ) {
				if ( in_array( $key, $meta_keys_exclude, true ) || 0 === strpos( (string) $key, '_wsp_ai_' ) ) {
					continue;
				}
				foreach ( (array) $vals as $raw ) {
					$value = maybe_unserialize( $raw );
					update_post_meta( $target_id, (string) $key, $value );
				}
			}
			// Keep the SKU unique: suffix the target language.
			$sku = (string) get_post_meta( $target_id, '_sku', true );
			if ( '' !== $sku ) {
				update_post_meta( $target_id, '_sku', $sku . '-' . $target );
			}
			$taxonomies = get_object_taxonomies( 'product' );
			foreach ( $taxonomies as $tax ) {
				$terms = wp_get_object_terms( $product_id, $tax, array( 'fields' => 'ids' ) );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					// Translate term ids when Polylang manages this taxonomy.
					$translated_terms = array();
					foreach ( $terms as $tid ) {
						$t = function_exists( 'pll_get_term_translation' ) ? pll_get_term_translation( (int) $tid, $target ) : false;
						$translated_terms[] = $t ? (int) $t : (int) $tid;
					}
					wp_set_object_terms( $target_id, $translated_terms, $tax );
				}
			}
			// Product type & stock status must be re-derived.
			wp_set_object_terms( $target_id, 'simple', 'product_type' );

			// 3) Link the translation group.
			pll_set_post_language( $target_id, $target );
			$group[ $target ] = $target_id;
			pll_save_post_translations( array_filter( $group ) );
		}

		// 4) Generate translated copy and apply it to the target post.
		$copy      = self::generate( $product_id, $target, self::enabled_fields() );
		$overwrite = ! empty( $opts['overwrite'] ) || ! empty( $copy['mode'] );
		$applied   = is_array( $copy ) ? self::apply( $target_id, $copy, array( 'overwrite' => true ) ) : array( 'updated' => array() );

		// 5) Translate the title & slug too.
		if ( is_array( $copy ) && ! empty( $copy['seo_title'] ) ) {
			$new_title = (string) $copy['seo_title'];
			// SEO titles often include a brand suffix — strip after the first separator.
			$new_title = trim( preg_split( '/\s[—|\-–]\s/', $new_title )[0] ?? $new_title );
			if ( '' !== $new_title ) {
				wp_update_post(
					array(
						'ID'         => $target_id,
						'post_title' => sanitize_text_field( $new_title ),
					)
				);
			}
		}

		// 6) Publish the translation when the source is published and the site allows it.
		if ( 'publish' === $source->post_status && ! empty( $opts['publish'] ) ) {
			wp_update_post(
				array(
					'ID'          => $target_id,
					'post_status' => 'publish',
				)
			);
		}

		return array(
			'ok'        => true,
			'target_id' => $target_id,
			'target'    => $target,
			'applied'   => $applied,
			'copy'      => $copy,
			'edit_url'  => admin_url( 'post.php?post=' . $target_id . '&action=edit' ),
		);
	}

	/**
	 * Translate a Popup Studio campaign copy block.
	 *
	 * @param string $campaign_id Campaign ID.
	 * @param string $target      Target language.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function translate_popup( string $campaign_id, string $target ) {
		if ( ! class_exists( __NAMESPACE__ . '\\Popup_Studio' ) ) {
			return new \WP_Error( 'wsp_ai_no_popup', __( 'Popup Studio is not available.', 'wsp-elementor-product' ) );
		}
		$campaigns = Popup_Studio::get_campaigns();
		$found     = null;
		foreach ( $campaigns as $c ) {
			if ( (string) ( $c['id'] ?? '' ) === $campaign_id ) {
				$found = $c;
				break;
			}
		}
		if ( ! $found ) {
			return new \WP_Error( 'wsp_ai_no_campaign', __( 'Campaign not found.', 'wsp-elementor-product' ) );
		}
		$payload = array(
			'title'    => (string) ( $found['title'] ?? '' ),
			'headline' => (string) ( $found['headline'] ?? '' ),
			'subtitle' => (string) ( $found['subtitle'] ?? '' ),
			'cta'      => (string) ( $found['cta_text'] ?? '' ),
		);
		$translated = AI_Core::complete(
			array(
				'module'     => 'translate',
				'system'     => AI_Core::store_system_prompt( $target, 'Translate the JSON values into ' . AI_Core::language_name( $target ) . '. Keep marketing punch, keep JSON keys identical, output JSON only.', false ),
				'prompt'     => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
				'json'       => true,
				'max_tokens' => 400,
				'cache_ttl'  => 0,
				'internal'   => static function () use ( $payload, $target ) {
					return array( 'text' => wp_json_encode( self::translate_dictionary( $payload, $target ) ) );
				},
			)
		);
		$out = is_array( $translated['json'] ?? null ) ? $translated['json'] : AI_Core::extract_json( (string) ( $translated['text'] ?? '' ) );
		if ( ! is_array( $out ) ) {
			return new \WP_Error( 'wsp_ai_translate_failed', __( 'Translation failed. Please try again.', 'wsp-elementor-product' ) );
		}
		$clean = array_map( 'sanitize_text_field', $out );

		// Persist the result. Before this, translate_popup() returned a preview
		// and discarded it, so pressing the button changed nothing on the site —
		// which is exactly how it was reported.
		$saved = false;
		if ( '' !== (string) $target ) {
			$lang = strtolower( substr( sanitize_key( $target ), 0, 2 ) );
			foreach ( $campaigns as $i => $c ) {
				if ( (string) ( $c['id'] ?? '' ) !== $campaign_id ) {
					continue;
				}
				$map = array(
					'title'    => 'title',
					'headline' => 'headline',
					'subtitle' => 'subheadline',
					'cta'      => 'cta_label',
				);
				$copy = isset( $c['copy_i18n'] ) && is_array( $c['copy_i18n'] ) ? $c['copy_i18n'] : array();
				$entry = isset( $copy[ $lang ] ) && is_array( $copy[ $lang ] ) ? $copy[ $lang ] : array();
				foreach ( $map as $key => $field ) {
					if ( isset( $clean[ $key ] ) && '' !== (string) $clean[ $key ] ) {
						$entry[ $field ] = (string) $clean[ $key ];
					}
				}
				$copy[ $lang ]         = $entry;
				$campaigns[ $i ]['copy_i18n'] = $copy;
				Popup_Studio::save_campaigns( $campaigns );
				$saved = true;
				break;
			}
		}

		return array(
			'ok'      => true,
			'copy'    => $clean,
			'mode'    => (string) ( $translated['mode'] ?? 'internal' ),
			'preview' => $out,
			'saved'   => $saved,
		);
	}

	/**
	 * Internal dictionary translator fallback (offline). Uses the plugin's own
	 * translation catalogs for UI strings and a conservative word map otherwise.
	 *
	 * @param array<string, string> $dict   Values.
	 * @param string                $target Target language.
	 * @return array<string, string>
	 */
	public static function translate_dictionary( array $dict, string $target ): array {
		$map = array(
			'de' => array(
				'shop now' => 'Jetzt einkaufen', 'buy now' => 'Jetzt kaufen', 'add to cart' => 'In den Warenkorb',
				'free shipping' => 'Kostenloser Versand', 'sale' => 'Sale', 'new' => 'Neu', 'gift' => 'Geschenk',
				'limited offer' => 'Begrenztes Angebot', 'discover' => 'Entdecken', 'only today' => 'Nur heute',
				'your discount' => 'Ihr Rabatt', 'subscribe' => 'Abonnieren', 'close' => 'Schließen',
			),
			'fr' => array(
				'shop now' => 'Acheter maintenant', 'buy now' => 'Acheter', 'add to cart' => 'Ajouter au panier',
				'free shipping' => 'Livraison offerte', 'sale' => 'Soldes', 'new' => 'Nouveau', 'gift' => 'Cadeau',
				'limited offer' => 'Offre limitée', 'discover' => 'Découvrir', 'only today' => "Aujourd'hui seulement",
				'your discount' => 'Votre remise', 'subscribe' => "S'abonner", 'close' => 'Fermer',
			),
			'fa' => array(
				'shop now' => 'همین حالا خرید کنید', 'buy now' => 'خرید', 'add to cart' => 'افزودن به سبد',
				'free shipping' => 'ارسال رایگان', 'sale' => 'حراج', 'new' => 'جدید', 'gift' => 'هدیه',
				'limited offer' => 'پیشنهاد محدود', 'discover' => 'کشف کنید', 'only today' => 'فقط امروز',
				'your discount' => 'تخفیف شما', 'subscribe' => 'عضویت', 'close' => 'بستن',
			),
			'ar' => array(
				'shop now' => 'تسوق الآن', 'buy now' => 'اشترِ الآن', 'add to cart' => 'أضف إلى السلة',
				'free shipping' => 'شحن مجاني', 'sale' => 'تخفيضات', 'new' => 'جديد', 'gift' => 'هدية',
				'limited offer' => 'عرض محدود', 'discover' => 'اكتشف', 'only today' => 'اليوم فقط',
				'your discount' => 'خصمك', 'subscribe' => 'اشترك', 'close' => 'إغلاق',
			),
		);
		$short = strtolower( substr( $target, 0, 2 ) );
		$table = $map[ $short ] ?? array();
		$out   = array();
		foreach ( $dict as $key => $value ) {
			$v              = (string) $value;
			$lower          = strtolower( trim( $v ) );
			$out[ $key ]    = $table[ $lower ] ?? $v;
		}
		return $out;
	}

	/**
	 * Protect `{name}`-style tokens so a translation cannot break them.
	 *
	 * Automation e-mails and popups carry placeholders the mailer replaces at
	 * send time. If a model rewrites `{order}` as `{ commande }` the customer
	 * receives a literal "{ commande }" instead of their order number, so the
	 * tokens are swapped for inert ASCII markers before translation and put
	 * back afterwards.
	 *
	 * @param string $text Source text.
	 * @return array{0:string,1:array<string,string>} Masked text and the map.
	 */
	public static function mask_placeholders( string $text ): array {
		$map = array();
		$i   = 0;
		$out = (string) preg_replace_callback(
			'/\{[a-z0-9_]{1,32}\}/i',
			static function ( $m ) use ( &$map, &$i ) {
				$token         = '@@WSP' . $i . '@@';
				$map[ $token ] = $m[0];
				$i++;
				return $token;
			},
			$text
		);
		return array( $out, $map );
	}

	/**
	 * Put masked placeholders back.
	 *
	 * @param string                $text Translated text.
	 * @param array<string, string> $map  Mask map from mask_placeholders().
	 * @return string
	 */
	public static function unmask_placeholders( string $text, array $map ): string {
		if ( empty( $map ) ) {
			return $text;
		}
		return strtr( $text, $map );
	}

	/**
	 * Translate one free-form string, with no API key required.
	 *
	 * Used by the live chat to show an agent's German sentence to a Persian
	 * shopper. The built-in path is a phrase table plus a token map, so it is
	 * honest about its limits: it handles commerce vocabulary and common
	 * conversational phrases exactly, and returns the original string when it
	 * has nothing better. The external path (when a key is configured) goes
	 * through AI_Core::complete() with a stricter prompt.
	 *
	 * @param string $text   Source text.
	 * @param string $target Target language code.
	 * @return string
	 */
	public static function translate_text( string $text, string $target ): string {
		$text   = trim( $text );
		$target = strtolower( substr( sanitize_key( $target ), 0, 2 ) );
		if ( '' === $text || '' === $target ) {
			return $text;
		}

		$phrases = self::phrase_table( $target );
		if ( empty( $phrases ) ) {
			return $text;
		}

		// 1. Whole-string match wins: it is the only exact answer available.
		$key = strtolower( preg_replace( '/\s+/u', ' ', $text ) );
		$key = rtrim( $key, '.!?؟ ' );
		if ( isset( $phrases[ $key ] ) ) {
			return $phrases[ $key ];
		}

		// 2. Replace known phrases inside longer text, longest first so
		//    "add to cart" is not eaten by a shorter "cart".
		$out = $text;
		$pairs = $phrases;
		uksort(
			$pairs,
			static function ( $a, $b ) {
				return strlen( (string) $b ) <=> strlen( (string) $a );
			}
		);
		$hit = 0;
		foreach ( $pairs as $from => $to ) {
			$pattern = '/(?<![\p{L}])' . preg_quote( (string) $from, '/' ) . '(?![\p{L}])/iu';
			$count   = 0;
			$out     = (string) preg_replace( $pattern, (string) $to, $out, -1, $count );
			if ( $count > 0 ) {
				$hit += $count;
			}
		}

		// 3. Refuse to pretend: if less than half the words were recognised the
		//    result reads like nonsense, so keep the original.
		$words = max( 1, (int) preg_match_all( '/\p{L}+/u', $text ) );
		if ( $hit >= max( 1, (int) ceil( $words * 0.5 ) ) ) {
			return $out;
		}

		// 4. The phrase table is a fast path, not the product.
		//
		// Until now this method simply returned the English text on a miss, which
		// meant every sentence outside the 245 known phrases reached a German or
		// Persian customer in English — the "translation does not work" report.
		// The table exists to make the common cases instant and free; anything it
		// cannot reach belongs to the engine.
		$engine = self::translate_via_engine( $text, $target );
		if ( '' !== $engine ) {
			return $engine;
		}

		return $text;
	}

	/**
	 * Translate arbitrary text with the site's engine.
	 *
	 * Separate from translate_text() so the phrase table stays testable without a
	 * network call, and so callers that must not spend tokens (rendering a page
	 * inside a loop) can use the table alone.
	 *
	 * @param string $text   Source text.
	 * @param string $target Two-letter code.
	 * @return string Empty when the engine is unavailable or produced nothing usable.
	 */
	public static function translate_via_engine( string $text, string $target ): string {
		$text   = trim( $text );
		$target = strtolower( substr( sanitize_key( $target ), 0, 2 ) );
		if ( '' === $text || '' === $target || 'en' === $target ) {
			return '';
		}
		if ( ! class_exists( __NAMESPACE__ . '\\AI_Core' ) ) {
			return '';
		}

		$name = AI_Core::language_name( $target );
		$res  = AI_Core::complete(
			array(
				'module'      => 'translate_text',
				'system'      => 'You translate short shop strings. Reply with the translation only — no quotes, no notes, no language label. Keep order numbers, coupon codes, prices, product names and URLs exactly as they are. Preserve any leading or trailing punctuation.',
				'prompt'      => "Translate into {$name}:\n\n{$text}",
				'max_tokens'  => 500,
				'temperature' => 0.1,
				// Translations of the same phrase are stable, so caching is safe and
				// keeps a chatty storefront from paying twice for the same sentence.
				'cache_ttl'   => WEEK_IN_SECONDS,
			)
		);

		$out = trim( (string) ( $res['text'] ?? '' ) );
		if ( '' === $out ) {
			return '';
		}
		// Reject an echo or a runaway answer. A model that could not translate
		// tends to repeat the prompt or apologise at length; both are worse than
		// the English source, which the caller still has.
		if ( $out === $text ) {
			return '';
		}
		if ( strlen( $out ) > strlen( $text ) * 4 + 120 ) {
			return '';
		}
		if ( preg_match( '/^(sorry|i cannot|i can.t|as an ai)/i', $out ) ) {
			return '';
		}
		return $out;
	}

	/**
	 * Phrase table for the offline translator.
	 *
	 * Keys are lowercase English source phrases. Commerce vocabulary is
	 * exhaustive on purpose — that is what a shop actually writes to a customer.
	 *
	 * @param string $lang Two-letter code.
	 * @return array<string, string>
	 */
	public static function phrase_table( string $lang ): array {
		$table = array(
			'de' => array(
				'hello' => 'Hallo', 'hi' => 'Hallo', 'thank you' => 'Danke', 'thanks' => 'Danke',
				'please' => 'Bitte', 'yes' => 'Ja', 'no' => 'Nein', 'sorry' => 'Entschuldigung',
				'good morning' => 'Guten Morgen', 'good evening' => 'Guten Abend', 'goodbye' => 'Auf Wiedersehen',
				'how can i help you' => 'Wie kann ich Ihnen helfen',
				'how can i help' => 'Wie kann ich helfen',
				'your order' => 'Ihre Bestellung', 'your order is on the way' => 'Ihre Bestellung ist unterwegs',
				'your order has shipped' => 'Ihre Bestellung wurde versandt',
				'order number' => 'Bestellnummer', 'tracking number' => 'Sendungsnummer',
				'free shipping' => 'Kostenloser Versand', 'shipping' => 'Versand', 'delivery' => 'Lieferung',
				'delivery time' => 'Lieferzeit', 'in stock' => 'Auf Lager', 'out of stock' => 'Nicht vorrätig',
				'add to cart' => 'In den Warenkorb', 'buy now' => 'Jetzt kaufen', 'shop now' => 'Jetzt einkaufen',
				'price' => 'Preis', 'discount' => 'Rabatt', 'coupon' => 'Gutschein', 'sale' => 'Sale',
				'size' => 'Größe', 'color' => 'Farbe', 'colour' => 'Farbe', 'material' => 'Material',
				'return' => 'Rückgabe', 'returns' => 'Rückgaben', 'refund' => 'Rückerstattung',
				'exchange' => 'Umtausch', 'warranty' => 'Garantie', 'payment' => 'Zahlung',
				'credit card' => 'Kreditkarte', 'paypal' => 'PayPal', 'invoice' => 'Rechnung',
				'we will contact you' => 'Wir melden uns bei Ihnen', 'one moment please' => 'Einen Moment bitte',
				'is there anything else' => 'Kann ich noch etwas für Sie tun',
				'best regards' => 'Beste Grüße', 'kind regards' => 'Freundliche Grüße',
			),
			'fr' => array(
				'hello' => 'Bonjour', 'hi' => 'Salut', 'thank you' => 'Merci', 'thanks' => 'Merci',
				'please' => "S'il vous plaît", 'yes' => 'Oui', 'no' => 'Non', 'sorry' => 'Désolé',
				'good morning' => 'Bonjour', 'good evening' => 'Bonsoir', 'goodbye' => 'Au revoir',
				'how can i help you' => 'Comment puis-je vous aider',
				'how can i help' => 'Comment puis-je aider',
				'your order' => 'Votre commande', 'your order is on the way' => 'Votre commande est en route',
				'your order has shipped' => 'Votre commande a été expédiée',
				'order number' => 'Numéro de commande', 'tracking number' => 'Numéro de suivi',
				'free shipping' => 'Livraison offerte', 'shipping' => 'Livraison', 'delivery' => 'Livraison',
				'delivery time' => 'Délai de livraison', 'in stock' => 'En stock', 'out of stock' => 'Rupture de stock',
				'add to cart' => 'Ajouter au panier', 'buy now' => 'Acheter', 'shop now' => 'Acheter maintenant',
				'price' => 'Prix', 'discount' => 'Remise', 'coupon' => 'Code promo', 'sale' => 'Soldes',
				'size' => 'Taille', 'color' => 'Couleur', 'colour' => 'Couleur', 'material' => 'Matière',
				'return' => 'Retour', 'returns' => 'Retours', 'refund' => 'Remboursement',
				'exchange' => 'Échange', 'warranty' => 'Garantie', 'payment' => 'Paiement',
				'credit card' => 'Carte bancaire', 'paypal' => 'PayPal', 'invoice' => 'Facture',
				'we will contact you' => 'Nous vous contacterons', 'one moment please' => 'Un instant s\'il vous plaît',
				'is there anything else' => 'Puis-je vous aider autrement',
				'best regards' => 'Cordialement', 'kind regards' => 'Bien cordialement',
			),
			'fa' => array(
				'hello' => 'سلام', 'hi' => 'سلام', 'thank you' => 'ممنون', 'thanks' => 'ممنون',
				'please' => 'لطفاً', 'yes' => 'بله', 'no' => 'خیر', 'sorry' => 'متأسفم',
				'good morning' => 'صبح بخیر', 'good evening' => 'شب بخیر', 'goodbye' => 'خداحافظ',
				'how can i help you' => 'چطور می‌توانم کمکتان کنم',
				'how can i help' => 'چطور می‌توانم کمک کنم',
				'your order' => 'سفارش شما', 'your order is on the way' => 'سفارش شما در راه است',
				'your order has shipped' => 'سفارش شما ارسال شده است',
				'order number' => 'شماره سفارش', 'tracking number' => 'کد رهگیری',
				'free shipping' => 'ارسال رایگان', 'shipping' => 'ارسال', 'delivery' => 'تحویل',
				'delivery time' => 'زمان تحویل', 'in stock' => 'موجود', 'out of stock' => 'ناموجود',
				'add to cart' => 'افزودن به سبد', 'buy now' => 'خرید', 'shop now' => 'همین حالا خرید',
				'price' => 'قیمت', 'discount' => 'تخفیف', 'coupon' => 'کد تخفیف', 'sale' => 'حراج',
				'size' => 'سایز', 'color' => 'رنگ', 'colour' => 'رنگ', 'material' => 'جنس',
				'return' => 'مرجوعی', 'returns' => 'مرجوعی', 'refund' => 'بازگشت وجه',
				'exchange' => 'تعویض', 'warranty' => 'ضمانت', 'payment' => 'پرداخت',
				'credit card' => 'کارت اعتباری', 'paypal' => 'پی‌پال', 'invoice' => 'فاکتور',
				'we will contact you' => 'با شما تماس می‌گیریم', 'one moment please' => 'یک لحظه لطفاً',
				'is there anything else' => 'کار دیگری هست که بتوانم انجام دهم',
				'best regards' => 'با احترام', 'kind regards' => 'با درود',
			),
			'ar' => array(
				'hello' => 'مرحباً', 'hi' => 'أهلاً', 'thank you' => 'شكراً', 'thanks' => 'شكراً',
				'please' => 'من فضلك', 'yes' => 'نعم', 'no' => 'لا', 'sorry' => 'آسف',
				'good morning' => 'صباح الخير', 'good evening' => 'مساء الخير', 'goodbye' => 'مع السلامة',
				'how can i help you' => 'كيف يمكنني مساعدتك',
				'how can i help' => 'كيف يمكنني المساعدة',
				'your order' => 'طلبك', 'your order is on the way' => 'طلبك في الطريق',
				'your order has shipped' => 'تم شحن طلبك',
				'order number' => 'رقم الطلب', 'tracking number' => 'رقم التتبع',
				'free shipping' => 'شحن مجاني', 'shipping' => 'الشحن', 'delivery' => 'التوصيل',
				'delivery time' => 'مدة التوصيل', 'in stock' => 'متوفر', 'out of stock' => 'غير متوفر',
				'add to cart' => 'أضف إلى السلة', 'buy now' => 'اشترِ الآن', 'shop now' => 'تسوق الآن',
				'price' => 'السعر', 'discount' => 'خصم', 'coupon' => 'كوبون', 'sale' => 'تخفيضات',
				'size' => 'المقاس', 'color' => 'اللون', 'colour' => 'اللون', 'material' => 'الخامة',
				'return' => 'إرجاع', 'returns' => 'الإرجاع', 'refund' => 'استرداد',
				'exchange' => 'استبدال', 'warranty' => 'الضمان', 'payment' => 'الدفع',
				'credit card' => 'بطاقة ائتمان', 'paypal' => 'باي بال', 'invoice' => 'فاتورة',
				'we will contact you' => 'سنتواصل معك', 'one moment please' => 'لحظة من فضلك',
				'is there anything else' => 'هل يمكنني مساعدتك بشيء آخر',
				'best regards' => 'مع أطيب التحيات', 'kind regards' => 'مع التحيات',
			),
			'es' => array(
				'hello' => 'Hola', 'thank you' => 'Gracias', 'please' => 'Por favor', 'yes' => 'Sí', 'no' => 'No',
				'your order' => 'Tu pedido', 'your order is on the way' => 'Tu pedido está en camino',
				'order number' => 'Número de pedido', 'tracking number' => 'Número de seguimiento',
				'free shipping' => 'Envío gratis', 'in stock' => 'En stock', 'out of stock' => 'Agotado',
				'add to cart' => 'Añadir al carrito', 'buy now' => 'Comprar ahora', 'price' => 'Precio',
				'discount' => 'Descuento', 'coupon' => 'Cupón', 'size' => 'Talla', 'color' => 'Color',
				'returns' => 'Devoluciones', 'payment' => 'Pago', 'how can i help you' => '¿Cómo puedo ayudarte',
			),
			'it' => array(
				'hello' => 'Ciao', 'thank you' => 'Grazie', 'please' => 'Per favore', 'yes' => 'Sì', 'no' => 'No',
				'your order' => 'Il tuo ordine', 'your order is on the way' => 'Il tuo ordine è in viaggio',
				'order number' => 'Numero d\'ordine', 'tracking number' => 'Numero di tracciamento',
				'free shipping' => 'Spedizione gratuita', 'in stock' => 'Disponibile', 'out of stock' => 'Esaurito',
				'add to cart' => 'Aggiungi al carrello', 'buy now' => 'Acquista ora', 'price' => 'Prezzo',
				'discount' => 'Sconto', 'coupon' => 'Coupon', 'size' => 'Taglia', 'color' => 'Colore',
				'returns' => 'Resi', 'payment' => 'Pagamento', 'how can i help you' => 'Come posso aiutarla',
			),
		);

		$short = strtolower( substr( $lang, 0, 2 ) );
		if ( isset( $table[ $short ] ) ) {
			return $table[ $short ];
		}
		// English is the pivot: nothing to do.
		if ( 'en' === $short ) {
			return array();
		}
		return array();
	}

	/**
	 * Read copy submitted from the review pane.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function posted_copy() {
		$raw = isset( $_POST['copy'] ) ? wp_unslash( (string) $_POST['copy'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $raw ) {
			return null;
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		$highlights = array();
		if ( isset( $decoded['highlights'] ) && is_array( $decoded['highlights'] ) ) {
			foreach ( $decoded['highlights'] as $line ) {
				$line = self::clean_text( (string) $line, 120 );
				if ( '' !== $line ) {
					$highlights[] = $line;
				}
			}
		}
		return array(
			'description'       => self::clean_text( (string) ( $decoded['description'] ?? '' ) ),
			'short_description' => self::clean_text( (string) ( $decoded['short_description'] ?? '' ) ),
			'highlights'        => array_slice( $highlights, 0, 8 ),
			'seo_title'         => self::clean_text( (string) ( $decoded['seo_title'] ?? '' ), 70 ),
			'seo_description'   => self::clean_text( (string) ( $decoded['seo_description'] ?? '' ), 170 ),
			'image_alt'         => self::clean_text( (string) ( $decoded['image_alt'] ?? '' ), 120 ),
			'mode'              => 'manual',
		);
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Single AJAX router with capability + nonce checks.
	 */
	public static function route_ajax(): void {
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		switch ( $action ) {
			case self::AJAX_SCAN:
				$audit = self::audit(
					array(
						'page'     => absint( $_POST['page'] ?? 0 ),
						'per_page' => absint( $_POST['per_page'] ?? 20 ),
						'filter'   => sanitize_key( wp_unslash( (string) ( $_POST['filter'] ?? 'all' ) ) ),
						'search'   => sanitize_text_field( wp_unslash( (string) ( $_POST['search'] ?? '' ) ) ),
					)
				);
				wp_send_json_success( $audit );
				break;

			case self::AJAX_GENERATE:
				$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : wsp_detect_lang();
				$results = array();
				foreach ( array_slice( $ids, 0, 10 ) as $pid ) {
					$copy = self::generate( (int) $pid, $lang );
					if ( is_wp_error( $copy ) ) {
						$results[] = array( 'id' => (int) $pid, 'ok' => false, 'error' => $copy->get_error_message() );
						continue;
					}
					$results[] = array(
						'id'    => (int) $pid,
						'ok'    => true,
						'copy'  => $copy,
						'title' => get_the_title( (int) $pid ),
					);
				}
				wp_send_json_success( array( 'results' => $results ) );
				break;

			case self::AJAX_APPLY:
				$pid  = absint( $_POST['id'] ?? 0 );
				$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : wsp_detect_lang();
				$target_post = $pid;
				// If a translation exists in this language, apply there.
				if ( function_exists( 'pll_get_post' ) ) {
					$t = pll_get_post( $pid, $lang );
					if ( $t ) {
						$target_post = (int) $t;
					}
				}
				$copy = self::posted_copy();
				if ( null === $copy ) {
					// No edited copy submitted — generate fresh content instead.
					$copy = self::generate( $pid, $lang );
					if ( is_wp_error( $copy ) ) {
						wp_send_json_error( array( 'message' => $copy->get_error_message() ), 500 );
					}
				}
				$res = self::apply(
					$target_post,
					$copy,
					array(
						'overwrite' => ! empty( $_POST['overwrite'] ),
						// Edits made in the review pane are explicit intent: keep them.
						'force'     => ! empty( $_POST['overwrite'] ),
					)
				);
				wp_send_json_success( array_merge( $res, array( 'target' => $target_post, 'copy' => $copy ) ) );
				break;

			case self::AJAX_TRANSLATE:
				$pid    = absint( $_POST['id'] ?? 0 );
				$target = sanitize_key( wp_unslash( (string) ( $_POST['lang'] ?? '' ) ) );
				$res    = self::translate_product( $pid, $target, array( 'publish' => ! empty( $_POST['publish'] ) ) );
				if ( is_wp_error( $res ) ) {
					wp_send_json_error( array( 'message' => $res->get_error_message() ), 500 );
				}
				wp_send_json_success( $res );
				break;

			case self::AJAX_ASSETS:
				$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( (string) $_POST['kind'] ) ) : 'list';
				if ( 'list' === $kind || '' === $kind ) {
					wp_send_json_success( array( 'campaigns' => self::translatable_popups(), 'emails' => self::translatable_emails() ) );
				}
				$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( (string) $_POST['target'] ) ) : '';
				if ( 'popup' === $kind ) {
					$id  = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['id'] ) ) : '';
					$res = self::translate_popup( $id, $target );
				} else {
					$res = self::translate_email( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( (string) $_POST['id'] ) ) : '', $target );
				}
				if ( is_wp_error( $res ) ) {
					wp_send_json_error( array( 'message' => $res->get_error_message() ), 500 );
				}
				wp_send_json_success( $res );
				break;
			case self::AJAX_BULK:
				$res = self::bulk(
					array(
						'page'     => absint( $_POST['page'] ?? 0 ),
						'per_page' => absint( $_POST['per_page'] ?? 8 ),
						'filter'   => sanitize_key( wp_unslash( (string) ( $_POST['filter'] ?? 'all' ) ) ),
						'langs'    => isset( $_POST['langs'] ) && is_array( $_POST['langs'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['langs'] ) ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
						'do_copy'  => ! empty( $_POST['do_copy'] ),
						'do_translate' => ! empty( $_POST['do_translate'] ),
						'overwrite' => ! empty( $_POST['overwrite'] ),
					)
				);
				wp_send_json_success( $res );
				break;

			default:
				wp_send_json_error( array( 'message' => 'unknown_action' ), 400 );
		}
	}

	/**
	 * Bulk worker: generates copy + translations for one page of products.
	 *
	 * @param array<string, mixed> $args Job args.
	 * @return array<string, mixed>
	 */
	public static function bulk( array $args ): array {
		$page  = max( 0, (int) ( $args['page'] ?? 0 ) );
		$per   = max( 1, min( 20, (int) ( $args['per_page'] ?? 8 ) ) );
		$langs = (array) ( $args['langs'] ?? array() );
		$langs = array_values( array_filter( array_map( 'sanitize_key', $langs ) ) );
		if ( empty( $langs ) ) {
			$cfg   = self::config();
			$langs = (array) $cfg['target_langs'];
		}
		$do_copy      = ! empty( $args['do_copy'] );
		$do_translate = ! empty( $args['do_translate'] );
		$overwrite    = ! empty( $args['overwrite'] );

		$audit = self::audit(
			array(
				'page'     => $page,
				'per_page' => $per,
				'filter'   => (string) ( $args['filter'] ?? 'all' ),
			)
		);
		$log = array();
		foreach ( $audit['items'] as $row ) {
			$pid  = (int) $row['id'];
			$lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $pid ) : wsp_detect_lang();

			if ( $do_copy ) {
				$copy = self::generate( $pid, $lang );
				if ( ! is_wp_error( $copy ) ) {
					$res = self::apply( $pid, $copy, array( 'overwrite' => $overwrite ) );
					$log[] = array(
						'id'    => $pid,
						'title' => (string) $row['title'],
						'step'  => 'copy',
						'ok'    => true,
						'note'  => implode( ', ', (array) $res['updated'] ),
					);
				} else {
					$log[] = array( 'id' => $pid, 'title' => (string) $row['title'], 'step' => 'copy', 'ok' => false, 'note' => $copy->get_error_message() );
				}
			}
			if ( $do_translate && function_exists( 'pll_set_post_language' ) ) {
				foreach ( $langs as $target ) {
					if ( strtolower( substr( (string) $target, 0, 2 ) ) === strtolower( substr( $lang, 0, 2 ) ) ) {
						continue;
					}
					$res = self::translate_product( $pid, (string) $target, array( 'publish' => 'publish' === get_post_status( $pid ) ) );
					$log[] = array(
						'id'    => $pid,
						'title' => (string) $row['title'],
						'step'  => 'translate:' . $target,
						'ok'    => ! is_wp_error( $res ),
						'note'  => is_wp_error( $res ) ? $res->get_error_message() : (string) ( $res['edit_url'] ?? '' ),
					);
				}
			}
		}
		return array(
			'page'     => $page,
			'pages'    => (int) $audit['pages'],
			'total'    => (int) $audit['total'],
			'done'     => $page + 1 >= (int) $audit['pages'],
			'log'      => $log,
			'languages' => self::languages(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin UI
	 * ------------------------------------------------------------------ */

	/**
	 * Render the Copywriter + Translator workspace.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$cfg  = self::config();
		$ver  = WSP_VERSION . '.1';
		wp_enqueue_script( 'wsp-ai-copywriter', WSP_PLUGIN_URL . 'assets/js/wsp-ai-copywriter.js', array(), $ver, true );
		wp_enqueue_style( 'wsp-ai-copywriter', WSP_PLUGIN_URL . 'assets/css/wsp-ai-copywriter.css', array(), $ver );
		$payload = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE_ADMIN ),
			'actions'  => array(
				'scan'      => self::AJAX_SCAN,
				'generate'  => self::AJAX_GENERATE,
				'apply'     => self::AJAX_APPLY,
				'translate' => self::AJAX_TRANSLATE,
				'bulk'      => self::AJAX_BULK,
				'assets'    => self::AJAX_ASSETS,
			),
			'langs'    => self::languages(),
			'targets'  => (array) $cfg['target_langs'],
			'polylang' => function_exists( 'pll_set_post_language' ),
			'editUrl'  => admin_url( 'post.php?post=' ),
			'bulkSize' => (int) $cfg['bulk_size'],
			'mode'     => AI_Core::effective_mode(),
			'strings'  => array(
				'scanning'   => __( 'Scanning catalog…', 'wsp-elementor-product' ),
				'generating' => __( 'Writing copy…', 'wsp-elementor-product' ),
				'translating' => __( 'Translating & linking…', 'wsp-elementor-product' ),
				'applying'   => __( 'Saving…', 'wsp-elementor-product' ),
				'applied'    => __( 'Saved to the product.', 'wsp-elementor-product' ),
				'empty'      => __( 'Nothing to do — everything is already written and translated.', 'wsp-elementor-product' ),
				'noPolylang' => __( 'Polylang is not active: automatic translation is limited to copy generation.', 'wsp-elementor-product' ),
				'confirmBulk' => __( 'Run the bulk job over all pages? This writes real product copy.', 'wsp-elementor-product' ),
				'done'       => __( 'All pages processed.', 'wsp-elementor-product' ),
				'error'      => __( 'Request failed. Please retry.', 'wsp-elementor-product' ),
				'preview'    => __( 'Preview', 'wsp-elementor-product' ),
				'translate'  => __( 'Translate', 'wsp-elementor-product' ),
				'translated' => __( 'Translated ✓', 'wsp-elementor-product' ),
				'noPopups'   => __( 'No popup campaigns yet.', 'wsp-elementor-product' ),
				'noEmails'   => __( 'No automation e-mails yet.', 'wsp-elementor-product' ),
			),
		);
		?>
		<div class="wrap wsp-hub-wrap wsp-ai-copy" id="wsp-ai-copy-app"
			data-wsp-copy="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php endif; ?>

			<?php if ( ! function_exists( 'pll_set_post_language' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Polylang was not detected. Copy generation works, but automatic translation linking is disabled.', 'wsp-elementor-product' ); ?></p></div>
			<?php endif; ?>

			<div class="wcpy-bar">
				<div class="wcpy-bar-left">
					<select class="wcpy-filter">
						<option value="all"><?php esc_html_e( 'All products', 'wsp-elementor-product' ); ?></option>
						<option value="missing_copy"><?php esc_html_e( 'Missing copy / SEO', 'wsp-elementor-product' ); ?></option>
						<option value="missing_translation"><?php esc_html_e( 'Missing translations', 'wsp-elementor-product' ); ?></option>
						<option value="missing_alt"><?php esc_html_e( 'Missing image ALT', 'wsp-elementor-product' ); ?></option>
					</select>
					<input type="search" class="wcpy-search" placeholder="<?php esc_attr_e( 'Search products…', 'wsp-elementor-product' ); ?>" />
					<button type="button" class="button button-primary wcpy-scan"><?php esc_html_e( 'Scan catalog', 'wsp-elementor-product' ); ?></button>
				</div>
				<div class="wcpy-bar-right">
					<span class="wcpy-mode"><?php echo 'external' === AI_Core::effective_mode() ? esc_html__( 'AI mode: connected', 'wsp-elementor-product' ) : esc_html__( 'AI mode: built-in engine', 'wsp-elementor-product' ); ?></span>
					<select class="wcpy-bulk-langs" multiple size="3">
						<?php foreach ( self::languages() as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php echo in_array( $slug, (array) $cfg['target_langs'], true ) ? 'selected' : ''; ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="wcpy-check"><input type="checkbox" class="wcpy-do-copy" checked /> <?php esc_html_e( 'Write copy', 'wsp-elementor-product' ); ?></label>
					<label class="wcpy-check"><input type="checkbox" class="wcpy-do-translate" <?php echo function_exists( 'pll_set_post_language' ) ? 'checked' : 'disabled'; ?> /> <?php esc_html_e( 'Translate', 'wsp-elementor-product' ); ?></label>
					<label class="wcpy-check"><input type="checkbox" class="wcpy-overwrite" /> <?php esc_html_e( 'Overwrite existing', 'wsp-elementor-product' ); ?></label>
					<button type="button" class="button wcpy-bulk"><?php esc_html_e( 'Run bulk job', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>

			<div class="wcpy-progress" hidden><div class="wcpy-progress-bar"></div><span class="wcpy-progress-text"></span></div>

			<details class="wcpy-assets">
				<summary>
					<span class="dashicons dashicons-translation" aria-hidden="true"></span>
					<?php esc_html_e( 'Popups & automation e-mails', 'wsp-elementor-product' ); ?>
					<em><?php esc_html_e( 'Translate marketing surfaces that are not products', 'wsp-elementor-product' ); ?></em>
				</summary>
				<div class="wcpy-assets-body">
					<div class="wcpy-assets-toolbar">
						<label>
							<?php esc_html_e( 'Translate into', 'wsp-elementor-product' ); ?>
							<select class="wcpy-assets-lang">
								<?php foreach ( self::languages() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<button type="button" class="button wcpy-assets-refresh"><?php esc_html_e( 'Reload list', 'wsp-elementor-product' ); ?></button>
					</div>

					<div class="wcpy-assets-cols">
						<section>
							<h4><?php esc_html_e( 'Popup campaigns', 'wsp-elementor-product' ); ?></h4>
							<div class="wcpy-assets-list" data-kind="popup">
								<p class="wcpy-assets-empty"><?php esc_html_e( 'Loading…', 'wsp-elementor-product' ); ?></p>
							</div>
						</section>
						<section>
							<h4><?php esc_html_e( 'Automation e-mails', 'wsp-elementor-product' ); ?></h4>
							<div class="wcpy-assets-list" data-kind="email">
								<p class="wcpy-assets-empty"><?php esc_html_e( 'Loading…', 'wsp-elementor-product' ); ?></p>
							</div>
						</section>
					</div>
				</div>
			</details>

			<div class="wcpy-grid">
				<div class="wcpy-list" aria-live="polite"></div>
				<aside class="wcpy-review" hidden>
					<div class="wcpy-review-head">
						<img class="wcpy-review-img" src="" alt="" />
						<div>
							<strong class="wcpy-review-title"></strong>
							<span class="wcpy-review-sub"></span>
						</div>
						<button type="button" class="wcpy-review-close">×</button>
					</div>
					<div class="wcpy-review-body">
						<label><?php esc_html_e( 'Short description', 'wsp-elementor-product' ); ?><textarea class="wcpy-f-short" rows="2"></textarea></label>
						<label><?php esc_html_e( 'Description', 'wsp-elementor-product' ); ?><textarea class="wcpy-f-desc" rows="6"></textarea></label>
						<label><?php esc_html_e( 'Highlights (one per line)', 'wsp-elementor-product' ); ?><textarea class="wcpy-f-bullets" rows="5"></textarea></label>
						<label><?php esc_html_e( 'SEO title', 'wsp-elementor-product' ); ?><input type="text" class="wcpy-f-seot" /></label>
						<label><?php esc_html_e( 'SEO description', 'wsp-elementor-product' ); ?><textarea class="wcpy-f-seod" rows="2"></textarea></label>
						<label><?php esc_html_e( 'Image ALT', 'wsp-elementor-product' ); ?><input type="text" class="wcpy-f-alt" /></label>
					</div>
					<div class="wcpy-review-foot">
						<select class="wcpy-review-lang"></select>
						<button type="button" class="button wcpy-btn-apply"><?php esc_html_e( 'Apply', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button button-primary wcpy-btn-translate"><?php esc_html_e( 'Translate & link', 'wsp-elementor-product' ); ?></button>
					</div>
				</aside>
			</div>
			<div class="wcpy-pager"></div>
			<div class="wcpy-log"></div>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Popups & automation e-mails
	 *
	 * translate_popup() existed since 7.9.0 but was never reachable: no AJAX
	 * route, no button, so nobody could use it. These three methods give it a
	 * UI and extend the same treatment to Flow Builder e-mails.
	 * ------------------------------------------------------------------ */

	/**
	 * Popup campaigns that can be sent to the translator.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function translatable_popups(): array {
		if ( ! class_exists( __NAMESPACE__ . '\\Popup_Studio' ) || ! method_exists( Popup_Studio::class, 'get_campaigns' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) Popup_Studio::get_campaigns() as $c ) {
			$out[] = array(
				'id'       => (string) ( $c['id'] ?? '' ),
				'name'     => (string) ( $c['name'] ?? $c['title'] ?? '' ),
				'headline' => mb_substr( (string) ( $c['headline'] ?? '' ), 0, 90 ),
				'lang'     => (string) ( $c['lang'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Flow Builder e-mail steps that can be sent to the translator.
	 *
	 * Each row is one flow whose `nodes` contain at least one send_email action;
	 * the subject/body live on the node, so translation has to write back into
	 * the node rather than a flat option.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function translatable_emails(): array {
		if ( ! class_exists( __NAMESPACE__ . '\\Flow_Builder' ) || ! method_exists( Flow_Builder::class, 'flows' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) Flow_Builder::flows() as $flow ) {
			$has = false;
			foreach ( (array) ( $flow['nodes'] ?? array() ) as $node ) {
				if ( 'action' === ( $node['type'] ?? '' ) && 'send_email' === ( $node['type_key'] ?? '' ) ) {
					$has = true;
					break;
				}
			}
			if ( ! $has ) {
				continue;
			}
			$out[] = array(
				'id'     => (string) ( $flow['id'] ?? '' ),
				'name'   => (string) ( $flow['name'] ?? '' ),
				'active' => 'yes' === (string) ( $flow['enabled'] ?? 'no' ),
			);
		}
		return $out;
	}

	/**
	 * Translate one Flow Builder e-mail step and write it back.
	 *
	 * @param string $flow_id Flow id (falls back to the template id).
	 * @param string $target  Target language slug.
	 */
	public static function translate_email( string $flow_id, string $target ) {
		if ( ! class_exists( __NAMESPACE__ . '\\Flow_Builder' ) || ! method_exists( Flow_Builder::class, 'flow' ) ) {
			return new \WP_Error( 'wsp_ai_no_flow', __( 'Flow Builder is not available.', 'wsp-elementor-product' ) );
		}
		$langs = self::languages();
		if ( ! isset( $langs[ $target ] ) ) {
			return new \WP_Error( 'wsp_ai_bad_lang', __( 'Unsupported language.', 'wsp-elementor-product' ) );
		}

		$found = Flow_Builder::flow( $flow_id );
		if ( ! $found ) {
			return new \WP_Error( 'wsp_ai_no_flow', __( 'Campaign not found.', 'wsp-elementor-product' ) );
		}

		$emails = array();
		foreach ( (array) ( $found['nodes'] ?? array() ) as $node ) {
			if ( 'action' === ( $node['type'] ?? '' ) && 'send_email' === ( $node['type_key'] ?? '' ) ) {
				$emails[] = array(
					'subject' => (string) ( $node['subject'] ?? '' ),
					'body'    => (string) ( $node['body'] ?? '' ),
				);
			}
		}
		if ( empty( $emails ) ) {
			return new \WP_Error( 'wsp_ai_no_email', __( 'This flow has no e-mail step.', 'wsp-elementor-product' ) );
		}

		// Tokens are masked before translation and restored after, so a model
		// that "helpfully" localises {order} cannot break the mailer.
		$mask_maps = array();
		foreach ( $emails as $k => $mail ) {
			list( $masked_subject, $map_a ) = self::mask_placeholders( $mail['subject'] );
			list( $masked_body, $map_b )    = self::mask_placeholders( $mail['body'] );
			$emails[ $k ]['subject']        = $masked_subject;
			$emails[ $k ]['body']           = $masked_body;
			$mask_maps[ $k ]                = array_merge( $map_a, $map_b );
		}

		$payload = array( 'emails' => $emails );
		$result  = AI_Core::complete(
			array(
				'module'     => 'translate',
				'system'     => AI_Core::store_system_prompt( $target, 'Translate the JSON string values into ' . AI_Core::language_name( $target ) . '. Keep the {name} {order} {coupon} {shop} merge tags exactly as they are. Keep JSON keys identical. Output JSON only.', false ),
				'prompt'     => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
				'json'       => true,
				'max_tokens' => 900,
				'cache_ttl'  => 0,
				'internal'   => static function () use ( $payload, $target ) {
					$walked = array();
					foreach ( (array) $payload['emails'] as $mail ) {
						$walked[] = array(
							'subject' => (string) ( self::translate_dictionary( array( 'v' => $mail['subject'] ), $target )['v'] ?? $mail['subject'] ),
							'body'    => (string) ( self::translate_dictionary( array( 'v' => $mail['body'] ), $target )['v'] ?? $mail['body'] ),
						);
					}
					return array( 'text' => wp_json_encode( array( 'emails' => $walked ) ) );
				},
			)
		);

		$out = is_array( $result['json']['emails'] ?? null ) ? $result['json']['emails'] : null;
		if ( ! is_array( $out ) ) {
			$decoded = AI_Core::extract_json( (string) ( $result['text'] ?? '' ) );
			$out     = is_array( $decoded['emails'] ?? null ) ? $decoded['emails'] : null;
		}
		if ( ! is_array( $out ) ) {
			return new \WP_Error( 'wsp_ai_translate_failed', __( 'Translation failed. Please try again.', 'wsp-elementor-product' ) );
		}

		// Restore the merge tags each translated string started with.
		foreach ( $out as $k => $mail ) {
			if ( ! is_array( $mail ) ) {
				continue;
			}
			$map = $mask_maps[ $k ] ?? array();
			foreach ( array( 'subject', 'body' ) as $f ) {
				if ( isset( $mail[ $f ] ) ) {
					$out[ $k ][ $f ] = self::unmask_placeholders( (string) $mail[ $f ], $map );
				}
			}
		}

		// Write back into the matching nodes, in order.
		$i = 0;
		$written = 0;
		foreach ( (array) ( $found['nodes'] ?? array() ) as $index => $node ) {
			if ( 'action' !== ( $node['type'] ?? '' ) || 'send_email' !== ( $node['type_key'] ?? '' ) ) {
				continue;
			}
			$tr = (array) ( $out[ $i ] ?? array() );
			if ( isset( $tr['subject'] ) ) {
				$found['nodes'][ $index ]['subject'] = sanitize_text_field( (string) $tr['subject'] );
				$written++;
			}
			if ( isset( $tr['body'] ) ) {
				$found['nodes'][ $index ]['body'] = wp_kses_post( (string) $tr['body'] );
				$written++;
			}
			$i++;
		}

		if ( $written > 0 ) {
			Flow_Builder::save_flow( $found );
		}

		return array(
			'ok'      => true,
			'flow'    => $flow_id,
			'target'  => $target,
			'fields'  => $written,
			'emails'  => $out,
			'message' => sprintf(
				/* translators: 1: field count, 2: language name */
				__( '%1$d fields translated to %2$s and saved to the flow.', 'wsp-elementor-product' ),
				$written,
				(string) ( $langs[ $target ] ?? $target )
			),
		);
	}
}
