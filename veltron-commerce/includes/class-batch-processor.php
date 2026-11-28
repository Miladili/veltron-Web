<?php
/**
 * Chunked AJAX Batch Product Processor & Smart Indexer Maintenance Engine.
 *
 * Solves large-catalog timeout limits on AuraShop Smart Indexing & Swatch/Cache regeneration:
 *  - `aurashop_reindex_full`    : Safely rebuilds ALL published products in configurable batches (25/50/100) + purges orphans first.
 *  - `aurashop_reindex_missing` : Indexes ONLY unindexed / outdated products incrementally without wiping valid rows.
 *  - `aurashop_purge_orphans`   : Cleans orphaned `aurashop_smart_index` rows belonging to deleted/draft products & clears stale caches.
 *  - `catalog_refresh_swatches` : Regenerates variation swatch & pixel-color metadata cleanly in chunks.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Batch_Processor {

	const AJAX_PREPARE = 'wsp_batch_prepare';
	const AJAX_STEP    = 'wsp_batch_step';
	const NONCE_ACTION = 'wsp_batch_processor_nonce';
	const JOB_PREFIX   = 'wsp_batch_job_';

	/**
	 * Register AJAX hooks.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_ajax_' . self::AJAX_PREPARE, array( __CLASS__, 'handle_ajax_prepare' ) );
		add_action( 'wp_ajax_' . self::AJAX_STEP, array( __CLASS__, 'handle_ajax_step' ) );
	}

	/**
	 * Supported batch tasks catalog.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_tasks_catalog(): array {
		return array(
			'aurashop_reindex_missing' => array(
				'title' => __( 'Incremental Smart Index (Missing / Outdated Only)', 'wsp-elementor-product' ),
				'desc'  => __( 'Fast zero-downtime pass: indexes only products missing the current v3.4 index signature while keeping existing facets intact.', 'wsp-elementor-product' ),
				'badge' => __( 'Recommended', 'wsp-elementor-product' ),
			),
			'aurashop_reindex_full' => array(
				'title' => __( 'Full Catalog Smart Index Rebuild (Chunked)', 'wsp-elementor-product' ),
				'desc'  => __( 'Purges orphaned rows & rebuilds ALL published products cleanly in safe AJAX chunks without PHP timeouts (handles thousands of products).', 'wsp-elementor-product' ),
				'badge' => __( 'Complete Rebuild', 'wsp-elementor-product' ),
			),
			'catalog_refresh_swatches' => array(
				'title' => __( 'Refresh Variation Swatches & Color Caches (Chunked)', 'wsp-elementor-product' ),
				'desc'  => __( 'Clears old `_aurashop_swatches_*` & `_aurashop_att_col` caches and re-samples variation swatches + dominant image colors cleanly.', 'wsp-elementor-product' ),
				'badge' => __( 'Visual Sync', 'wsp-elementor-product' ),
			),
			'aurashop_purge_orphans' => array(
				'title' => __( 'Purge Orphaned Index Rows & Stale Transients', 'wsp-elementor-product' ),
				'desc'  => __( 'Removes index rows linked to deleted, trashed, or draft products and flushes filter query transients cleanly.', 'wsp-elementor-product' ),
				'badge' => __( 'Cleanup', 'wsp-elementor-product' ),
			),
		);
	}

	/**
	 * Partition an ordered ID list into fixed-size chunks (deterministic pure helper for tests too).
	 *
	 * @param int[] $ids        Product IDs.
	 * @param int   $offset     Zero-based start offset.
	 * @param int   $batch_size Chunk size (10..200).
	 * @return array{slice:int[], total:int, processed:int, remaining:int, percent:int, done:bool}
	 */
	public static function compute_chunk( array $ids, int $offset, int $batch_size ): array {
		$ids        = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$total      = count( $ids );
		$batch_size = max( 1, min( 200, $batch_size ) );
		$offset     = max( 0, min( $total, $offset ) );
		$slice      = array_slice( $ids, $offset, $batch_size );
		$processed  = $offset + count( $slice );
		$remaining  = max( 0, $total - $processed );
		$percent    = $total > 0 ? (int) min( 100, round( ( $processed / $total ) * 100 ) ) : 100;

		return array(
			'slice'     => $slice,
			'total'     => $total,
			'processed' => $processed,
			'remaining' => $remaining,
			'percent'   => $percent,
			'done'      => ( $processed >= $total ),
		);
	}

	/**
	 * Ensure AuraShop Extractor dependencies are loaded cleanly.
	 */
	private static function ensure_aurashop_extractor(): ?\AuraShop_Smart_Extractor {
		$inc = WSP_PLUGIN_DIR . 'includes/suites/aurashop/includes/';
		if ( ! file_exists( $inc . 'class-aurashop-smart-extractor.php' ) ) {
			return null;
		}
		require_once $inc . 'class-aurashop-i18n.php';
		require_once $inc . 'class-aurashop-woodmart-bridge.php';
		require_once $inc . 'class-aurashop-smart-extractor.php';
		return \AuraShop_Smart_Extractor::instance();
	}

	/**
	 * AJAX: Prepare batch queue and return `job_id` + total items.
	 */
	public static function handle_ajax_prepare(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}

		$task       = isset( $_POST['task'] ) ? sanitize_key( (string) wp_unslash( $_POST['task'] ) ) : '';
		$batch_size = isset( $_POST['batch_size'] ) ? max( 10, min( 200, absint( $_POST['batch_size'] ) ) ) : 40;
		$tasks      = self::get_tasks_catalog();

		if ( ! array_key_exists( $task, $tasks ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid batch task selected.', 'wsp-elementor-product' ) ), 400 );
		}

		$extractor = self::ensure_aurashop_extractor();
		if ( ! $extractor ) {
			wp_send_json_error( array( 'message' => __( 'Smart Extractor module is unavailable.', 'wsp-elementor-product' ) ), 500 );
		}

		// Handle instant single-step orphan purge task cleanly.
		if ( 'aurashop_purge_orphans' === $task ) {
			$purged = $extractor->purge_orphaned_rows();
			if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
				Suites\AuraShop_Module::instance()->bump_cache_version();
			}
			wp_send_json_success(
				array(
					'immediate'  => true,
					'purged'     => $purged,
					'total'      => $purged,
					'processed'  => $purged,
					'percent'    => 100,
					'message'    => sprintf(
						/* translators: %d: purged row count */
						__( 'Purged %d orphaned index entries and refreshed catalog cache version.', 'wsp-elementor-product' ),
						$purged
					),
					'stats'      => class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_index_stats() : array(),
				)
			);
		}

		if ( 'aurashop_reindex_full' === $task ) {
			$extractor->prepare_clean_full_rebuild();
		} elseif ( 'catalog_refresh_swatches' === $task ) {
			delete_post_meta_by_key( '_aurashop_swatches_v33' );
			delete_post_meta_by_key( '_aurashop_swatches_v35' );
			delete_post_meta_by_key( '_aurashop_swatches_v36' );
			delete_post_meta_by_key( '_aurashop_att_col' );
		}

		$mode = ( 'aurashop_reindex_missing' === $task ) ? 'missing' : 'all';
		$ids  = $extractor->get_batch_target_ids( $mode );
		$job_id = wp_generate_password( 16, false, false );

		set_transient(
			self::JOB_PREFIX . $job_id,
			array(
				'task'       => $task,
				'batch_size' => $batch_size,
				'ids'        => $ids,
				'user_id'    => get_current_user_id(),
				'started_at' => time(),
			),
			2 * HOUR_IN_SECONDS
		);

		if ( empty( $ids ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
				Suites\AuraShop_Module::instance()->bump_cache_version();
			}
			wp_send_json_success(
				array(
					'immediate' => true,
					'job_id'    => $job_id,
					'total'     => 0,
					'processed' => 0,
					'percent'   => 100,
					'message'   => __( 'All published products are already up-to-date and indexed cleanly.', 'wsp-elementor-product' ),
					'stats'     => class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_index_stats() : array(),
				)
			);
		}

		wp_send_json_success(
			array(
				'immediate'  => false,
				'job_id'     => $job_id,
				'task'       => $task,
				'batch_size' => $batch_size,
				'total'      => count( $ids ),
				'message'    => sprintf(
					/* translators: 1: product count, 2: chunk size */
					__( 'Queued %1$d published products in chunks of %2$d...', 'wsp-elementor-product' ),
					count( $ids ),
					$batch_size
				),
			)
		);
	}

	/**
	 * AJAX: Process the next chunk of a queued batch job.
	 */
	public static function handle_ajax_step(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}

		$job_id = isset( $_POST['job_id'] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', (string) wp_unslash( $_POST['job_id'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$job    = '' !== $job_id ? get_transient( self::JOB_PREFIX . $job_id ) : false;

		if ( ! is_array( $job ) || empty( $job['ids'] ) || (int) ( $job['user_id'] ?? 0 ) !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => __( 'Batch job expired or not found. Please start again.', 'wsp-elementor-product' ) ), 404 );
		}

		$extractor = self::ensure_aurashop_extractor();
		if ( ! $extractor ) {
			wp_send_json_error( array( 'message' => __( 'Smart Extractor module is unavailable.', 'wsp-elementor-product' ) ), 500 );
		}

		$chunk = self::compute_chunk( (array) $job['ids'], $offset, (int) $job['batch_size'] );
		$ok    = 0;
		$fail  = 0;
		$task  = (string) $job['task'];

		foreach ( $chunk['slice'] as $pid ) {
			try {
				if ( 'catalog_refresh_swatches' === $task ) {
					$extractor->index_single_product( $pid );
					if ( class_exists( '\\AuraShop_Card_Renderer' ) ) {
						$prod = wc_get_product( $pid );
						if ( $prod ) {
							\AuraShop_Card_Renderer::instance()->get_product_swatches_for_card( $prod );
						}
					}
				} else {
					$extractor->index_single_product( $pid );
				}
				$ok++;
			} catch ( \Throwable $e ) {
				$fail++;
			}
		}

		if ( $chunk['done'] ) {
			$extractor->purge_orphaned_rows();
			delete_transient( self::JOB_PREFIX . $job_id );
			if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
				Suites\AuraShop_Module::instance()->bump_cache_version();
			}
		}

		wp_send_json_success(
			array(
				'job_id'      => $job_id,
				'next_offset' => $chunk['processed'],
				'processed'   => $chunk['processed'],
				'total'       => $chunk['total'],
				'remaining'   => $chunk['remaining'],
				'percent'     => $chunk['percent'],
				'done'        => $chunk['done'],
				'chunk_ok'    => $ok,
				'chunk_fail'  => $fail,
				'elapsed_sec' => max( 1, time() - (int) $job['started_at'] ),
				'stats'       => $chunk['done'] && class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' )
					? Suites\AuraShop_Module::get_index_stats()
					: null,
			)
		);
	}

	/**
	 * Render interactive Chunked Batch Processing card UI (embeddable inside Smart Filter & Indexer).
	 */
	public static function render_batch_console(): void {
		$tasks = self::get_tasks_catalog();
		$nonce = wp_create_nonce( self::NONCE_ACTION );
		?>
		<section class="wsp-hub-card" id="wsp-batch-processor" data-wsp-batch-nonce="<?php echo esc_attr( $nonce ); ?>">
			<div class="wsp-hub-card-head">
				<div>
					<h2><?php esc_html_e( 'Chunked Batch Product Processor & Indexer', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Process thousands of products safely in background AJAX chunks with live progress tracking, zero PHP timeouts, and automatic orphan cleanup.', 'wsp-elementor-product' ); ?></p>
				</div>
				<span class="wsp-hub-status-pill is-ready"><?php esc_html_e( 'Zero-Timeout AJAX Queue', 'wsp-elementor-product' ); ?></span>
			</div>

			<div class="wsp-batch-controls">
				<div class="wsp-hub-field" style="flex:2 1 320px;">
					<label for="wsp_batch_task"><?php esc_html_e( 'Batch Operation', 'wsp-elementor-product' ); ?></label>
					<select id="wsp_batch_task" data-wsp-batch-task>
						<?php foreach ( $tasks as $tkey => $tmeta ) : ?>
							<option value="<?php echo esc_attr( $tkey ); ?>" data-desc="<?php echo esc_attr( $tmeta['desc'] ); ?>">
								<?php echo esc_html( $tmeta['title'] . ' (' . $tmeta['badge'] . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description" data-wsp-batch-desc><?php echo esc_html( reset( $tasks )['desc'] ); ?></p>
				</div>
				<div class="wsp-hub-field" style="flex:0 0 180px;">
					<label for="wsp_batch_size"><?php esc_html_e( 'Chunk Size', 'wsp-elementor-product' ); ?></label>
					<select id="wsp_batch_size" data-wsp-batch-size>
						<option value="25"><?php esc_html_e( '25 products / chunk (Safe)', 'wsp-elementor-product' ); ?></option>
						<option value="40" selected><?php esc_html_e( '40 products / chunk (Balanced)', 'wsp-elementor-product' ); ?></option>
						<option value="75"><?php esc_html_e( '75 products / chunk (Fast)', 'wsp-elementor-product' ); ?></option>
						<option value="120"><?php esc_html_e( '120 products / chunk (VPS)', 'wsp-elementor-product' ); ?></option>
					</select>
				</div>
				<div style="display:flex;align-items:flex-end;gap:8px;padding-bottom:6px;">
					<button type="button" class="button button-primary button-large" data-wsp-batch-start>
						<span class="dashicons dashicons-controls-play" style="vertical-align:text-bottom;"></span>
						<?php esc_html_e( 'Start Batch Job', 'wsp-elementor-product' ); ?>
					</button>
					<button type="button" class="button button-secondary button-large" data-wsp-batch-stop hidden>
						<?php esc_html_e( 'Stop', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</div>

			<div class="wsp-batch-progress-wrap" data-wsp-batch-progress hidden>
				<div class="wsp-batch-progress-head">
					<strong data-wsp-batch-status><?php esc_html_e( 'Preparing...', 'wsp-elementor-product' ); ?></strong>
					<span data-wsp-batch-pct>0%</span>
				</div>
				<div class="wsp-batch-bar-track">
					<div class="wsp-batch-bar-fill" data-wsp-batch-fill style="width:0%"></div>
				</div>
				<div class="wsp-batch-log" data-wsp-batch-log></div>
			</div>
		</section>
		<?php
	}
}
