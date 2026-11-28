<?php
/**
 * Instant AJAX Live Search & Native Product Compare Drawer for Veltron Commerce.
 *
 * Provides:
 *  - [veltron_live_search] shortcode & Elementor widget supporting title, SKU, and Polylang-aware live dropdown results
 *  - Lightweight cached AJAX search endpoint with stock status & instant view links
 *  - Native WooCommerce Product Compare Dock & Modal Matrix with "Differences Only" toggle (works on any theme)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Live_Search_Compare {

	const AJAX_LIVE_SEARCH = 'wsp_instant_live_search';
	const AJAX_COMPARE     = 'wsp_get_compare_matrix';

	/**
	 * Track whether dock markup was printed.
	 *
	 * @var bool
	 */
	private static $dock_printed = false;

	/**
	 * Check whether feature is enabled in Admin Hub.
	 */
	public static function is_enabled(): bool {
		return ! class_exists( Admin_Hub::class ) || Admin_Hub::is_feature_enabled( 'live_search_compare' );
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		add_shortcode( 'veltron_live_search', array( __CLASS__, 'shortcode_live_search' ) );
		add_action( 'wp_ajax_' . self::AJAX_LIVE_SEARCH, array( __CLASS__, 'ajax_live_search' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_LIVE_SEARCH, array( __CLASS__, 'ajax_live_search' ) );
		add_action( 'wp_ajax_' . self::AJAX_COMPARE, array( __CLASS__, 'ajax_get_compare_matrix' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_COMPARE, array( __CLASS__, 'ajax_get_compare_matrix' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_compare_dock_and_script' ), 38 );
	}

	/**
	 * Render [veltron_live_search] search bar with instant AJAX dropdown.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode_live_search( $atts = array() ): string {
		if ( class_exists( Plugin::class ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}
		$atts = shortcode_atts(
			array(
				'placeholder' => __( 'Search products, brands, or SKU...', 'wsp-elementor-product' ),
				'limit'       => 8,
			),
			(array) $atts
		);
		$limit    = max( 3, min( 20, (int) $atts['limit'] ) );
		$ajax_url = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );
		$nonce    = wp_create_nonce( 'wsp_ajax_nonce' );
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
			$lang     = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? ( Polylang_Compat::current_lang() ?: 'en' ) : 'en';

		ob_start();
		?>
		<div class="wsp-live-search-wrap" data-wsp-live-search data-limit="<?php echo esc_attr( (string) $limit ); ?>" data-lang="<?php echo esc_attr( $lang ); ?>">
			<form role="search" method="get" action="<?php echo esc_url( $shop_url ); ?>" class="wsp-ls-form">
				<input type="hidden" name="post_type" value="product" />
				<span class="wsp-ls-icon" aria-hidden="true">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
				</span>
				<input type="search" name="s" class="wsp-ls-input" autocomplete="off" placeholder="<?php echo esc_attr( (string) $atts['placeholder'] ); ?>" />
				<button type="submit" class="wsp-ls-submit"><?php esc_html_e( 'Search', 'wsp-elementor-product' ); ?></button>
			</form>
			<div class="wsp-ls-dropdown" hidden></div>
		</div>
		<script>
		(function(){
			if (window.__wspLsBound) return;
			window.__wspLsBound = true;
			var timer = null;
			function esc(s){ var d=document.createElement('div'); d.textContent=String(s||''); return d.innerHTML; }
			document.addEventListener('input', function(ev){
				var inp = ev.target && ev.target.closest ? ev.target.closest('.wsp-ls-input') : null;
				if (!inp) return;
				var wrap = inp.closest('[data-wsp-live-search]');
				if (!wrap) return;
				var dd = wrap.querySelector('.wsp-ls-dropdown');
				var q = String(inp.value || '').trim();
				if (q.length < 2) {
					if (dd) { dd.hidden = true; dd.innerHTML = ''; }
					return;
				}
				clearTimeout(timer);
				timer = setTimeout(function(){
					var fd = new FormData();
					fd.append('action', '<?php echo esc_js( self::AJAX_LIVE_SEARCH ); ?>');
					fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');
					fd.append('q', q);
					fd.append('limit', wrap.getAttribute('data-limit') || '8');
					fd.append('lang', wrap.getAttribute('data-lang') || 'en');
					fetch('<?php echo esc_url( $ajax_url ); ?>', { method:'POST', body:fd, credentials:'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							if (!dd) return;
							var items = (res && res.success && res.data && res.data.items) ? res.data.items : [];
							if (!items.length) {
								dd.innerHTML = '<div class="wsp-ls-empty"><?php echo esc_js( __( 'No matching products found.', 'wsp-elementor-product' ) ); ?></div>';
								dd.hidden = false;
								return;
							}
							dd.innerHTML = items.map(function(it){
								return '<a class="wsp-ls-row" href="' + esc(it.url) + '">' +
									'<img src="' + esc(it.image) + '" alt="' + esc(it.title) + '" loading="lazy" />' +
									'<span class="wsp-ls-meta"><strong>' + esc(it.title) + '</strong><small>' + (it.sku ? 'SKU: ' + esc(it.sku) + ' · ' : '') + esc(it.stock) + '</small></span>' +
									'<span class="wsp-ls-price">' + it.price_html + '</span>' +
								'</a>';
							}).join('');
							dd.hidden = false;
						})
						.catch(function(){});
				}, 220);
			});
			document.addEventListener('click', function(ev){
				if (!ev.target || !ev.target.closest || !ev.target.closest('[data-wsp-live-search]')) {
					document.querySelectorAll('.wsp-ls-dropdown').forEach(function(d){ d.hidden = true; });
				}
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Cached instant live search matching product title, excerpt, and exact/partial SKU.
	 */
	public static function ajax_live_search(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$q     = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['q'] ) ) : '';
		$limit = isset( $_POST['limit'] ) ? max( 3, min( 20, absint( $_POST['limit'] ) ) ) : 8;
		$lang  = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : 'en';

		if ( mb_strlen( $q ) < 2 ) {
			wp_send_json_success( array( 'items' => array() ) );
		}

		$cache_key = 'wsp_ls_' . md5( $q . '|' . $limit . '|' . $lang );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			wp_send_json_success( array( 'items' => $cached ) );
		}

		$q_args = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'posts_per_page'   => $limit,
			's'                => $q,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'has_password'     => false,
		);
		if ( '' !== $lang && function_exists( 'pll_the_languages' ) ) {
			$q_args['lang'] = $lang;
		}
		$text_ids = get_posts( $q_args );

		// Also match exact/prefix SKU directly via wpdb postmeta for lightning-fast catalog lookups.
		global $wpdb;
		$sku_like = $wpdb->esc_like( $q ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sku_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
				WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.post_password = '' AND pm.meta_value LIKE %s
				LIMIT %d",
				$sku_like,
				$limit
			)
		);

		$merged = array_slice( array_values( array_unique( array_merge( array_map( 'absint', (array) $sku_ids ), array_map( 'absint', (array) $text_ids ) ) ) ), 0, $limit );
		$items  = array();
		foreach ( $merged as $pid ) {
			$prod = wc_get_product( $pid );
			if ( ! ( $prod instanceof \WC_Product ) || post_password_required( $pid ) ) {
				continue;
			}
			$img     = $prod->get_image_id() ? wp_get_attachment_image_url( $prod->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
			$items[] = array(
				'id'         => $pid,
				'title'      => $prod->get_name(),
				'url'        => $prod->get_permalink(),
				'image'      => (string) $img,
				'sku'        => (string) $prod->get_sku(),
				'stock'      => $prod->is_in_stock() ? __( 'In Stock', 'wsp-elementor-product' ) : __( 'Out of Stock', 'wsp-elementor-product' ),
				'price_html' => wp_kses_post( (string) $prod->get_price_html() ),
			);
		}

		set_transient( $cache_key, $items, 30 );
		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * Render Native Compare Dock & Modal Matrix inside wp_footer so [data-as-compare] buttons work on any theme.
	 */
	public static function render_compare_dock_and_script(): void {
		if ( self::$dock_printed || is_admin() || ! function_exists( 'is_woocommerce' ) ) {
			return;
		}
		self::$dock_printed = true;
		if ( class_exists( Plugin::class ) ) {
			Plugin::print_inline_css_once();
		}
		$ajax_url = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );
		$nonce    = wp_create_nonce( 'wsp_ajax_nonce' );
		?>
		<div id="wsp-compare-dock" class="wsp-compare-dock" hidden>
			<div class="wsp-cd-inner">
				<span class="wsp-cd-label">
					<?php esc_html_e( 'Compare Products:', 'wsp-elementor-product' ); ?>
					<strong data-wsp-cmp-count>0</strong>
				</span>
				<div class="wsp-cd-actions">
					<button type="button" class="wsp-cd-open-btn" data-wsp-cmp-open><?php esc_html_e( 'Compare Now', 'wsp-elementor-product' ); ?></button>
					<button type="button" class="wsp-cd-clear-btn" data-wsp-cmp-clear><?php esc_html_e( 'Clear', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>
		</div>
		<div id="wsp-compare-modal" class="wsp-compare-modal" hidden>
			<div class="wsp-cm-dialog">
				<div class="wsp-cm-head">
					<h3><?php esc_html_e( 'Product Comparison', 'wsp-elementor-product' ); ?></h3>
					<label class="wsp-cm-diff-toggle">
						<input type="checkbox" data-wsp-cmp-diff />
						<span><?php esc_html_e( 'Highlight Differences Only', 'wsp-elementor-product' ); ?></span>
					</label>
					<button type="button" class="wsp-cm-close" data-wsp-cmp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">&times;</button>
				</div>
				<div class="wsp-cm-body" data-wsp-cmp-body></div>
			</div>
		</div>
		<script>
		(function(){
			var KEY = 'aurashop_compare';
			function readIds(){
				try {
					var arr = JSON.parse(localStorage.getItem(KEY) || '[]');
					return Array.isArray(arr) ? arr.filter(Boolean).slice(0, 4) : [];
				} catch(e){ return []; }
			}
			function saveIds(ids){
				try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch(e){}
			}
			function refreshDock(){
				var ids = readIds();
				var dock = document.getElementById('wsp-compare-dock');
				var cnt = dock ? dock.querySelector('[data-wsp-cmp-count]') : null;
				if (!dock) return;
				if (cnt) cnt.textContent = String(ids.length);
				dock.hidden = ids.length < 1;
				document.querySelectorAll('[data-as-compare]').forEach(function(b){
					var id = String(b.getAttribute('data-as-compare') || '');
					b.classList.toggle('is-active', ids.indexOf(id) !== -1);
				});
			}
			document.addEventListener('click', function(ev){
				var t = ev.target && ev.target.closest ? ev.target : null;
				if (!t) return;
				var cmpBtn = t.closest('[data-as-compare]');
				if (cmpBtn) {
					// Delay slightly so AuraShop listener toggles localStorage first, or handle fallback if AuraShop JS isn't loaded.
					setTimeout(function(){
						var id = String(cmpBtn.getAttribute('data-as-compare') || '');
						var ids = readIds();
						if (id && ids.indexOf(id) === -1 && !cmpBtn.classList.contains('is-active')) {
							ids.push(id);
							saveIds(ids.slice(0, 4));
						}
						refreshDock();
					}, 30);
					return;
				}
				if (t.closest('[data-wsp-cmp-clear]')) {
					saveIds([]);
					refreshDock();
					return;
				}
				if (t.closest('[data-wsp-cmp-close]') || t.id === 'wsp-compare-modal') {
					var mod = document.getElementById('wsp-compare-modal');
					if (mod) mod.hidden = true;
					return;
				}
				if (t.closest('[data-wsp-cmp-open]')) {
					var ids = readIds();
					if (!ids.length) return;
					var mod = document.getElementById('wsp-compare-modal');
					var body = mod ? mod.querySelector('[data-wsp-cmp-body]') : null;
					if (!mod || !body) return;
					body.innerHTML = '<p style="padding:20px;text-align:center;"><?php echo esc_js( __( 'Loading comparison...', 'wsp-elementor-product' ) ); ?></p>';
					mod.hidden = false;
					var fd = new FormData();
					fd.append('action', '<?php echo esc_js( self::AJAX_COMPARE ); ?>');
					fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');
					fd.append('ids', ids.join(','));
					fetch('<?php echo esc_url( $ajax_url ); ?>', { method:'POST', body:fd, credentials:'same-origin' })
						.then(function(r){ return r.json(); })
						.then(function(res){
							if (res && res.success && res.data && res.data.html) {
								body.innerHTML = res.data.html;
							}
						});
				}
			});
			document.addEventListener('change', function(ev){
				var diffCb = ev.target && ev.target.closest ? ev.target.closest('[data-wsp-cmp-diff]') : null;
				if (!diffCb) return;
				var mod = document.getElementById('wsp-compare-modal');
				if (!mod) return;
				mod.querySelectorAll('tr[data-cmp-same="1"]').forEach(function(tr){
					tr.style.display = diffCb.checked ? 'none' : '';
				});
			});
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', refreshDock);
			} else {
				refreshDock();
			}
		})();
		</script>
		<?php
	}

	/**
	 * AJAX: Build comparison HTML table for up to 4 selected products.
	 */
	public static function ajax_get_compare_matrix(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$raw = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['ids'] ) ) : '';
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) ) ), 0, 4 );
		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least 1 product to compare.', 'wsp-elementor-product' ) ), 400 );
		}

		$products  = array();
		$attr_keys = array();
		foreach ( $ids as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! ( $p instanceof \WC_Product ) || 'publish' !== $p->get_status() || post_password_required( $pid ) ) {
				continue;
			}
			$products[] = $p;
			foreach ( $p->get_attributes() as $akey => $attr ) {
				$attr_keys[ $akey ] = wc_attribute_label( $akey, $p );
			}
		}

		if ( empty( $products ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid products selected.', 'wsp-elementor-product' ) ), 404 );
		}

		$rows = array(
			array(
				'label' => __( 'Price', 'wsp-elementor-product' ),
				'vals'  => array_map( static function ( $p ) { return Plugin::clean_price_text( (string) $p->get_price_html() ) ?: '—'; }, $products ),
			),
			array(
				'label' => __( 'Availability', 'wsp-elementor-product' ),
				'vals'  => array_map( static function ( $p ) { return $p->is_in_stock() ? __( 'In Stock', 'wsp-elementor-product' ) : __( 'Out of Stock', 'wsp-elementor-product' ); }, $products ),
			),
			array(
				'label' => __( 'Rating', 'wsp-elementor-product' ),
				'vals'  => array_map( static function ( $p ) { return $p->get_rating_count() > 0 ? sprintf( '%s / 5 (%d)', $p->get_average_rating(), $p->get_rating_count() ) : '—'; }, $products ),
			),
			array(
				'label' => __( 'SKU', 'wsp-elementor-product' ),
				'vals'  => array_map( static function ( $p ) { return (string) ( $p->get_sku() ?: '—' ); }, $products ),
			),
		);

		foreach ( $attr_keys as $akey => $alabel ) {
			$vals = array();
			foreach ( $products as $p ) {
				$v      = $p->get_attribute( $akey );
				$vals[] = '' !== trim( (string) $v ) ? (string) $v : '—';
			}
			$rows[] = array( 'label' => (string) $alabel, 'vals' => $vals );
		}

		ob_start();
		?>
		<table class="wsp-cm-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Feature', 'wsp-elementor-product' ); ?></th>
					<?php foreach ( $products as $p ) : ?>
						<?php $img = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' ); ?>
						<th>
							<a href="<?php echo esc_url( $p->get_permalink() ); ?>" class="wsp-cm-prod-head">
								<img src="<?php echo esc_url( (string) $img ); ?>" alt="<?php echo esc_attr( $p->get_name() ); ?>" loading="lazy" />
								<span><?php echo esc_html( $p->get_name() ); ?></span>
							</a>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php $all_same = count( array_unique( $row['vals'] ) ) <= 1; ?>
					<tr data-cmp-same="<?php echo $all_same ? '1' : '0'; ?>">
						<th><?php echo esc_html( (string) $row['label'] ); ?></th>
						<?php foreach ( $row['vals'] as $val ) : ?>
							<td><?php echo esc_html( (string) $val ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}
}
