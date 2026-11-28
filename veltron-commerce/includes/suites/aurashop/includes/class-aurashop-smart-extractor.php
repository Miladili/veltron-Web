<?php
/**
 * Smart Product Attribute Unifier & Description NLP Spec Extractor.
 *
 * 1. Automatically scans Product Title, Short Description, Full Description (HTML tables,
 *    bullet lists, Key:Value lines, and multilingual free-text keywords in DE/FA/EN) + Variation metadata
 *    when product attributes are missing or incomplete!
 * 2. Merges duplicate/messy attributes (e.g. FARBEN + L_FARBEN + pa_color -> unified 'color' facet).
 * 3. Resolves cryptic numeric variation terms ('1', '2', '3') via variation images/descriptions/titles
 *    so raw meaningless numbers never pollute color/material filters!
 * 4. Stores unified specs in a fast indexed MySQL table `{prefix}aurashop_smart_index` for <5ms faceted queries!
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Smart_Extractor {

	/**
	 * Current schema/extractor version. Bumping auto-upgrades table & re-indexes lazily.
	 */
	const INDEX_VERSION = '3.6';

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_Smart_Extractor|null
	 */
	private static $instance = null;

	/**
	 * Whether table existence was verified in this request.
	 *
	 * @var bool
	 */
	private $table_verified = false;

	/**
	 * Product IDs queued for non-blocking post-response indexing on shutdown.
	 *
	 * @var int[]
	 */
	private $deferred_ids = array();

	/**
	 * Whether shutdown indexing hook has been registered.
	 *
	 * @var bool
	 */
	private $shutdown_registered = false;

	/**
	 * Display priority order for curated, high-signal shopping facets across ALL supported store verticals
	 * (Jewelry/Fashion, Grocery/Supermarket, Restaurant/Cafe, Perfume/Beauty, General Retail).
	 *
	 * @var string[]
	 */
	private static $facet_priority = array(
		'color',
		'material',
		'purity',
		'style',
		'stone',
		'motif',
		'ring_size',
		'length',
		'size',
		'water_resistance',
		// Lighters, Vape & Pods
		'nicotine',
		'resistance',
		'battery_mah',
		'puff_count',
		'flame_type',
		'eliquid_ratio',
		// Grocery & Supermarket
		'diet',
		'pack_weight',
		'origin',
		// Restaurant & Cafe
		'course',
		'spice_level',
		// Perfume & Fragrance
		'concentration',
		'olfactive',
		'notes',
		'volume',
		// Shared
		'gender',
	);

	/**
	 * Vertical-specific facet order overrides when an industry profile is active.
	 *
	 * @param string $vertical Vertical slug.
	 * @return string[]
	 */
	private function get_vertical_facet_order( $vertical = '' ) {
		if ( '' === $vertical && class_exists( '\\WSP_Elementor_Product\\Industry_Presets' ) ) {
			$vertical = \WSP_Elementor_Product\Industry_Presets::get_active_vertical();
		}
		if ( 'lighter_vape' === $vertical ) {
			return array( 'nicotine', 'resistance', 'battery_mah', 'puff_count', 'flame_type', 'eliquid_ratio', 'material', 'color', 'origin' );
		}
		if ( 'grocery_fresh' === $vertical ) {
			return array( 'diet', 'pack_weight', 'origin', 'flavor', 'size', 'color' );
		}
		if ( 'restaurant_bistro' === $vertical ) {
			return array( 'course', 'diet', 'spice_level', 'size', 'pack_weight' );
		}
		if ( 'perfume_atelier' === $vertical ) {
			return array( 'olfactive', 'concentration', 'volume', 'notes', 'gender', 'origin', 'color' );
		}
		if ( 'jewelry_luxury' === $vertical ) {
			return array( 'purity', 'material', 'stone', 'gemstone', 'plating', 'clasp', 'movement', 'diameter', 'water_resistance', 'ring_size', 'length' );
		}
		return self::$facet_priority;
	}

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_Smart_Extractor
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'maybe_install_table' ), 5 );
		add_action( 'save_post_product', array( $this, 'on_product_saved' ), 30, 1 );
		add_action( 'woocommerce_update_product', array( $this, 'on_product_saved' ), 30, 1 );
		add_action( 'before_delete_post', array( $this, 'on_product_deleted' ), 10, 1 );
		add_action( 'wp_trash_post', array( $this, 'on_product_deleted' ), 10, 1 );
		add_action( 'untrash_post', array( $this, 'on_product_saved' ), 10, 1 );

		// Admin toolbar 1-click Re-Index button for store admins
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_reindex_link' ), 999 );
		add_action( 'admin_init', array( $this, 'handle_manual_reindex_request' ) );
		add_action( 'admin_notices', array( $this, 'render_reindex_admin_notice' ) );
	}

	/**
	 * Get custom lookup table name.
	 *
	 * @return string
	 */
	public function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'aurashop_smart_index';
	}

	/**
	 * Ensure `{prefix}aurashop_smart_index` exists.
	 */
	public function maybe_install_table() {
		if ( $this->table_verified ) {
			return;
		}
		$installed_ver = get_option( 'aurashop_smart_index_db_ver', '' );
		if ( self::INDEX_VERSION === $installed_ver ) {
			$this->table_verified = true;
			return;
		}

		global $wpdb;
		$table           = $this->get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			product_id BIGINT(20) UNSIGNED NOT NULL,
			facet_key VARCHAR(64) NOT NULL,
			facet_type VARCHAR(20) NOT NULL DEFAULT 'checkbox',
			facet_label_orig VARCHAR(191) NOT NULL DEFAULT '',
			term_slug VARCHAR(191) NOT NULL,
			term_label_orig VARCHAR(191) NOT NULL DEFAULT '',
			color_hex VARCHAR(32) NOT NULL DEFAULT '',
			PRIMARY KEY  (product_id, facet_key, term_slug),
			KEY idx_facet_term (facet_key, term_slug),
			KEY idx_product (product_id)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $sql );

		// Clear old version rows if upgrading
		if ( '' !== $installed_ver && self::INDEX_VERSION !== $installed_ver ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "TRUNCATE TABLE {$table}" );
			delete_post_meta_by_key( '_aurashop_idx_ver' );
		}

		update_option( 'aurashop_smart_index_db_ver', self::INDEX_VERSION, true );
		$this->table_verified = true;
	}

	/**
	 * Re-index a single product when saved/updated, or purge if unpublished.
	 *
	 * @param int $product_id Product ID.
	 */
	public function on_product_saved( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || wp_is_post_revision( $product_id ) || 'product' !== get_post_type( $product_id ) ) {
			return;
		}
		if ( 'publish' !== get_post_status( $product_id ) ) {
			$this->on_product_deleted( $product_id );
			return;
		}
		$this->index_single_product( $product_id );
		if ( class_exists( '\\WSP_Elementor_Product\\Suites\\AuraShop_Module' ) ) {
			\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->bump_cache_version();
		}
	}

	/**
	 * Clean index rows & version stamp when a product is deleted, trashed, or unpublished.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_product_deleted( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 || 'product' !== get_post_type( $post_id ) ) {
			return;
		}
		global $wpdb;
		$table = $this->get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'product_id' => $post_id ), array( '%d' ) );
		delete_post_meta( $post_id, '_aurashop_idx_ver' );
		if ( class_exists( '\\WSP_Elementor_Product\\Suites\\AuraShop_Module' ) ) {
			\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->bump_cache_version();
		}
	}

	/**
	 * Ensure a given list of product IDs are indexed in `{prefix}aurashop_smart_index`.
	 * Indexes unindexed products in a fast batch (capped per request so big stores never timeout).
	 *
	 * @param int[] $product_ids Product IDs on the current shop/category archive.
	 */
	public function ensure_products_indexed( $product_ids ) {
		if ( empty( $product_ids ) ) {
			return;
		}
		$this->maybe_install_table();

		global $wpdb;
		$ids_clean = array_values( array_unique( array_filter( array_map( 'absint', $product_ids ) ) ) );
		if ( empty( $ids_clean ) ) {
			return;
		}

		// Find which product IDs already have current _aurashop_idx_ver via parameterized placeholders.
		$placeholders = implode( ',', array_fill( 0, count( $ids_clean ), '%d' ) );
		$params       = array_merge( array( self::INDEX_VERSION ), $ids_clean );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$already = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_aurashop_idx_ver' AND meta_value = %s AND post_id IN ({$placeholders})",
				$params
			)
		);

		$already_map = array_fill_keys( array_map( 'absint', (array) $already ), true );
		$missing     = array();
		foreach ( $ids_clean as $pid ) {
			if ( ! isset( $already_map[ $pid ] ) ) {
				$missing[] = $pid;
			}
		}

		if ( empty( $missing ) ) {
			return;
		}

		// Keep Elementor editor/preview requests lightweight so large catalogs never stall or hit timeouts.
		$is_el_editor = class_exists( '\WSP_Elementor_Product\Plugin' ) && \WSP_Elementor_Product\Plugin::is_elementor_editor();

		// Keep synchronous frontend indexing ultra-light (<=16 products, <40ms) so HTML & wp_footer()
		// reach the browser immediately and WoodMart's header scripts activate with ZERO delay!
		$sync_limit = $is_el_editor
			? 6
			: ( ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) ? 36 : 16 );
		$sync_batch = array_slice( $missing, 0, $sync_limit );
		foreach ( $sync_batch as $pid ) {
			try {
				$this->index_single_product( $pid );
			} catch ( \Throwable $e ) {
				continue;
			}
		}

		// Queue any remaining unindexed products for post-response shutdown indexing (skip during Elementor editing).
		if ( ! $is_el_editor ) {
			$remaining = array_slice( $missing, $sync_limit, 160 );
			if ( ! empty( $remaining ) ) {
				foreach ( $remaining as $rem_id ) {
					$this->deferred_ids[ $rem_id ] = $rem_id;
				}
				if ( ! $this->shutdown_registered ) {
					$this->shutdown_registered = true;
					add_action( 'shutdown', array( $this, 'process_deferred_indexing' ), 999 );
				}
			}
		}
	}

	/**
	 * Flush HTTP response to the browser first (when supported by PHP-FPM/LiteSpeed),
	 * then finish indexing remaining catalog products in the background with zero user-facing latency!
	 */
	public function process_deferred_indexing() {
		if ( empty( $this->deferred_ids ) ) {
			return;
		}
		$can_detach = function_exists( 'fastcgi_finish_request' );
		if ( $can_detach ) {
			@fastcgi_finish_request(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		// If FPM detached from browser, index up to 160; otherwise keep shutdown super short (24 items)
		$limit = $can_detach ? 160 : 24;
		$queue = array_slice( array_values( $this->deferred_ids ), 0, $limit );
		$this->deferred_ids = array();

		foreach ( $queue as $pid ) {
			$this->index_single_product( (int) $pid );
		}
	}

	/**
	 * Extract & Index ALL Explicit + Description-Derived Specs for a Single Product!
	 *
	 * @param int $product_id Product ID.
	 */
	public function index_single_product( $product_id ) {
		$this->maybe_install_table();

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$brand_tax = AuraShop_WoodMart_Bridge::instance()->get_brand_taxonomy();
		$records   = array(); // key: facet_key . '|' . term_slug => row array

		$add_record = function ( $facet_key, $facet_type, $facet_label, $term_slug, $term_label, $color_hex = '' ) use ( &$records, $product_id ) {
			$facet_key = sanitize_key( $facet_key );
			$term_slug = sanitize_title( $term_slug );
			if ( '' === $facet_key || '' === $term_slug ) {
				return;
			}
			// Block junk placeholder/table-header terms like 'Beschreibung', 'Eigenschaft', 'Wert', 'Uncategorized'
			if ( in_array( $term_slug, array( 'beschreibung', 'eigenschaft', 'wert', 'unkategorisiert', 'uncategorized', 'keine-angabe', 'n-a', 'ja', 'nein' ), true ) ) {
				return;
			}
			// Never allow bare cryptic digits ('1', '2', '3') inside color, material, finish, stone, purity, or gender!
			if ( in_array( $facet_key, array( 'color', 'material', 'purity', 'stone', 'finish', 'gender' ), true ) && preg_match( '/^\d{1,2}$/', $term_slug ) ) {
				return;
			}

			$uid = $facet_key . '|' . $term_slug;
			if ( ! isset( $records[ $uid ] ) ) {
				$records[ $uid ] = array(
					'product_id'       => (int) $product_id,
					'facet_key'        => $facet_key,
					'facet_type'       => $facet_type,
					'facet_label_orig' => mb_substr( trim( (string) $facet_label ), 0, 185, 'UTF-8' ),
					'term_slug'        => mb_substr( $term_slug, 0, 185, 'UTF-8' ),
					'term_label_orig'  => mb_substr( trim( (string) $term_label ), 0, 185, 'UTF-8' ),
					'color_hex'        => $color_hex,
				);
			} elseif ( '' !== $color_hex && '' === $records[ $uid ]['color_hex'] ) {
				$records[ $uid ]['color_hex'] = $color_hex;
			}
		};

		$i18n = AuraShop_I18n::instance();

		/* ------------------------------------------------------------------
		 * PHASE 1: Read Explicit WooCommerce Product Attributes (Global & Local)
		 *          + Unify Duplicate Taxonomies (FARBEN / L_FARBEN)
		 *          + Intercept Numeric Terms ('1', '2', '3')!
		 * ------------------------------------------------------------------ */
		$wc_attrs          = $product->get_attributes();
		$has_numeric_codes = false;

		if ( ! empty( $wc_attrs ) ) {
			foreach ( $wc_attrs as $attr_name => $attr_obj ) {
				if ( ! is_object( $attr_obj ) ) {
					continue;
				}
				if ( $brand_tax && $attr_name === $brand_tax ) {
					continue;
				}

				$raw_label = $attr_obj->is_taxonomy()
					? $i18n->get_taxonomy_label( $attr_name )
					: $attr_obj->get_name();

				$canonical_facet = $this->normalize_facet_key( $attr_name, $raw_label );
				if ( '' === $canonical_facet ) {
					continue;
				}
				$facet_type = $this->infer_facet_display_type( $canonical_facet );

				if ( $attr_obj->is_taxonomy() ) {
					$terms = wc_get_product_terms( $product_id, $attr_name, array( 'fields' => 'all' ) );
					if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
						foreach ( $terms as $term ) {
							$t_name = trim( $term->name );
							// Check if term is a raw cryptic number like "1", "2", "3", "01"
							if ( preg_match( '/^0*\d{1,3}$/', $t_name ) ) {
								$num_val = (int) $t_name;
								if ( 'ring_size' === $canonical_facet || ( 'size' === $canonical_facet && $num_val >= 44 && $num_val <= 72 ) ) {
									$add_record( 'ring_size', 'button', $raw_label, 'gr-' . $num_val, 'Gr. ' . $num_val );
								} else {
									// Mark that this product uses numeric variant codes ('1', '2', '3') so Phase 2 inspects variations deeply!
									$has_numeric_codes = true;
								}
								continue;
							}

							$norm = $this->normalize_term_value( $canonical_facet, $t_name, $term );
							$add_record(
								$norm['facet_key'],
								$norm['facet_type'] ? $norm['facet_type'] : $facet_type,
								$raw_label,
								$norm['slug'],
								$norm['label'],
								$norm['hex']
							);
						}
					}
				} else {
					// Local custom product attribute typed directly on product edit screen!
					$options = $attr_obj->get_options();
					if ( is_array( $options ) ) {
						foreach ( $options as $opt_str ) {
							$opt_str = trim( (string) $opt_str );
							if ( '' === $opt_str ) {
								continue;
							}
							if ( preg_match( '/^0*\d{1,3}$/', $opt_str ) ) {
								$num_val = (int) $opt_str;
								if ( 'ring_size' === $canonical_facet || ( 'size' === $canonical_facet && $num_val >= 44 && $num_val <= 72 ) ) {
									$add_record( 'ring_size', 'button', $raw_label, 'gr-' . $num_val, 'Gr. ' . $num_val );
								} else {
									$has_numeric_codes = true;
								}
								continue;
							}

							$norm = $this->normalize_term_value( $canonical_facet, $opt_str, null );
							$add_record(
								$norm['facet_key'],
								$norm['facet_type'] ? $norm['facet_type'] : $facet_type,
								$raw_label,
								$norm['slug'],
								$norm['label'],
								$norm['hex']
							);
						}
					}
				}
			}
		}

		/* ------------------------------------------------------------------
		 * PHASE 2: Inspect Child Variations (Descriptions, SKUs, Image Filenames/Alt)
		 *          Especially critical when attributes used '1', '2', '3'!
		 * ------------------------------------------------------------------ */
		$variation_text_chunks = array();
		if ( $product->is_type( 'variable' ) ) {
			$children = array_slice( (array) $product->get_children(), 0, 24 );
			foreach ( $children as $var_id ) {
				$var_desc = (string) get_post_meta( $var_id, '_variation_description', true );
				if ( '' !== $var_desc ) {
					$variation_text_chunks[] = $var_desc;
				}
				if ( $has_numeric_codes ) {
					$var_sku = (string) get_post_meta( $var_id, '_sku', true );
					if ( '' !== $var_sku ) {
						$variation_text_chunks[] = str_replace( array( '-', '_' ), ' ', $var_sku );
					}
					$thumb_id = (int) get_post_thumbnail_id( $var_id );
					if ( $thumb_id > 0 ) {
						$alt  = (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
						$file = (string) get_post_meta( $thumb_id, '_wp_attached_file', true );
						$att  = get_post( $thumb_id );
						if ( '' !== $alt ) {
							$variation_text_chunks[] = $alt;
						}
						if ( $att && ! empty( $att->post_title ) ) {
							$variation_text_chunks[] = str_replace( array( '-', '_' ), ' ', $att->post_title );
						}
						if ( '' !== $file ) {
							$variation_text_chunks[] = str_replace( array( '-', '_', '/', '.webp', '.jpg', '.png', '.jpeg' ), ' ', basename( $file ) );
						}
						// Pixel-level Dominant Jewelry Color Detection when variation uses numeric codes ('1','2','3')!
						$img_color = $this->detect_color_from_attachment_id( $thumb_id );
						if ( $img_color ) {
							$add_record( 'color', 'color', 'Farbe', $img_color['slug'], $img_color['slug'], $img_color['hex'] );
						}
					}
				}
			}
		}

		/* ------------------------------------------------------------------
		 * PHASE 3: Smart Description, Short Description & Title Spec Extraction!
		 *          Automatically extracts missing features from HTML tables,
		 *          Key:Value bullets, AND multilingual semantic keywords!
		 * ------------------------------------------------------------------ */
		$title_text = (string) $product->get_name();
		$short_html = (string) $product->get_short_description();
		$full_html  = (string) $product->get_description();

		// 3A. Parse Structured HTML Tables & Bullet Key:Value Lines in Descriptions (ONLY for Curated Shopper Facets!)
		$structured_pairs = $this->extract_structured_key_values( $short_html . "\n" . $full_html );
		foreach ( $structured_pairs as $pair ) {
			$c_facet = $this->normalize_facet_key( $pair['key'], $pair['key'] );
			if ( '' === $c_facet ) {
				continue;
			}
			// Split comma/slash separated values in structured table cells (e.g. "Goldfarben, Silberfarben")
			$sub_vals = preg_split( '/[,،\/|]+/u', $pair['value'] );
			foreach ( $sub_vals as $sv ) {
				$sv = trim( $sv );
				if ( '' === $sv || mb_strlen( $sv, 'UTF-8' ) > 42 ) {
					continue;
				}
				if ( preg_match( '/^0*\d{1,2}$/', $sv ) && 'ring_size' !== $c_facet ) {
					continue;
				}
				// Reject multi-dimension strings like "22 x 15 x 8 cm" or micro-mm specs
				if ( preg_match( '/\d+\s*[x×*]\s*\d+/iu', $sv ) || preg_match( '/\b\d+(?:[.,]\d+)?\s*mm\b/iu', $sv ) ) {
					continue;
				}
				$norm = $this->normalize_term_value( $c_facet, $sv, null );
				if ( '' === $norm['facet_key'] || '' === $norm['slug'] ) {
					continue;
				}
				$add_record(
					$norm['facet_key'],
					$norm['facet_type'] ? $norm['facet_type'] : $this->infer_facet_display_type( $norm['facet_key'] ),
					$pair['key'],
					$norm['slug'],
					$norm['label'],
					$norm['hex']
				);
			}
		}

		// 3B. Scan Combined Plain Text (Title + Short Desc + Full Desc + Variation Clues) with Semantic Rules
		$combined_plain = wp_strip_all_tags(
			$title_text . ' | ' . $short_html . ' | ' . $full_html . ' | ' . implode( ' | ', $variation_text_chunks )
		);
		$combined_plain = html_entity_decode( $combined_plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		$semantic_hits = $this->extract_semantic_specs_from_text( $combined_plain );
		foreach ( $semantic_hits as $hit ) {
			$add_record(
				$hit['facet_key'],
				$hit['facet_type'],
				$hit['facet_key'],
				$hit['slug'],
				$hit['label'],
				$hit['hex']
			);
		}

		/* ------------------------------------------------------------------
		 * PHASE 4: Persist Unified Smart Specs to `{prefix}aurashop_smart_index`
		 * ------------------------------------------------------------------ */
		global $wpdb;
		$table = $this->get_table_name();

		// Delete old rows for this product
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'product_id' => (int) $product_id ), array( '%d' ) );

		if ( ! empty( $records ) ) {
			$placeholders = array();
			$values       = array();
			foreach ( $records as $r ) {
				$placeholders[] = '(%d, %s, %s, %s, %s, %s, %s)';
				$values[]       = $r['product_id'];
				$values[]       = $r['facet_key'];
				$values[]       = $r['facet_type'];
				$values[]       = $r['facet_label_orig'];
				$values[]       = $r['term_slug'];
				$values[]       = $r['term_label_orig'];
				$values[]       = $r['color_hex'];
			}
			$sql = "INSERT IGNORE INTO {$table} (product_id, facet_key, facet_type, facet_label_orig, term_slug, term_label_orig, color_hex) VALUES " . implode( ', ', $placeholders );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( $sql, $values ) );
		}

		update_post_meta( $product_id, '_aurashop_idx_ver', self::INDEX_VERSION );
	}

	/**
	 * Normalize any messy attribute slug or label (e.g. 'pa_l_farben', 'FARBEN', 'رنگ بدنه')
	 * into a clean Canonical Facet Key so duplicate attributes merge automatically!
	 *
	 * @param string $raw_slug  Attribute slug or key.
	 * @param string $raw_label Human label.
	 * @return string Canonical facet key.
	 */
	public function normalize_facet_key( $raw_slug, $raw_label = '' ) {
		$clean_slug  = mb_strtolower( urldecode( (string) $raw_slug ), 'UTF-8' );
		$clean_label = mb_strtolower( trim( (string) $raw_label ), 'UTF-8' );

		// Strip prefixes like pa_, l_, attr_, wc_ and trailing -2, _1
		$clean_slug  = preg_replace( '/^(?:pa_|l_|attr_|wc_)+/u', '', $clean_slug );
		$clean_slug  = preg_replace( '/[-_]\d+$/u', '', $clean_slug );
		$clean_label = preg_replace( '/^(?:l_|pa_|attr_)+/u', '', $clean_label );

		$probe = $clean_slug . ' ' . $clean_label;

		// Hard blocklist of technical dimensions, heights, weights, and marketing prose across DE/FR/EN/IT/ES/NL/FA!
		$blocked_noise = array(
			'höhe', 'hohe', 'height', 'hauteur', 'altezza', 'altura', 'hoogte', 'ارتفاع', 'بلندی',
			'breite', 'width', 'largeur', 'larghezza', 'ancho', 'breedte', 'عرض', 'پهنا',
			'tiefe', 'depth', 'profondeur', 'profondità', 'profundidad', 'diepte', 'عمق',
			'stärke', 'staerke', 'dicke', 'thickness', 'épaisseur', 'epaisseur', 'spessore', 'grosor', 'dikte', 'ضخامت',
			'maße', 'masse', 'abmessung', 'ابعاد', 'dimension', 'extension', 'verlängerung',
			'durchmesser', 'diameter', 'diamètre', 'diametro', 'قطر',
			'gewicht', 'weight', 'poids', 'peso', 'وزن', 'nombre de pierres', 'anzahl',
			'verschluss', 'fermoir', 'chiusura', 'cierre', 'sluiting',
			'lieferumfang', 'versand', 'lieferzeit', 'livraison', 'spedizione', 'envío', 'verzending', 'hinweis',
			'pflege', 'garantie', 'artikelnummer', 'sku', 'ugs', 'ean', 'gtin', 'preis', 'prix', 'prezzo', 'precio',
			'oberfläche', 'oberflaeche', 'beschichtung', 'finition', 'nom du modèle', 'modellname',
		);

		foreach ( $blocked_noise as $bn ) {
			if ( mb_strpos( $probe, $bn, 0, 'UTF-8' ) !== false ) {
				return '';
			}
		}

		$synonyms = array(
			'color'            => array( 'farbe', 'farben', 'couleur', 'couleurs', 'color', 'colour', 'colore', 'colori', 'kleur', 'kleuren', 'kolor', 'cor', 'gehäusefarbe', 'armbandfarbe', 'zifferblattfarbe', 'رنگ', 'لون', 'renk' ),
			'material'         => array( 'material', 'matériau', 'materiau', 'matière', 'matiere', 'materiale', 'materiaal', 'materiał', 'werkstoff', 'bandmaterial', 'gehäusematerial', 'جنس', 'متریال', 'خامة', 'materyal' ),
			'purity'           => array( 'feingehalt', 'legierung', 'karat', 'carat', 'carats', 'titrage', 'titolo', 'quilates', 'karaat', 'reinheit', 'عیار', 'purity', 'ayar' ),
			'style'            => array( 'kettenart', 'kettenstil', 'schmuckart', 'type de boucles', 'maille', 'مدل زنجیر', 'سبک' ),
			'stone'            => array( 'stein', 'steine', 'steinbesatz', 'besatzart', 'beastzart', 'besatz', 'edelstein', 'sertissage', 'pierre', 'pierres', 'pietra', 'piedra', 'edelsteen', 'نگین', 'سنگ', 'stone', 'gemstone', 'taş' ),
			'motif'            => array( 'motiv', 'motif', 'motivo', 'motief', 'symbol', 'symbole', 'طرح', 'نماد' ),
			'ring_size'        => array( 'ringgröße', 'ringgroesse', 'ringweite', 'ringsize', 'ring-size', 'taille de bague', 'tour de doigt', 'misura anello', 'talla de anillo', 'ringmaat', 'سایز حلقه', 'سایز انگشتر' ),
			'length'           => array( 'kettenlänge', 'armbandlänge', 'halskettenlänge', 'longueur', 'lunghezza', 'longitud', 'lengte', 'طول زنجیر', 'طول دستبند', 'chain length' ),
			'water_resistance' => array( 'wasserdicht', 'wasserdichtigkeit', 'étanchéité', 'etancheite', 'étanche', 'impermeabilità', 'resistencia al agua', 'waterdicht', 'atm', 'مقاومت در برابر آب', 'ضد آب', 'ضدآب', 'water' ),
			// Grocery & Supermarket
			'diet'             => array( 'ernährung', 'ernahrung', 'diet', 'dietary', 'régime', 'regime', 'dieta', 'bio', 'organic', 'vegan', 'gluten', 'halal', 'رژیم', 'تغذیه', 'ارگانیک', 'حلال', 'beslenme' ),
			'pack_weight'      => array( 'packungsgröße', 'inhalt', 'netto', 'net weight', 'pack size', 'portion', 'poids net', 'contenance alimentaire', 'بسته‌بندی', 'بسته بندی', 'مقدار', 'وزن بسته', 'grammage' ),
			'origin'           => array( 'herkunft', 'ursprung', 'origin', 'country', 'origine', 'provenance', 'provenienza', 'مبدا', 'مبدأ', 'کشور سازنده', 'menşei' ),
			// Restaurant & Cafe
			'spice_level'      => array( 'schärfe', 'schaerfe', 'schärfegrad', 'spice', 'spicy', 'spiciness', 'heat level', 'piquant', 'piccante', 'picante', 'تندی', 'فلفل', 'acılık' ),
			'course'           => array( 'gang', 'menü', 'gericht', 'course', 'meal type', 'plat', 'portata', 'وعده', 'نوع غذا', 'پیش غذا', 'منو' ),
			// Perfume & Fragrance
			'concentration'    => array( 'konzentration', 'concentration', 'dufttyp', 'parfumtyp', 'type de parfum', 'intensité', 'غلظت', 'نوع عطر', 'konsantrasyon' ),
			'olfactive'        => array( 'duftfamilie', 'duftrichtung', 'olfactive', 'fragrance family', 'scent family', 'famille olfactive', 'طبع عطر', 'گروه بویایی', 'خانواده بویایی', 'رایحه', 'koku ailesi' ),
			'notes'            => array( 'duftnote', 'duftnoten', 'kopfnote', 'herznote', 'basisnote', 'note', 'notes', 'fragrance notes', 'top notes', 'heart notes', 'base notes', 'نت بویایی', 'نت آغازین', 'نت میانی', 'نت پایانی', 'اسانس' ),
			'volume'           => array( 'flakon', 'volumen', 'volume', 'bottle size', 'ml', 'fl oz', 'حجم', 'میلی لیتر', 'میلی‌لیتر', 'hacim' ),
			// Lighters, Vape & Pods
			'nicotine'         => array( 'nicotine', 'nikotin', 'nic salt', 'salt nic', 'نیکوتین', 'سالت', 'میزان نیکوتین' ),
			'battery_mah'      => array( 'battery', 'mah', 'akku', 'batterie', 'ظرفیت باتری', 'باتری', 'میلی آمپر', 'میلی‌آمپر' ),
			'resistance'       => array( 'resistance', 'ohm', 'coil', 'widerstand', 'résistance', 'مقاومت', 'کویل', 'اهم' ),
			'puff_count'       => array( 'puff', 'puffs', 'züge', 'bouffées', 'پاف', 'تعداد پاف', 'تعداد کام' ),
			'flame_type'       => array( 'flame', 'ignition', 'flamme', 'zündung', 'fuel', 'نوع شعله', 'سوخت فندک', 'شعله' ),
			'eliquid_ratio'    => array( 'vg/pg', 'vg pg', 'ratio', 'نسبت وی جی', 'جویس' ),
			// Shared
			'gender'           => array( 'zielgruppe', 'geschlecht', 'genre', 'sexe', 'genere', 'género', 'doelgroep', 'مناسب برای', 'جنسیت', 'gender' ),
			'size'             => array( 'größe', 'groesse', 'size', 'taille', 'taglia', 'talla', 'maat', 'variante', 'سایز', 'beden' ),
		);

		foreach ( $synonyms as $canonical => $words ) {
			foreach ( $words as $w ) {
				if ( mb_strpos( $probe, $w, 0, 'UTF-8' ) !== false ) {
					return $canonical;
				}
			}
		}

		// Never generate random uncurated 'spec_*' facets from arbitrary marketing sentences!
		return '';
	}

	/**
	 * Infer best UI display type for a canonical facet.
	 *
	 * @param string $facet_key Canonical facet key.
	 * @return string 'color' | 'button' | 'checkbox'
	 */
	public function infer_facet_display_type( $facet_key ) {
		if ( 'color' === $facet_key ) {
			return 'color';
		}
		if ( in_array( $facet_key, array( 'ring_size', 'length', 'size', 'water_resistance', 'purity', 'volume', 'concentration', 'pack_weight', 'spice_level', 'nicotine', 'resistance', 'battery_mah', 'puff_count', 'eliquid_ratio' ), true ) ) {
			return 'button';
		}
		return 'checkbox';
	}

	/**
	 * Normalize a raw term value into canonical slug + hex when recognized, or clean custom slug/label.
	 *
	 * @param string       $facet_key Canonical facet key.
	 * @param string       $raw_val   Raw value text.
	 * @param WP_Term|null $term_obj  Optional WP_Term object for meta lookup.
	 * @return array{facet_key:string, facet_type:string, slug:string, label:string, hex:string}
	 */
	private function normalize_term_value( $facet_key, $raw_val, $term_obj = null ) {
		$i18n  = AuraShop_I18n::instance();
		$clean = trim( (string) $raw_val );
		$lower = mb_strtolower( $clean, 'UTF-8' );

		// Reject table-header / placeholder / marketing prose values across DE/FR/EN/IT/ES/NL/FA
		$junk_vals = array(
			'beschreibung', 'description', 'wert', 'value', 'valeur', 'valore', 'valor', 'waarde',
			'caractéristique', 'caracteristique', 'eigenschaft', 'feature', 'specifica', 'details',
			'mode', 'modisch', 'élégant', 'elegant', 'klassisch', 'classique', 'ja', 'nein', 'oui', 'non', 'yes', 'no', 'keine', 'aucun', 'ohne', 'sans',
		);
		if ( in_array( $lower, $junk_vals, true ) ) {
			return array( 'facet_key' => '', 'facet_type' => '', 'slug' => '', 'label' => '', 'hex' => '' );
		}

		// If value looks like "45 cm" or "42+3 cm" inside a generic 'size' attribute, route to 'length'
		if ( in_array( $facet_key, array( 'size', 'spec_other' ), true ) && preg_match( '/^\d+(?:\s*\+\s*\d+)?\s*cm$/iu', $clean ) ) {
			$facet_key = 'length';
		}

		// Canonical Color Matching
		if ( 'color' === $facet_key ) {
			$color_hit = $this->match_canonical_color( $lower );
			if ( $color_hit ) {
				return array(
					'facet_key'  => 'color',
					'facet_type' => 'color',
					'slug'       => $color_hit['slug'],
					'label'      => $clean,
					'hex'        => $color_hit['hex'],
				);
			}
			$hex = $term_obj ? $i18n->resolve_term_color( $term_obj, true ) : $i18n->match_text_to_color_hex( $clean );
			return array(
				'facet_key'  => 'color',
				'facet_type' => '' !== $hex ? 'color' : 'checkbox',
				'slug'       => sanitize_title( $clean ),
				'label'      => $clean,
				'hex'        => $hex,
			);
		}

		// Check if value matches one of our semantic canonical specs (e.g. "Edelstahl" -> 'stainless_steel')
		$sem = $this->extract_semantic_specs_from_text( $clean );
		foreach ( $sem as $hit ) {
			if ( $hit['facet_key'] === $facet_key ) {
				return array(
					'facet_key'  => $hit['facet_key'],
					'facet_type' => $hit['facet_type'],
					'slug'       => $hit['slug'],
					'label'      => $hit['label'],
					'hex'        => $hit['hex'],
				);
			}
		}

		return array(
			'facet_key'  => $facet_key,
			'facet_type' => $this->infer_facet_display_type( $facet_key ),
			'slug'       => sanitize_title( $clean ),
			'label'      => $clean,
			'hex'        => '',
		);
	}

	/**
	 * Match a color phrase to a canonical color slug & hex (ordered carefully: rosegold BEFORE gold!).
	 *
	 * @param string $lower Lowercase text.
	 * @return array{slug:string, hex:string}|null
	 */
	private function match_canonical_color( $lower ) {
		$rules = array(
			'bicolor'     => array( 'hex' => '#c9b47c', 'words' => array( 'bicolore', 'bicolor', 'mehrfarbig', 'zweifarbig', 'two-tone', 'gelb- und weißgold', 'or jaune & or blanc', 'or jaune et or blanc', 'دورنگ', 'دو رنگ' ) ),
			'rosegold'    => array( 'hex' => '#d89b88', 'words' => array( 'roségold', 'rosegold', 'rose gold', 'rosévergoldet', 'rosevergoldet', 'rotgold', 'plaqué or rose', 'or rose', 'oro rosa', 'ouro rosa', 'roségoud', 'رزگلد', 'رز گلد' ) ),
			'gold'        => array( 'hex' => '#d4af37', 'words' => array( 'goldfarben', 'goldfarbig', 'gelbgold', 'echtgold', 'vergoldet', 'goldplattiert', 'gold-tone', 'or jaune', 'plaqué or', 'doré', 'dorée', 'dorado', 'dourado', 'goudkleurig', 'oro giallo', 'طلایی', 'gold', 'goud' ) ),
			'silver'      => array( 'hex' => '#c8ccd0', 'words' => array( 'silberfarben', 'silberfarbig', 'weißgold', 'weissgold', 'rhodiniert', 'or blanc', 'argenté', 'argentée', 'rhodié', 'rhodiné', 'argento', 'oro bianco', 'plateado', 'prateado', 'zilverkleurig', 'نقره‌ای', 'نقره ای', 'سیلور', 'silber', 'silver', 'argent', 'zilver' ) ),
			'pearl_white' => array( 'hex' => '#f4efe6', 'words' => array( 'perlmutt', 'mother of pearl', 'nacre', 'nacré', 'madreperla', 'nácar', 'parelmoer', 'صدفی' ) ),
			'champagne'   => array( 'hex' => '#e5d3b3', 'words' => array( 'champagner', 'champagne', 'champán', 'شامپاینی' ) ),
			'black'       => array( 'hex' => '#18181b', 'words' => array( 'schwarz', 'noir', 'noire', 'nero', 'negro', 'zwart', 'preto', 'czarny', 'مشکی', 'سیاه', 'black' ) ),
			'white'       => array( 'hex' => '#ffffff', 'words' => array( 'weiß', 'weiss', 'blanc', 'blanche', 'bianco', 'blanco', 'wit', 'branco', 'سفید', 'white' ) ),
			'red'         => array( 'hex' => '#dc2626', 'words' => array( 'weinrot', 'bordeaux', 'rubinrot', 'rouge', 'rosso', 'rojo', 'rood', 'vermelho', 'قرمز', 'یاقوتی', 'زرشکی', 'roter', 'rote', 'rot', 'red' ) ),
			'navy'        => array( 'hex' => '#1e3a5f', 'words' => array( 'dunkelblau', 'marineblau', 'bleu marine', 'azul marino', 'blu scuro', 'donkerblauw', 'سرمه‌ای', 'سرمه ای', 'نفتی', 'navy' ) ),
			'turquoise'   => array( 'hex' => '#06b6d4', 'words' => array( 'türkis', 'tuerkis', 'turquoise', 'turchese', 'turquesa', 'turkoois', 'فیروزه‌ای', 'فیروزه ای' ) ),
			'blue'        => array( 'hex' => '#2563eb', 'words' => array( 'hellblau', 'bleu', 'bleue', 'blu', 'azul', 'blauw', 'آبی', 'blau', 'blue' ) ),
			'green'       => array( 'hex' => '#16a34a', 'words' => array( 'smaragdgrün', 'dunkelgrün', 'vert', 'verte', 'verde', 'groen', 'سبز', 'زمردی', 'زیتونی', 'grün', 'gruen', 'green' ) ),
			'pink'        => array( 'hex' => '#f472b6', 'words' => array( 'altrosa', 'صورتی', 'سرخابی', 'rosa', 'rose', 'roze', 'pink' ) ),
			'purple'      => array( 'hex' => '#7c3aed', 'words' => array( 'violett', 'violet', 'violette', 'viola', 'violeta', 'paars', 'roxo', 'بنفش', 'یاسی', 'lila', 'purple' ) ),
			'grey'        => array( 'hex' => '#71717a', 'words' => array( 'anthrazit', 'anthracite', 'gris', 'grise', 'grigio', 'grijs', 'cinzento', 'خاکستری', 'طوسی', 'نوک مدادی', 'grau', 'grey', 'gray' ) ),
			'brown'       => array( 'hex' => '#6f4e37', 'words' => array( 'dunkelbraun', 'marron', 'brun', 'marrone', 'marrón', 'bruin', 'castanho', 'قهوه‌ای', 'قهوه ای', 'عسلی', 'نسکافه‌ای', 'braun', 'brown' ) ),
			'beige'       => array( 'hex' => '#dfd3be', 'words' => array( 'creme', 'crème', 'بژ', 'کرم', 'beige', 'bege' ) ),
			'bronze'      => array( 'hex' => '#a97142', 'words' => array( 'kupfer', 'cuivré', 'cuivre', 'bronce', 'bronzo', 'brons', 'برنزی', 'مسی', 'bronze', 'copper' ) ),
		);

		foreach ( $rules as $slug => $cfg ) {
			foreach ( $cfg['words'] as $w ) {
				// Use letter boundary check for short Latin words like 'rot', 'gold', 'or', 'rose'
				if ( preg_match( '/^[a-zàâäéèêëîïôöùûüçß-]+$/u', $w ) && mb_strlen( $w, 'UTF-8' ) <= 6 ) {
					if ( preg_match( '/(?<![a-zàâäéèêëîïôöùûüçß])' . preg_quote( $w, '/' ) . '(?![a-zàâäéèêëîïôöùûüçß])/u', $lower ) ) {
						return array( 'slug' => $slug, 'hex' => $cfg['hex'] );
					}
				} elseif ( mb_strpos( $lower, $w, 0, 'UTF-8' ) !== false ) {
					return array( 'slug' => $slug, 'hex' => $cfg['hex'] );
				}
			}
		}

		return null;
	}

	/**
	 * Extract Structured Key:Value pairs from HTML Tables (`<tr><th>Key</th><td>Val</td></tr>`)
	 * and Bullet Lists / Spec Lines (`Material: Edelstahl`, `Matériau : Or 333`) in Product Descriptions!
	 *
	 * @param string $html Raw HTML description.
	 * @return array<int, array{key:string, value:string}>
	 */
	private function extract_structured_key_values( $html ) {
		if ( '' === trim( $html ) ) {
			return array();
		}

		$pairs       = array();
		$ignore_keys = array(
			'hinweis', 'achtung', 'lieferumfang', 'versand', 'beschreibung', 'marke', 'artikelnummer', 'sku', 'ugs', 'ean', 'preis', 'gewicht',
			'caractéristique', 'caracteristique', 'livraison', 'marque', 'prix', 'poids', 'fermoir', 'nom du modèle',
			'توجه', 'نکته', 'توضیحات', 'ارسال', 'گارانتی', 'کد محصول', 'کد کالا', 'قیمت', 'note', 'shipping', 'delivery', 'description', 'brand',
		);

		// 1. Parse HTML <tr><td>Key</td><td>Value</td></tr>
		if ( stripos( $html, '<tr' ) !== false ) {
			if ( preg_match_all( '/<tr[^>]*>\s*<(?:th|td)[^>]*>(.*?)<\/(?:th|td)>\s*<(?:td|th)[^>]*>(.*?)<\/(?:td|th)>\s*<\/tr>/isu', $html, $tr_matches, PREG_SET_ORDER ) ) {
				foreach ( $tr_matches as $m ) {
					$k = trim( wp_strip_all_tags( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ), " \t\n\r\0\x0B:-–•" );
					$v = trim( wp_strip_all_tags( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) ) );
					if ( $this->is_valid_kv_pair( $k, $v, $ignore_keys ) ) {
						$pairs[] = array( 'key' => $k, 'value' => $v );
					}
				}
			}
		}

		// 2. Parse line-based / <li> Key: Value specs
		$line_text = preg_replace( '/<\/?(?:li|p|br|div|tr|h[1-6])[^>]*>/iu', "\n", $html );
		$line_text = wp_strip_all_tags( html_entity_decode( $line_text, ENT_QUOTES, 'UTF-8' ) );
		$lines     = explode( "\n", $line_text );

		foreach ( $lines as $line ) {
			$line = trim( $line, " \t\r•*-–·✦✓✔" );
			if ( '' === $line || mb_strlen( $line, 'UTF-8' ) > 95 ) {
				continue;
			}
			if ( preg_match( '/^([^:：]{2,32})\s*[:：]\s*(.{1,55})$/u', $line, $lm ) ) {
				$k = trim( $lm[1] );
				$v = trim( $lm[2], ' .;,' );
				if ( $this->is_valid_kv_pair( $k, $v, $ignore_keys ) ) {
					$pairs[] = array( 'key' => $k, 'value' => $v );
				}
			}
		}

		return $pairs;
	}

	/**
	 * Validate that an extracted Key:Value line is a genuine product attribute, not prose or URLs.
	 *
	 * @param string   $key         Extracted key.
	 * @param string   $val         Extracted value.
	 * @param string[] $ignore_keys Blacklisted non-filter keys.
	 * @return bool
	 */
	private function is_valid_kv_pair( $key, $val, $ignore_keys ) {
		if ( '' === $key || '' === $val ) {
			return false;
		}
		if ( mb_strlen( $key, 'UTF-8' ) < 2 || mb_strlen( $key, 'UTF-8' ) > 32 ) {
			return false;
		}
		if ( mb_strlen( $val, 'UTF-8' ) < 1 || mb_strlen( $val, 'UTF-8' ) > 52 ) {
			return false;
		}
		if ( strpos( $key, 'http' ) !== false || strpos( $val, 'http' ) !== false ) {
			return false;
		}
		// Reject keys with > 4 words (likely prose sentences with a colon)
		if ( count( preg_split( '/\s+/u', $key ) ) > 4 ) {
			return false;
		}
		$k_low = mb_strtolower( $key, 'UTF-8' );
		foreach ( $ignore_keys as $ig ) {
			if ( mb_strpos( $k_low, $ig, 0, 'UTF-8' ) !== false ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Scan Free-Text (Title + Short Desc + Full Desc + Variation Metadata) using Multilingual
	 * Semantic Rules (DE / FA / EN) to extract Colors, Materials, Purity, Stones, Finishes,
	 * Ring Sizes, Chain Lengths, Water Resistance, and Target Gender!
	 *
	 * @param string $text Combined plain text.
	 * @return array
	 */
	public function extract_semantic_specs_from_text( $text ) {
		if ( '' === trim( $text ) ) {
			return array();
		}

		$hits  = array();
		$lower = mb_strtolower( $text, 'UTF-8' );

		// 1. COLORS (masking rosegold before checking gold/pink so 'or rose' / 'rosévergoldet' doesn't false-trigger 'gold' or 'pink'!)
		$color_scan_text = $lower;
		$rosegold_words  = array( 'rosévergoldet', 'rosevergoldet', 'plaqué or rose', 'roségold', 'rosegold', 'rose gold', 'or rose', 'oro rosa', 'ouro rosa', 'roségoud', 'رزگلد', 'رز گلد' );
		$found_rosegold  = false;
		foreach ( $rosegold_words as $rw ) {
			if ( mb_strpos( $color_scan_text, $rw, 0, 'UTF-8' ) !== false ) {
				$found_rosegold  = true;
				$color_scan_text = str_replace( $rw, ' ', $color_scan_text );
			}
		}
		if ( $found_rosegold ) {
			$hits[] = array( 'facet_key' => 'color', 'facet_type' => 'color', 'slug' => 'rosegold', 'label' => 'Roségold', 'hex' => '#d89b88' );
		}

		$color_patterns = array(
			'bicolor'     => array( 'hex' => '#c9b47c', 'regex' => '/\b(?:bicolore|bicolor|mehrfarbig|zweifarbig|two-tone)\b|دورنگ|دو\s*رنگ/u' ),
			'gold'        => array( 'hex' => '#d4af37', 'regex' => '/\b(?:goldfarben|goldfarbig|gelbgold|vergoldet|echtgold|gold-tone|or\s+jaune|plaqué\s+or|doré|dorée|dorés|dorées|oro\s+giallo|dorado|goudkleurig)\b|طلایی/u' ),
			'silver'      => array( 'hex' => '#c8ccd0', 'regex' => '/\b(?:silberfarben|silberfarbig|echtsilber|sterlingsilber|weißgold|weissgold|or\s+blanc|argenté|argentée|argent\s+925|oro\s+bianco|plateado|zilverkleurig)\b|(?<![a-zàâäéèêëîïôöùûüçß])(?:silber|argento|zilver)(?![a-zàâäéèêëîïôöùûüçß])|نقره‌ای|نقره\s*ای|سیلور/u' ),
			'pearl_white' => array( 'hex' => '#f4efe6', 'regex' => '/\b(?:perlmutt|nacre|nacré|madreperla|nácar|parelmoer)\b|mother\s+of\s+pearl|صدفی/u' ),
			'black'       => array( 'hex' => '#18181b', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:schwarz|schwarzes|schwarzem|noir|noire|nero|negro|zwart|black)(?![a-zàâäéèêëîïôöùûüçß])|مشکی|سیاه/u' ),
			'white'       => array( 'hex' => '#ffffff', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:weiß|weiss|blanc|blanche|bianco|blanco|wit|white)(?![a-zàâäéèêëîïôöùûüçß])(?!\s*,?\s*\d)/u' ),
			'red'         => array( 'hex' => '#dc2626', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:rot|rote|roter|roten|weinrot|rubinrot|bordeaux|rouge|rouges|rosso|rojo|rood|red)(?![a-zàâäéèêëîïôöùûüçß])|قرمز|یاقوتی|زرشکی/u' ),
			'navy'        => array( 'hex' => '#1e3a5f', 'regex' => '/\b(?:dunkelblau|marineblau|bleu\s+marine|azul\s+marino|donkerblauw|navy)\b|سرمه‌ای|سرمه\s*ای/u' ),
			'turquoise'   => array( 'hex' => '#06b6d4', 'regex' => '/\b(?:türkis|tuerkis|turquoise|turchese|turquesa|turkoois)\b|فیروزه‌ای|فیروزه\s*ای/u' ),
			'blue'        => array( 'hex' => '#2563eb', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:blau|blaue|blauer|blauen|hellblau|bleu|bleue|bleus|bleues|blu|azul|blauw|blue)(?![a-zàâäéèêëîïôöùûüçß])|(?<!سر)آبی/u' ),
			'green'       => array( 'hex' => '#16a34a', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:grün|gruen|grüne|smaragdgrün|vert|verte|verts|vertes|verde|groen|green)(?![a-zàâäéèêëîïôöùûüçß])|سبز|زمردی/u' ),
			'pink'        => array( 'hex' => '#f472b6', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:rosa|pink|altrosa|roze)(?![a-zàâäéèêëîïôöùûüçß])|صورتی|سرخابی/u' ),
			'purple'      => array( 'hex' => '#7c3aed', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:lila|violett|violet|violette|viola|violeta|paars|purple)(?![a-zàâäéèêëîïôöùûüçß])|بنفش|یاسی/u' ),
			'grey'        => array( 'hex' => '#71717a', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:grau|graue|anthrazit|anthracite|gris|grise|grigio|grijs|grey|gray)(?![a-zàâäéèêëîïôöùûüçß])|خاکستری|طوسی/u' ),
			'brown'       => array( 'hex' => '#6f4e37', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:braun|braune|dunkelbraun|marron|brun|marrone|marrón|bruin|brown)(?![a-zàâäéèêëîïôöùûüçß])|قهوه‌ای|قهوه\s*ای|عسلی/u' ),
			'beige'       => array( 'hex' => '#dfd3be', 'regex' => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:beige|cremefarben)(?![a-zàâäéèêëîïôöùûüçß])|بژ/u' ),
			'champagne'   => array( 'hex' => '#e5d3b3', 'regex' => '/\b(?:champagner|champagne|champán)\b|شامپاینی/u' ),
			'bronze'      => array( 'hex' => '#a97142', 'regex' => '/\b(?:bronze|kupfer|cuivré|bronce|bronzo|copper)\b|برنزی|مسی/u' ),
		);

		foreach ( $color_patterns as $slug => $cfg ) {
			if ( preg_match( $cfg['regex'], $color_scan_text ) ) {
				$hits[] = array( 'facet_key' => 'color', 'facet_type' => 'color', 'slug' => $slug, 'label' => $slug, 'hex' => $cfg['hex'] );
			}
		}

		// 2. MATERIALS (DE / FR / EN / IT / ES / NL / FA)
		$material_patterns = array(
			'stainless_steel' => '/edelstahl|acier\s+inoxydable|stainless\s+steel|acciaio\s+inox|acero\s+inoxidable|edelstaal|استیل/u',
			'sterling_silver' => '/\b925(?:\s*\/-|\s*er)?\s*(?:echt\s*)?silber\b|echtsilber|sterlingsilber|argent\s+(?:véritable|sterling|925)|sterling\s+silver|argento\s+925|plata\s+(?:de\s+ley|925)|925\s+zilver|نقره\s*(?:استرلینگ|۹۲۵|925|اصل)/u',
			'solid_gold'      => '/echtgold|\b(?:gold|or|oro|ouro|goud)\s*(?:jaune\s*|blanc\s*|rose\s*)?(?:333|375|585|750)\b|\b(?:333|375|585|750)(?:\s*\/-|\s*er)?\s*(?:gold|gelbgold|weißgold)\b|or\s+véritable|solid\s+gold|طلای\s*(?:۱۸|18|اصل)/u',
			'genuine_leather' => '/echtleder|lederband|lederarmband|(?<![a-zàâäéèêëîïôöùûüçß])(?:leder|cuir)(?![a-zàâäéèêëîïôöùûüçß])|cuir\s+véritable|vera\s+pelle|cuero\s+genuino|echt\s+leer|genuine\s+leather|چرم\s*طبیعی|بند\s*چرم/u',
			'natural_wood'    => '/holzuhr|naturholz|(?<![a-zàâäéèêëîïôöùûüçß])(?:holz|bois)(?![a-zàâäéèêëîïôöùûüçß])|legno\s+naturale|madera\s+natural|natuurhout|natural\s+wood|چوب\s*طبیعی|ساعت\s*چوبی/u',
			'titanium'        => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:titan|titane|titanio|titanium)(?![a-zàâäéèêëîïôöùûüçß])|تیتانیوم/u',
			'ceramic'         => '/keramik|céramique|ceramica|cerámica|keramiek|ceramic|سرامیک/u',
			'silicone'        => '/silikon|silicone|silicona|siliconen|سیلیکون/u',
			'brass'           => '/messing|laiton|ottone|latón|(?<![a-z])brass(?![a-z])|آلیاژ\s*برنج/u',
		);

		foreach ( $material_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'material', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		// 3. METAL PURITY (Feingehalt / Titrage / عیار)
		$purity_patterns = array(
			'925_silver' => '/\b925(?:\s*\/-|\s*er|\s*silber|\s*rhodiniert|\s*rhodié|\s*rhodiné)\b|\bargent\s*(?:sterling\s*|véritable\s*)?925\b|عیار\s*(?:۹۲۵|925)|نقره\s*(?:۹۲۵|925)/u',
			'333_gold'   => '/\b333(?:\s*\/-|\s*er)?\b.*\b(?:gold|or|oro)\b|\b(?:gold|or|oro|goud)\s*(?:jaune\s*|blanc\s*|rose\s*)?333\b|\b8\s*(?:karat|carats?|kt|qt)\b/u',
			'375_gold'   => '/\b375(?:\s*\/-|\s*er)?\b.*\b(?:gold|or|oro)\b|\b(?:gold|or|oro|goud)\s*(?:jaune\s*|blanc\s*|rose\s*)?375\b|\b9\s*(?:karat|carats?|kt|qt)\b/u',
			'585_gold'   => '/\b585(?:\s*\/-|\s*er)?\b.*\b(?:gold|or|oro)\b|\b(?:gold|or|oro|goud)\s*(?:jaune\s*|blanc\s*|rose\s*)?585\b|\b14\s*(?:karat|carats?|kt|qt)\b/u',
			'750_gold'   => '/\b750(?:\s*\/-|\s*er)?\b.*\b(?:gold|or|oro)\b|\b(?:gold|or|oro|goud)\s*(?:jaune\s*|blanc\s*|rose\s*)?750\b|\b18\s*(?:karat|carats?|kt|qt)\b|(?:۱۸|18)\s*عیار/u',
		);

		foreach ( $purity_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'purity', 'facet_type' => 'button', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		// 4. GEMSTONES (Steinbesatz / Pierre & Sertissage / نگین)
		$stone_patterns = array(
			'zirconia' => '/zirkonia|zirconia|zirconium|(?<![a-z])zircons?(?![a-z])|zircone|circonita|زیرکونیا|اتمی/u',
			'crystal'  => '/swarovski|strass|simili|kristallstein|cristal\s+swarovski|کریستال|سواروسکی/u',
			'pearl'    => '/süßwasserperle|suesswasserperle|(?<![a-zàâäéèêëîïôöùûüçß])(?:perle|perles|perla)(?![a-zàâäéèêëîïôöùûüçß])|freshwater\s+pearl|zoetwaterparel|مروارید/u',
			'diamond'  => '/diamant|diamante|brillant|diamond|الماس|برلیان/u',
			'onyx'     => '/(?<![a-z])(?:onyx|onice|ónix)(?![a-z])|اونیکس/u',
		);

		foreach ( $stone_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'stone', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		// 5. RING SIZES (e.g. "Gr 52", "Taille 54", "Ringgröße: 56", "سایز ۵۲")
		if ( preg_match_all( '/(?:\bgr\.?|\bringgröße|\bringgroesse|\btaille(?:\s+de\s+bague)?|\btour\s+de\s+doigt|\bmisura|\btalla|\bringmaat|سایز\s*حلقه|سایز\s*انگشتر)\s*[:.]?\s*(4[8-9]|5[0-9]|6[0-6])\b/iu', $text, $rm ) ) {
			foreach ( array_unique( $rm[1] ) as $rsz ) {
				$hits[] = array(
					'facet_key'  => 'ring_size',
					'facet_type' => 'button',
					'slug'       => 'gr-' . $rsz,
					'label'      => 'Gr. ' . $rsz,
					'hex'        => '',
				);
			}
		}

		// 6. STANDARD CHAIN / BRACELET LENGTHS ONLY (Never bag heights or random cm measurements!)
		$is_chain_or_bracelet = (bool) preg_match( '/kette|collier|chaîne|chaine|armband|bracelet|collana|bracciale|cadena|pulsera|ketting|زنجیر|گردنبند|دستبند|necklace/iu', $lower );
		if ( $is_chain_or_bracelet && preg_match_all( '/(?<!höhe:\s)(?<!breite:\s)(?<!tiefe:\s)(?<!hauteur\s)(?<!largeur\s)\b(1[6-9]|2[0-2]|38|40|42|45|50|55|60|65|70)(?:\s*\+\s*(\d{1,2}))?\s*cm\b/iu', $text, $lm, PREG_SET_ORDER ) ) {
			$std_lengths = array( 18, 20, 40, 42, 45, 50, 55, 60, 70 );
			$seen_len    = array();
			foreach ( $lm as $m_len ) {
				$base_cm = (int) $m_len[1];
				if ( ! in_array( $base_cm, $std_lengths, true ) ) {
					$total_cm = ! empty( $m_len[2] ) ? ( $base_cm + (int) $m_len[2] ) : $base_cm;
					if ( in_array( $total_cm, $std_lengths, true ) ) {
						$base_cm = $total_cm;
					} else {
						continue;
					}
				}
				if ( isset( $seen_len[ $base_cm ] ) ) {
					continue;
				}
				$seen_len[ $base_cm ] = true;
				$clean_len            = $base_cm . ' cm';
				$hits[]               = array(
					'facet_key'  => 'length',
					'facet_type' => 'button',
					'slug'       => $base_cm . '-cm',
					'label'      => $clean_len,
					'hex'        => '',
				);
			}
		}

		// 8. WATER RESISTANCE (e.g. "3 ATM", "5 ATM", "10 Bar")
		if ( preg_match_all( '/\b(3|5|10|20|30)\s*(?:atm|bar)\b/iu', $text, $wm ) ) {
			foreach ( array_unique( $wm[1] ) as $atm ) {
				$lbl    = $atm . ' ATM';
				$hits[] = array(
					'facet_key'  => 'water_resistance',
					'facet_type' => 'button',
					'slug'       => $atm . '-atm',
					'label'      => $lbl,
					'hex'        => '',
				);
			}
		}

		// 9. TARGET GENDER (Damen/Femme / Herren/Homme / Unisex / Kinder/Enfant)
		if ( preg_match( '/partnerringe|\bunisexe?\b|ست\s*زوج|اسپرت/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'gender', 'facet_type' => 'button', 'slug' => 'unisex', 'label' => 'Unisex', 'hex' => '' );
		}
		if ( preg_match( '/\bdamen(?:uhr|uhren|ring|kette|armband|schmuck|ohrringe)?\b|\bfür\s+frauen\b|\bpour\s+(?:les\s+)?femmes?\b|\b(?:sexe|genre)\s*\|?\s*femmes?\b|\bbijoux\s+pour\s+femmes?\b|\bdonna\b|\bmujer\b|\bdames\b|زنانه|دخترانه/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'gender', 'facet_type' => 'button', 'slug' => 'women', 'label' => 'Damen', 'hex' => '' );
		}
		if ( preg_match( '/\bherren(?:uhr|uhren|ring|kette|armband|schmuck|chronograph)?\b|\bkönigskette\b|\bfür\s+männer\b|\bpour\s+(?:les\s+)?hommes?\b|\b(?:sexe|genre)\s*\|?\s*hommes?\b|\buomo\b|\bhombre\b|\bheren\b|مردانه|پسرانه/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'gender', 'facet_type' => 'button', 'slug' => 'men', 'label' => 'Herren', 'hex' => '' );
		}
		if ( preg_match( '/\bkinder(?:uhr|schmuck|ohrringe|ring)?\b|\bpour\s+enfants?\b|\bbambin[io]\b|\bniños?\b|بچگانه/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'gender', 'facet_type' => 'button', 'slug' => 'kids', 'label' => 'Kinder', 'hex' => '' );
		}

		// 10. JEWELRY & CHAIN STYLES (DE / FR / EN / IT / ES / NL / FA)
		$style_patterns = array(
			'panzerkette'    => '/panzerkette|panzerarmband|maille\s+gourmette|gourmette|curb\s+chain|maglia\s+grumetta|cadena\s+barbada|pantserketting|زنجیر\s*کارتیر/u',
			'ankerkette'     => '/ankerkette|chaîne\s+ancre|chaine\s+ancre|maille\s+forçat|maille\s+ancre|anchor\s+chain|maglia\s+ancora|ankerketting|زنجیر\s*لنگر/u',
			'kordelkette'    => '/kordelkette|maille\s+corde|rope\s+chain|maglia\s+corda|koordketting|زنجیر\s*طنابی/u',
			'veneziakette'   => '/veneziakette|venezianerkette|maille\s+vénitienne|box\s+chain|maglia\s+veneziana|زنجیر\s*ونیزی/u',
			'koenigskette'   => '/königskette|koenigskette|maille\s+royale|maille\s+byzantine|byzantine\s+chain|koningsketting|زنجیر\s*سلطنتی/u',
			'schlangenkette' => '/schlangenkette|maille\s+serpent|snake\s+chain|slangenketting|زنجیر\s*ماری/u',
			'creolen'        => '/creolen|kreolen|créoles|creoles|hoop\s+earring|orecchini\s+a\s+cerchio|pendientes\s+de\s+aro|گوشواره\s*حلقه‌ای/u',
			'ohrstecker'     => '/ohrstecker|clous?\s+d[’\']oreilles|puces?\s+d[’\']oreilles|stud\s+earring|orecchini\s+a\s+lobo|oorknopjes|گوشواره\s*میخی/u',
			'ohrhaenger'     => '/ohrhänger|ohrhaenger|boucles\s+(?:d[’\']oreilles\s+)?pendantes|drop\s+earring|orecchini\s+pendenti|oorhangers|گوشواره\s*آویز/u',
			'chronograph'    => '/chronographe?|cronografo|cronógrafo|chronograaf|کرنوگراف/u',
		);
		foreach ( $style_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'style', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		// 11. MOTIFS & SYMBOLS (Herz/Cœur, Rose/Fleur, Lebensbaum/Arbre de vie, Kreuz/Croix, Unendlichkeit/Infini, Buchstabe/Lettre, Schmetterling/Papillon)
		$motif_patterns = array(
			'heart'        => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:herz(?:en|chen|form)?|cœur|coeur|cuore|corazón|hart)(?![a-zàâäéèêëîïôöùûüçß])|\bheart\b|طرح\s*قلب|قلبی/u',
			'rose_flower'  => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:blume|blüte|fleur|fiore|flor|bloem)(?![a-zàâäéèêëîïôöùûüçß])|طرح\s*گل|گل\s*رز/u',
			'tree_of_life' => '/lebensbaum|baum\s+des\s+lebens|arbre\s+de\s+vie|tree\s+of\s+life|albero\s+della\s+vita|árbol\s+de\s+la\s+vida|levensboom|درخت\s*زندگی/u',
			'cross'        => '/(?<![a-zàâäéèêëîïôöùûüçß])(?:kreuz(?:anhänger)?|croix|croce|cruz|kruis)(?![a-zàâäéèêëîïôöùûüçß])|\bcross\b|صلیب/u',
			'infinity'     => '/unendlichkeit|infini|infinito|infinity|بی‌نهایت|بینهایت/u',
			'letter'       => '/buchstabe(?:nkette|nanhänger)?|pendentif\s+lettre|initial\s+letter|حروف/u',
			'butterfly'    => '/schmetterling|papillon|farfalla|mariposa|vlinder|butterfly|پروانه/u',
		);
		foreach ( $motif_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'motif', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		// 12. GROCERY / SUPERMARKET DIETARY & PACK WEIGHT SIGNALS (DE / FR / EN / FA / AR / TR)
		$diet_patterns = array(
			'organic'     => '/\b(?:bio-?siegel|öko-?zertifiziert|certified\s+organic|organic|biologique|biologico|ecológico|biologisch|ekologiczny)\b|ارگانیک|محصول\s*سالم|عضوي/u',
			'vegan'       => '/\b(?:vegan|végan|vegano|veganistisch|wegański)\b|وگان|کاملاً\s*گیاهی/u',
			'gluten_free' => '/\b(?:glutenfrei|sans\s+gluten|gluten[- ]free|senza\s+glutine|sin\s+gluten|glutenvrij)\b|بدون\s*گلوتن|خالي\s*من\s*الغلوتين/u',
			'halal'       => '/\bhalal\b|ذبح\s*حلال|نشان\s*حلال|حلال/u',
			'sugar_free'  => '/\b(?:zuckerfrei|ohne\s+zuckerzusatz|sans\s+sucres?|sugar[- ]free|zero\s+sugar|no\s+added\s+sugar)\b|بدون\s*شکر|بدون\s*قند/u',
			'dairy_free'  => '/\b(?:laktosefrei|sans\s+lactose|dairy[- ]free|lactose[- ]free|senza\s+lattosio)\b|بدون\s*لاکتوز|بدون\s*لبنیات/u',
			'keto'        => '/\bketo(?:genic|[- ]friendly)?\b|کتوژنیک|کتو/u',
			'fresh_farm'  => '/\b(?:tagesfrisch|farm[- ]fresh|frais\s+du\s+jour|harvest\s+fresh)\b|تازه‌چین|تازه\s*روز/u',
		);
		foreach ( $diet_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'diet', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		if ( preg_match_all( '/\b(100|150|200|250|300|400|500|750)\s*(g|gr|gram|گرم)\b|\b(1|1\.5|2|5|10)\s*(kg|کیلوگرم)\b|\b(250|330|500|750)\s*(ml|میلی[‌ ]?لیتر)\b|\b(1|1\.5|2)\s*(l|liter|litre|لیتر)\b/iu', $text, $pm, PREG_SET_ORDER ) ) {
			$is_perfume_ctx = (bool) preg_match( '/parfum|perfume|cologne|eau\s+de|extrait|عطر|ادکلن|پرفیوم/iu', $lower );
			foreach ( $pm as $pw ) {
				$raw_piece = trim( $pw[0] );
				if ( stripos( $raw_piece, 'ml' ) !== false && $is_perfume_ctx ) {
					continue; // Handled as fragrance bottle volume below.
				}
				$slug   = sanitize_title( $raw_piece );
				$hits[] = array( 'facet_key' => 'pack_weight', 'facet_type' => 'button', 'slug' => $slug, 'label' => $raw_piece, 'hex' => '' );
			}
		}

		// 13. RESTAURANT / BISTRO / CAFE SIGNALS
		if ( preg_match( '/\b(?:sehr\s+scharf|extra\s+hot|very\s+spicy|très\s+épicé)\b|بسیار\s*تند|فوق‌العاده\s*تند|حار\s*جداً/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'spice_level', 'facet_type' => 'button', 'slug' => 'spicy_hot', 'label' => 'Hot & Spicy', 'hex' => '' );
		} elseif ( preg_match( '/\b(?:mittelscharf|medium\s+spic[ey]|moyennement\s+épicé)\b|تندی\s*متوسط|حار\s*وسط/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'spice_level', 'facet_type' => 'button', 'slug' => 'spicy_medium', 'label' => 'Medium Spice', 'hex' => '' );
		} elseif ( preg_match( '/\b(?:mild\s+spice|lightly\s+spiced|nicht\s+scharf)\b|تندی\s*ملایم|بدون\s*تندی/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'spice_level', 'facet_type' => 'button', 'slug' => 'spicy_mild', 'label' => 'Mild', 'hex' => '' );
		}

		if ( preg_match( '/\b(?:vegetarisch|vegetarian|végétarien|vegetariano)\b|غذای\s*گیاهی|وجترین/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'diet', 'facet_type' => 'checkbox', 'slug' => 'vegetarian', 'label' => 'Vegetarian', 'hex' => '' );
		}
		if ( preg_match( '/\b(?:chef[\'’]?s?\s+special|suggestion\s+du\s+chef|empfehlung\s+des\s+hauses)\b|پیشنهاد\s*سرآشپز|ویژه\s*سرآشپز/u', $lower ) ) {
			$hits[] = array( 'facet_key' => 'course', 'facet_type' => 'checkbox', 'slug' => 'chef_special', 'label' => "Chef's Special", 'hex' => '' );
		}

		// 14. PERFUME & FRAGRANCE SIGNALS
		$conc_patterns = array(
			'extrait' => '/extrait\s+de\s+parfum|parfum\s+extrait|اکستریت\s*د\s*پارفوم|عطر\s*خالص/u',
			'edp'     => '/eau\s+de\s+parfum|\bedp\b|ادوپرفیوم|ادو\s*پرفیوم/u',
			'edt'     => '/eau\s+de\s+toilette|\bedt\b|ادوتویلت|ادو\s*تویلت/u',
			'edc'     => '/eau\s+de\s+cologne|\bedc\b|ادکلن|ادو\s*کلن/u',
		);
		foreach ( $conc_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'concentration', 'facet_type' => 'button', 'slug' => $slug, 'label' => strtoupper( $slug ), 'hex' => '' );
			}
		}

		$olf_patterns = array(
			'woody'    => '/\b(?:woody|holzig|boisé|legnoso|amaderado)\b|چوبی|رایحه\s*چوب/u',
			'floral'   => '/\b(?:floral|blumig|floreale)\b|گلی|رایحه\s*گل/u',
			'oriental' => '/\b(?:oriental|orientalisch|ambré)\b|شرقی\s*(?:و\s*گرم)?|طبع\s*گرم/u',
			'citrus'   => '/\b(?:citrus|zitrisch|hespéridé|agrumato|cítrico)\b|مرکباتی|طبع\s*خنک/u',
			'aquatic'  => '/\b(?:aquatic|aquatisch|aquatique|marine?)\b|اقیانوسی|دریایی/u',
			'gourmand' => '/\b(?:gourmand)\b|گورمند|رایحه\s*شیرین/u',
		);
		foreach ( $olf_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'olfactive', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		$notes_patterns = array(
			'oud'        => '/\b(?:oud|agarwood|adlerholz)\b|عود|رایحه\s*عود/u',
			'vanilla'    => '/\b(?:vanilla|vanille|vaniglia|vainilla)\b|وانیل/u',
			'bergamot'   => '/\b(?:bergamot|bergamotte|bergamotto)\b|برگاموت|ترنج/u',
			'amber'      => '/\b(?:amber|ambre|ambra|ámbar)\b|عنبر|کهربا/u',
			'musk'       => '/\b(?:musk|moschus|musc|muschio)\b|مشک/u',
			'sandalwood' => '/\b(?:sandalwood|sandelholz|bois\s+de\s+santal|sandalo)\b|چوب\s*صندل/u',
			'jasmine'    => '/\b(?:jasmine|jasmin|gelsomino|jazmín)\b|گل\s*یاس/u',
		);
		foreach ( $notes_patterns as $slug => $rx ) {
			if ( preg_match( $rx, $lower ) ) {
				$hits[] = array( 'facet_key' => 'notes', 'facet_type' => 'checkbox', 'slug' => $slug, 'label' => $slug, 'hex' => '' );
			}
		}

		if ( preg_match( '/parfum|perfume|cologne|eau\s+de|extrait|flakon|عطر|ادکلن|پرفیوم/iu', $lower ) ) {
			if ( preg_match_all( '/\b(10|15|20|30|50|75|90|100|120|125|150|200)\s*ml\b/iu', $text, $vm ) ) {
				foreach ( array_unique( $vm[1] ) as $vol ) {
					$hits[] = array(
						'facet_key'  => 'volume',
						'facet_type' => 'button',
						'slug'       => $vol . '-ml',
						'label'      => $vol . ' ml',
						'hex'        => '',
					);
				}
			}
		}

		// 15. LIGHTERS, VAPE PODS & E-LIQUIDS SIGNALS (DE / FR / EN / FA / AR / TR)
		$fa_dig      = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$en_dig      = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$norm_text   = str_replace( $fa_dig, $en_dig, $text );
		$norm_lower  = mb_strtolower( $norm_text, 'UTF-8' );
		$is_lv_ctx   = (bool) preg_match( '/\b(?:vape|pod|coil|e-?liquid|nicotine|salt\s*nic|puff|puffs|lighter|zippo|torch|butane|flint|plasma|ohm|mah|watt|mod|atomizer)\b|فندک|پاد|ویپ|سالت|جویس|کویل|نیکوتین|پاف|زیپو|اتمی|توربو|پلاسما|ولاعة/iu', $norm_lower );
		if ( $is_lv_ctx ) {
			if ( preg_match_all( '/\b(0|3|6|10|12|18|20|24|25|30|35|50)\s*(?:mg(?:\/ml)?|میلی[‌ ]?گرم)\b/iu', $norm_text, $nm ) ) {
				foreach ( array_unique( $nm[1] ) as $mg ) {
					$hits[] = array(
						'facet_key'  => 'nicotine',
						'facet_type' => 'button',
						'slug'       => $mg . '-mg',
						'label'      => $mg . ' mg',
						'hex'        => '',
					);
				}
			} elseif ( preg_match( '/\b(?:nic(?:otine)?[- ]free|0\s*nic)\b|بدون\s*نیکوتین/iu', $norm_lower ) ) {
				$hits[] = array( 'facet_key' => 'nicotine', 'facet_type' => 'button', 'slug' => '0-mg', 'label' => '0 mg', 'hex' => '' );
			}
			if ( preg_match( '/\b(?:nic\s*salt|salt\s*nic)\b|سالت\s*نیکوتین|نیکوتین\s*سالت/iu', $norm_lower ) ) {
				$hits[] = array( 'facet_key' => 'nicotine', 'facet_type' => 'button', 'slug' => 'nic_salt', 'label' => 'Nic Salt', 'hex' => '' );
			}
			if ( preg_match_all( '/\b([3-9]\d{2}|[1-6]\d{3})\s*(?:mah|میلی[‌ ]?آمپر)\b/iu', $norm_text, $bm ) ) {
				foreach ( array_unique( $bm[1] ) as $mah ) {
					$hits[] = array(
						'facet_key'  => 'battery_mah',
						'facet_type' => 'button',
						'slug'       => $mah . '-mah',
						'label'      => $mah . ' mAh',
						'hex'        => '',
					);
				}
			}
			if ( preg_match_all( '/\b(0\.[1-9]\d?|1\.[0-8])\s*(?:Ω|ohm|ohms|اهم)\b/iu', $norm_text, $rm ) ) {
				foreach ( array_unique( $rm[1] ) as $ohm ) {
					$hits[] = array(
						'facet_key'  => 'resistance',
						'facet_type' => 'button',
						'slug'       => str_replace( '.', '-', $ohm ) . '-ohm',
						'label'      => $ohm . ' Ω',
						'hex'        => '',
					);
				}
			}
			if ( preg_match_all( '/\b([3-9]\d{2}|[1-3]\d{3,4})\s*(?:puffs?|züge|bouffées|پاف|کام)\b/iu', $norm_text, $pfm ) ) {
				foreach ( array_unique( $pfm[1] ) as $pf ) {
					$hits[] = array(
						'facet_key'  => 'puff_count',
						'facet_type' => 'button',
						'slug'       => $pf . '-puffs',
						'label'      => $pf . ' Puffs',
						'hex'        => '',
					);
				}
			}
			$flame_rx = array(
				'jet_torch'       => '/\b(?:jet\s*flame|torch\s*lighter|turbo\s*flame|jet\s*lighter|double\s*jet|triple\s*jet)\b|فندک\s*(?:اتمی|توربو|جت)|شعله\s*(?:اتمی|توربو)/iu',
				'plasma_arc'      => '/\b(?:plasma|dual\s*arc|electric\s*arc|usb\s*arc)\b|فندک\s*پلاسما|قوس\s*الکتریکی/iu',
				'windproof_flint' => '/\b(?:windproof|flint|zippo)\b|ضد\s*باد|چخماقی|بنزینی/iu',
				'butane_gas'      => '/\b(?:butane|refillable\s*gas)\b|فندک\s*گازی|گاز\s*بوتان/iu',
			);
			foreach ( $flame_rx as $f_slug => $frx ) {
				if ( preg_match( $frx, $norm_lower ) ) {
					$hits[] = array( 'facet_key' => 'flame_type', 'facet_type' => 'checkbox', 'slug' => $f_slug, 'label' => $f_slug, 'hex' => '' );
				}
			}
			if ( preg_match_all( '/\b(50\/50|60\/40|70\/30|80\/20)\s*(?:vg\/?pg)?\b/iu', $norm_text, $vgm ) ) {
				foreach ( array_unique( $vgm[1] ) as $ratio ) {
					$hits[] = array(
						'facet_key'  => 'eliquid_ratio',
						'facet_type' => 'button',
						'slug'       => str_replace( '/', '-', $ratio ),
						'label'      => $ratio . ' VG/PG',
						'hex'        => '',
					);
				}
			}
		}

		return $hits;
	}

	/**
	 * Safely sample non-white foreground pixels of a Variation Thumbnail using PHP GD
	 * to classify Jewelry Color when the store only entered '1', '2', '3' as attribute values!
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{slug:string, hex:string}|null
	 */
	private function detect_color_from_attachment_id( $attachment_id ) {
		$cached = get_post_meta( $attachment_id, '_aurashop_att_col', true );
		if ( 'none' === $cached ) {
			return null;
		}
		if ( is_array( $cached ) && ! empty( $cached['slug'] ) && ! empty( $cached['hex'] ) ) {
			return $cached;
		}

		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'get_attached_file' ) ) {
			return null;
		}
		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) || filesize( $path ) > 6 * 1024 * 1024 ) {
			update_post_meta( $attachment_id, '_aurashop_att_col', 'none' );
			return null;
		}

		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$src = false;
		if ( ( 'jpg' === $ext || 'jpeg' === $ext ) && function_exists( 'imagecreatefromjpeg' ) ) {
			$src = @imagecreatefromjpeg( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) ) {
			$src = @imagecreatefromwebp( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'png' === $ext && function_exists( 'imagecreatefrompng' ) ) {
			$src = @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( ! $src ) {
			return null;
		}

		$orig_w = imagesx( $src );
		$orig_h = imagesy( $src );
		if ( $orig_w < 8 || $orig_h < 8 ) {
			imagedestroy( $src );
			return null;
		}

		$grid  = 32;
		$small = imagecreatetruecolor( $grid, $grid );
		// Fill white so transparent PNG backgrounds behave identically to white studio backgrounds
		$white = imagecolorallocate( $small, 255, 255, 255 );
		imagefill( $small, 0, 0, $white );
		imagecopyresampled( $small, $src, 0, 0, 0, 0, $grid, $grid, $orig_w, $orig_h );
		imagedestroy( $src );

		$buckets = array(
			'gold'     => 0,
			'rosegold' => 0,
			'silver'   => 0,
			'black'    => 0,
			'red'      => 0,
			'blue'     => 0,
			'green'    => 0,
			'pink'     => 0,
			'purple'   => 0,
			'brown'    => 0,
		);
		$fg_total = 0;

		for ( $y = 2; $y < $grid - 2; $y++ ) {
			for ( $x = 2; $x < $grid - 2; $x++ ) {
				$rgb = imagecolorat( $small, $x, $y );
				$r   = ( $rgb >> 16 ) & 0xFF;
				$g   = ( $rgb >> 8 ) & 0xFF;
				$b   = $rgb & 0xFF;

				// Skip studio white/off-white background pixels
				if ( $r > 234 && $g > 234 && $b > 234 ) {
					continue;
				}

				$fg_total++;
				$max = max( $r, $g, $b );
				$min = min( $r, $g, $b );
				$d   = $max - $min;
				$sat = $max > 0 ? ( $d / $max ) : 0.0;
				$val = $max / 255.0;

				if ( $val < 0.22 ) {
					$buckets['black']++;
					continue;
				}
				if ( $sat < 0.13 ) {
					$buckets['silver']++;
					continue;
				}

				// Compute hue 0..360
				if ( 0 === $d ) {
					$hue = 0.0;
				} elseif ( $max === $r ) {
					$hue = 60.0 * fmod( ( ( $g - $b ) / $d ), 6 );
				} elseif ( $max === $g ) {
					$hue = 60.0 * ( ( ( $b - $r ) / $d ) + 2 );
				} else {
					$hue = 60.0 * ( ( ( $r - $g ) / $d ) + 4 );
				}
				if ( $hue < 0 ) {
					$hue += 360.0;
				}

				if ( $hue >= 34 && $hue <= 58 ) {
					$buckets['gold']++;
				} elseif ( $hue >= 10 && $hue < 34 ) {
					if ( $val < 0.48 ) {
						$buckets['brown']++;
					} elseif ( $sat < 0.48 ) {
						$buckets['rosegold']++;
					} else {
						$buckets['gold']++;
					}
				} elseif ( $hue < 10 || $hue >= 345 ) {
					$buckets[ $sat > 0.45 ? 'red' : 'rosegold' ]++;
				} elseif ( $hue >= 300 && $hue < 345 ) {
					$buckets['pink']++;
				} elseif ( $hue >= 255 && $hue < 300 ) {
					$buckets['purple']++;
				} elseif ( $hue >= 185 && $hue < 255 ) {
					$buckets['blue']++;
				} elseif ( $hue >= 75 && $hue < 175 ) {
					$buckets['green']++;
				}
			}
		}

		imagedestroy( $small );

		if ( $fg_total < 12 ) {
			update_post_meta( $attachment_id, '_aurashop_att_col', 'none' );
			return null;
		}

		arsort( $buckets );
		$top_slug  = key( $buckets );
		$top_count = current( $buckets );
		if ( $top_count < ( $fg_total * 0.24 ) ) {
			update_post_meta( $attachment_id, '_aurashop_att_col', 'none' );
			return null;
		}

		$hex_map = array(
			'gold'     => '#d4af37',
			'rosegold' => '#d89b88',
			'silver'   => '#c8ccd0',
			'black'    => '#18181b',
			'red'      => '#dc2626',
			'blue'     => '#2563eb',
			'green'    => '#16a34a',
			'pink'     => '#f472b6',
			'purple'   => '#7c3aed',
			'brown'    => '#6f4e37',
		);

		$result = array(
			'slug' => $top_slug,
			'hex'  => $hex_map[ $top_slug ],
		);
		update_post_meta( $attachment_id, '_aurashop_att_col', $result );
		return $result;
	}

	/**
	 * Query Smart Unified Facets (Explicit + Description-Extracted) for the active shop/category product pool!
	 *
	 * @param int[] $base_ids        All product IDs in the current archive context.
	 * @param int[] $all_filtered    Product IDs matching ALL active filters.
	 * @param array $active_filters  Active filter state (`smart_specs` => [ facet_key => [slugs] ]).
	 * @param array $context         Page context.
	 * @param array $filter_settings Filter widget settings.
	 * @param AuraShop_Query_Engine $engine Query engine reference for OR-pool calculations.
	 * @return array<string, array> Structured facet groups ready for UI rendering.
	 */
	public function get_smart_facets_for_pool( $base_ids, $all_filtered, $active_filters, $context, $filter_settings, $engine ) {
		if ( empty( $base_ids ) ) {
			return array();
		}

		// Ensure current archive's products are indexed
		$this->ensure_products_indexed( $base_ids );

		global $wpdb;
		$table     = $this->get_table_name();
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $base_ids ) ) ) );
		if ( empty( $clean_ids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );

		// Fetch all distinct facet_keys + terms present in the current archive's base products
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$base_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT facet_key, facet_type, MAX(facet_label_orig) AS facet_label_orig, term_slug, MAX(term_label_orig) AS term_label_orig, MAX(color_hex) AS color_hex, COUNT(DISTINCT product_id) AS base_cnt
				 FROM {$table}
				 WHERE product_id IN ({$placeholders})
				 GROUP BY facet_key, term_slug
				 ORDER BY base_cnt DESC, term_label_orig ASC",
				$clean_ids
			)
		);

		if ( empty( $base_rows ) ) {
			return array();
		}

		$include_list = ! empty( $filter_settings['include_attributes'] )
			? array_filter( array_map( 'sanitize_key', explode( ',', (string) $filter_settings['include_attributes'] ) ) )
			: array();
		$exclude_list = ! empty( $filter_settings['exclude_attributes'] )
			? array_filter( array_map( 'sanitize_key', explode( ',', (string) $filter_settings['exclude_attributes'] ) ) )
			: array();

		$i18n    = AuraShop_I18n::instance();
		$grouped = array();

		foreach ( $base_rows as $r ) {
			$fk = $r->facet_key;
			// Strictly restrict to curated shopper facets (blocks any stray spec_*, height, diameter, or marketing prose!)
			if ( ! in_array( $fk, self::$facet_priority, true ) ) {
				continue;
			}
			if ( ! empty( $include_list ) && ! in_array( $fk, $include_list, true ) ) {
				continue;
			}
			if ( in_array( $fk, $exclude_list, true ) ) {
				continue;
			}
			$grouped[ $fk ][] = $r;
		}

		// Sort facet groups by logical priority tailored to the active store vertical.
		$vertical_order = $this->get_vertical_facet_order();
		uksort(
			$grouped,
			function ( $a, $b ) use ( $vertical_order ) {
				$pa = array_search( $a, $vertical_order, true );
				$pb = array_search( $b, $vertical_order, true );
				if ( false === $pa ) {
					$pa = array_search( $a, self::$facet_priority, true );
					$pa = ( false === $pa ) ? 99 : ( 50 + $pa );
				}
				if ( false === $pb ) {
					$pb = array_search( $b, self::$facet_priority, true );
					$pb = ( false === $pb ) ? 99 : ( 50 + $pb );
				}
				return $pa === $pb ? strcmp( $a, $b ) : ( $pa - $pb );
			}
		);

		// Precompute live counts for unchosen facets using $all_filtered in ONE query!
		$default_live_counts = array();
		$clean_filtered      = array_values( array_unique( array_filter( array_map( 'absint', (array) $all_filtered ) ) ) );
		if ( ! empty( $clean_filtered ) ) {
			$f_ph = implode( ',', array_fill( 0, count( $clean_filtered ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$f_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT facet_key, term_slug, COUNT(DISTINCT product_id) AS cnt
					 FROM {$table}
					 WHERE product_id IN ({$f_ph})
					 GROUP BY facet_key, term_slug",
					$clean_filtered
				)
			);
			foreach ( (array) $f_rows as $fr ) {
				$default_live_counts[ $fr->facet_key ][ $fr->term_slug ] = (int) $fr->cnt;
			}
		}

		$total_base_cnt = count( $base_ids );
		$smart_facets   = array();

		foreach ( $grouped as $fk => $rows ) {
			$chosen_slugs = isset( $active_filters['smart_specs'][ $fk ] ) ? $active_filters['smart_specs'][ $fk ] : array();

			// Purposeful Filter Pruning:
			// 1. If a facet only has 1 option across the archive and either covers >= 80% of products or is a secondary dimension/gender facet, skip it!
			if ( empty( $chosen_slugs ) && count( $rows ) < 2 ) {
				$only_cnt = isset( $rows[0]->base_cnt ) ? (int) $rows[0]->base_cnt : 0;
				if ( $only_cnt >= ( $total_base_cnt * 0.8 ) || in_array( $fk, array( 'gender', 'length', 'ring_size', 'size', 'purity', 'water_resistance' ), true ) ) {
					continue;
				}
			}

			// True OR-within-group faceted counts when this group has active selections
			$group_counts = isset( $default_live_counts[ $fk ] ) ? $default_live_counts[ $fk ] : array();
			if ( ! empty( $chosen_slugs ) ) {
				$pool_without_self = $engine->get_filtered_product_ids( $context, $active_filters, 'smart_' . $fk );
				$group_counts      = array();
				if ( ! empty( $pool_without_self ) ) {
					$p_sql = implode( ',', array_map( 'absint', $pool_without_self ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$or_rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT term_slug, COUNT(DISTINCT product_id) AS cnt
							 FROM {$table}
							 WHERE facet_key = %s AND product_id IN ({$p_sql})
							 GROUP BY term_slug",
							$fk
						)
					);
					foreach ( (array) $or_rows as $orr ) {
						$group_counts[ $orr->term_slug ] = (int) $orr->cnt;
					}
				}
			}

			$items      = array();
			$has_colors = false;

			foreach ( $rows as $row ) {
				$slug    = $row->term_slug;
				$checked = in_array( $slug, $chosen_slugs, true );
				$cnt     = isset( $group_counts[ $slug ] ) ? (int) $group_counts[ $slug ] : 0;

				$hex = $row->color_hex ? $row->color_hex : $i18n->get_canonical_color_hex( $slug );
				if ( '' !== $hex ) {
					$has_colors = true;
				}

				$display_name = $i18n->get_smart_term_label( $slug, $row->term_label_orig );

				$items[] = array(
					'term_id' => 0,
					'slug'    => $slug,
					'name'    => $display_name,
					'parent'  => 0,
					'count'   => $cnt,
					'checked' => $checked,
					'color'   => $hex,
					'image'   => '',
				);
			}

			// Sort sizes/lengths/volumes naturally (e.g. 30 ml, 50 ml, 100 ml, 250 g, Gr. 52)
			if ( in_array( $fk, array( 'ring_size', 'length', 'size', 'diameter', 'water_resistance', 'purity', 'volume', 'pack_weight' ), true ) ) {
				usort(
					$items,
					function ( $x, $y ) {
						return strnatcasecmp( $x['name'], $y['name'] );
					}
				);
			}

			$disp_type = $has_colors ? 'color' : $this->infer_facet_display_type( $fk );
			$raw_lbl   = ! empty( $rows[0]->facet_label_orig ) ? $rows[0]->facet_label_orig : $fk;

			$smart_facets[ 'smart_' . $fk ] = array(
				'taxonomy'     => 'smart_' . $fk,
				'short_slug'   => 'as_' . $fk,
				'param_name'   => 'as_spec_' . $fk,
				'label'        => $i18n->get_smart_facet_label( $fk, $raw_lbl ),
				'display_type' => $disp_type,
				'items'        => $items,
			);
		}

		return $smart_facets;
	}

	/**
	 * Query matching Product IDs for a selected smart facet (`as_spec_{facet_key}=slug1,slug2`).
	 *
	 * @param string   $facet_key Canonical facet key (e.g. 'color', 'material').
	 * @param string[] $slugs     Selected term slugs.
	 * @return int[]
	 */
	public function get_product_ids_matching_spec( $facet_key, $slugs ) {
		global $wpdb;
		if ( empty( $slugs ) ) {
			return array();
		}
		$this->maybe_install_table();

		$table        = $this->get_table_name();
		$placeholders = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
		$params       = array_merge( array( sanitize_key( $facet_key ) ), array_map( 'sanitize_title', $slugs ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT product_id FROM {$table} WHERE facet_key = %s AND term_slug IN ({$placeholders})",
				$params
			)
		);

		return ! empty( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	/**
	 * Sort sizes/lengths/volumes naturally.
	 */
	public function get_product_domain_pills( $product_id, $vertical = 'auto', $limit = 3 ) {
		global $wpdb;
		$product_id = absint( $product_id );
		$limit      = max( 1, min( 6, absint( $limit ) ) );
		if ( $product_id <= 0 ) {
			return array();
		}

		if ( 'auto' === $vertical || '' === $vertical ) {
			if ( class_exists( '\\WSP_Elementor_Product\\Industry_Presets' ) ) {
				$vertical = \WSP_Elementor_Product\Industry_Presets::get_active_vertical();
			} else {
				$vertical = 'modern_general';
			}
		}

		$this->maybe_install_table();
		$table = $this->get_table_name();
		$i18n  = AuraShop_I18n::instance();
		$pills = array();

		// Priority meta fields for Bistro / Grocery / Perfume cards if set by store owner.
		$meta_map = array(
			'restaurant_bistro' => array(
				array( 'keys' => array( '_wsp_prep_time', 'prep_time', '_prep_time' ), 'icon_key' => 'clock' ),
				array( 'keys' => array( '_wsp_calories', 'calories', '_calories' ), 'icon_key' => 'flame' ),
			),
			'grocery_fresh'     => array(
				array( 'keys' => array( '_wsp_pack_weight', 'pack_weight', '_unit_measure' ), 'icon_key' => 'scale' ),
				array( 'keys' => array( '_wsp_origin', 'origin' ), 'icon_key' => 'leaf' ),
			),
			'perfume_atelier'   => array(
				array( 'keys' => array( '_wsp_olfactive_notes', 'fragrance_notes' ), 'icon_key' => 'sparkles' ),
			),
			'lighter_vape'      => array(
				array( 'keys' => array( '_wsp_battery_mah', 'battery_mah', '_battery_mah' ), 'icon_key' => 'bolt' ),
				array( 'keys' => array( '_wsp_nicotine', 'nicotine', '_nicotine' ), 'icon_key' => 'droplet' ),
				array( 'keys' => array( '_wsp_flame_type', 'flame_type', '_flame_type' ), 'icon_key' => 'flame' ),
			),
			'jewelry_luxury'    => array(
				array( 'keys' => array( '_wsp_karat', 'karat', '_wsp_purity', 'purity' ), 'icon_key' => 'diamond' ),
				array( 'keys' => array( '_wsp_gemstone', 'gemstone', '_wsp_stone' ), 'icon_key' => 'gem' ),
				array( 'keys' => array( '_wsp_case_size', 'case_diameter', '_wsp_weight' ), 'icon_key' => 'compass' ),
			),
		);

		if ( ! empty( $meta_map[ $vertical ] ) ) {
			foreach ( $meta_map[ $vertical ] as $spec ) {
				foreach ( $spec['keys'] as $mk ) {
					$val = trim( (string) get_post_meta( $product_id, $mk, true ) );
					if ( '' !== $val ) {
						$pills[] = array(
							'facet'    => sanitize_key( $mk ),
							'icon_key' => (string) $spec['icon_key'],
							'label'    => $val,
						);
						break;
					}
				}
			}
		}

		// Pull matching facets from Smart Index table ordered by active vertical priority.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT facet_key, term_slug, term_label_orig FROM {$table} WHERE product_id = %d AND facet_key != 'color'",
				$product_id
			)
		);

		if ( ! empty( $rows ) ) {
			$order = $this->get_vertical_facet_order( $vertical );
			usort(
				$rows,
				function ( $a, $b ) use ( $order ) {
					$pa = array_search( $a->facet_key, $order, true );
					$pb = array_search( $b->facet_key, $order, true );
					$pa = ( false === $pa ) ? 99 : $pa;
					$pb = ( false === $pb ) ? 99 : $pb;
					return $pa - $pb;
				}
			);
			foreach ( $rows as $row ) {
				if ( count( $pills ) >= $limit ) {
					break;
				}
				if ( ! in_array( $row->facet_key, $order, true ) && 'modern_general' !== $vertical ) {
					continue;
				}
				$label   = $i18n->get_smart_term_label( $row->term_slug, $row->term_label_orig );
				$pills[] = array(
					'facet' => $row->facet_key,
					'label' => $label,
				);
			}
		}

		return array_slice( $pills, 0, $limit );
	}

	/**
	 * Get resolved smart colors for a single product (used on Product Cards when attributes are missing or '1, 2, 3'!).
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, array{name:string, slug:string, color:string}>
	 */
	public function get_resolved_product_colors( $product_id ) {
		global $wpdb;
		$this->maybe_install_table();
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term_slug, term_label_orig, color_hex FROM {$table} WHERE product_id = %d AND facet_key = 'color' AND color_hex != ''",
				absint( $product_id )
			)
		);

		$i18n = AuraShop_I18n::instance();
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'name'  => $i18n->get_smart_term_label( $r->term_slug, $r->term_label_orig ),
				'slug'  => $r->term_slug,
				'color' => $r->color_hex,
			);
		}
		return $out;
	}

	/**
	 * Add sleek Veltron Commerce quick-actions menu to WordPress Admin Bar for Administrators.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar object.
	 */
	public function add_admin_bar_reindex_link( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ) {
			if ( ! \WSP_Elementor_Product\Suites\AuraShop_Module::is_archive_or_filter_enabled()
				|| ! \WSP_Elementor_Product\Suites\AuraShop_Module::get_option( 'show_admin_bar_reindex', true ) ) {
				return;
			}
		}

		$reindex_url = wp_nonce_url( add_query_arg( 'aurashop_reindex', '1', admin_url( 'admin.php?page=wsp-smart-suite' ) ), 'aurashop_reindex_action' );

		$wp_admin_bar->add_node(
			array(
				'id'    => 'wsp-admin-bar',
				'title' => '<span class="ab-icon dashicons dashicons-store" style="margin-top:2px;"></span><span class="ab-label">' . esc_html__( 'Veltron Commerce', 'wsp-elementor-product' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=wsp-dashboard' ),
			)
		);
		$wp_admin_bar->add_node(
			array(
				'id'     => 'wsp-ab-dashboard',
				'parent' => 'wsp-admin-bar',
				'title'  => esc_html__( 'Dashboard & Modules', 'wsp-elementor-product' ),
				'href'   => admin_url( 'admin.php?page=wsp-dashboard' ),
			)
		);
		$wp_admin_bar->add_node(
			array(
				'id'     => 'wsp-ab-takeover',
				'parent' => 'wsp-admin-bar',
				'title'  => esc_html__( 'Template Takeover', 'wsp-elementor-product' ),
				'href'   => admin_url( 'admin.php?page=wsp-template-takeover' ),
			)
		);
		$wp_admin_bar->add_node(
			array(
				'id'     => 'wsp-ab-reindex',
				'parent' => 'wsp-admin-bar',
				'title'  => esc_html__( 'Rebuild Smart Spec Index', 'wsp-elementor-product' ),
				'href'   => $reindex_url,
			)
		);
		$wp_admin_bar->add_node(
			array(
				'id'     => 'wsp-ab-batch',
				'parent' => 'wsp-admin-bar',
				'title'  => esc_html__( 'Batch Processor & Filter', 'wsp-elementor-product' ),
				'href'   => admin_url( 'admin.php?page=wsp-smart-suite#wsp-batch-processor' ),
			)
		);
	}

	/**
	 * Truncate lookup table and clear version markers ahead of a clean full rebuild.
	 */
	public function prepare_clean_full_rebuild() {
		$this->maybe_install_table();
		global $wpdb;
		$table = $this->get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" );
		delete_post_meta_by_key( '_aurashop_idx_ver' );
	}

	/**
	 * Remove orphaned rows from `{prefix}aurashop_smart_index` belonging to deleted, trashed, or draft posts.
	 *
	 * @return int Deleted row count.
	 */
	public function purge_orphaned_rows() {
		$this->maybe_install_table();
		global $wpdb;
		$table = $this->get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			"DELETE idx FROM {$table} idx
			 LEFT JOIN {$wpdb->posts} p ON p.ID = idx.product_id
			 WHERE p.ID IS NULL OR p.post_type != 'product' OR p.post_status != 'publish'"
		);
		return false === $deleted ? 0 : (int) $deleted;
	}

	/**
	 * Return ordered product IDs eligible for batch indexing (`all` or `missing` only).
	 *
	 * @param string $mode 'all' | 'missing'.
	 * @return int[]
	 */
	public function get_batch_target_ids( $mode = 'all' ) {
		$this->maybe_install_table();
		global $wpdb;

		if ( 'missing' === $mode ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID
					 FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} pm
					   ON pm.post_id = p.ID AND pm.meta_key = '_aurashop_idx_ver'
					 WHERE p.post_type = 'product'
					   AND p.post_status = 'publish'
					   AND (pm.meta_value IS NULL OR pm.meta_value != %s)
					 ORDER BY p.ID ASC",
					self::INDEX_VERSION
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' ORDER BY ID ASC"
			);
		}

		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Rebuild Smart Spec Index safely across the catalog (default 0 = full catalog in memory-safe pages).
	 *
	 * @param int $limit Optional cap (0 = all published products).
	 * @return int Count of indexed products.
	 */
	public function rebuild_full_index( $limit = 0 ) {
		$this->prepare_clean_full_rebuild();

		$ids = $this->get_batch_target_ids( 'all' );
		if ( $limit > 0 ) {
			$ids = array_slice( $ids, 0, absint( $limit ) );
		}

		$count = 0;
		$prev_suspend = function_exists( 'wp_suspend_cache_addition' ) ? wp_suspend_cache_addition( true ) : false;
		foreach ( $ids as $pid ) {
			$this->index_single_product( (int) $pid );
			$count++;
		}
		if ( function_exists( 'wp_suspend_cache_addition' ) ) {
			wp_suspend_cache_addition( $prev_suspend );
		}
		$this->purge_orphaned_rows();

		return $count;
	}

	/**
	 * Handle manual 1-click full catalog re-index from Admin Bar.
	 */
	public function handle_manual_reindex_request() {
		if ( empty( $_GET['aurashop_reindex'] ) || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			return;
		}
		check_admin_referer( 'aurashop_reindex_action' );

		$count = $this->rebuild_full_index( 0 );

		\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->bump_cache_version();
		wp_safe_redirect( add_query_arg( 'aurashop_reindexed', $count, admin_url( 'admin.php?page=wsp-smart-suite' ) ) );
		exit;
	}

	/**
	 * Show confirmation admin notice after manual reindex cleanly inside Veltron Commerce notice styling.
	 */
	public function render_reindex_admin_notice() {
		if ( isset( $_GET['aurashop_reindexed'] ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$cnt = absint( $_GET['aurashop_reindexed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="wsp-hub-notice is-success">' . wp_kses_post(
				sprintf(
					/* translators: %d: count of indexed products */
					__( '<strong>Veltron Commerce · Smart Indexer:</strong> Smart attribute & description index rebuilt cleanly for <strong>%d</strong> published products.', 'wsp-elementor-product' ),
					$cnt
				)
			) . '</div>';
		}
	}
}
