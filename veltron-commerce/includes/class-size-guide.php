<?php
/**
 * Size guide & fit assistant (C5).
 *
 * Per-category (or per-product) measurement tables with unit conversion
 * (cm ↔ inch), plus a "what should I order?" helper that compares the shopper's
 * measurements against the table and returns the recommended size with a
 * confidence band. Tables support garments, rings, bracelets and shoe sizes.
 *
 * Shortcode: [veltron_size_guide] · [veltron_size_guide id="ring-size"]
 * Auto-appends a "Size guide" link to the product form when enabled.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Size_Guide {

	const MENU_SLUG = 'wsp-size-guide';
	const OPTION    = 'wsp_size_guides';
	const NONCE     = 'wsp_size_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 43 );
		add_shortcode( 'veltron_size_guide', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_size_guide', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_size_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_size_delete', array( __CLASS__, 'handle_delete' ) );
			add_action( 'admin_post_wsp_size_seed', array( __CLASS__, 'handle_seed' ) );
			return;
		}
		$cfg = self::config();
		if ( 'yes' === (string) $cfg['product_link'] ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_link' ), 28 );
		}
	}

	/**
	 * Config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		return Suite_Util::options(
			self::OPTION . '_cfg',
			array(
				'product_link' => 'yes',
				'link_label'   => __( 'Size guide & fit', 'wsp-elementor-product' ),
				'default_unit' => 'cm',
				'accent'       => '#ad8348',
			)
		);
	}

	/**
	 * Register admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Size Guide & Fit', 'wsp-elementor-product' ),
			__( 'Size Guide', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register assets.
	 */
	public static function register_assets(): void {
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-size-guide', WSP_PLUGIN_URL . 'assets/css/wsp-size-guide.css', array(), $ver );
		wp_register_script( 'wsp-size-guide', WSP_PLUGIN_URL . 'assets/js/wsp-size-guide.js', array(), $ver, true );
	}

	/**
	 * All guides.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function guides(): array {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * One guide by slug.
	 *
	 * @param string $slug Slug.
	 */
	public static function guide( string $slug ): ?array {
		$guides = self::guides();
		if ( isset( $guides[ $slug ] ) ) {
			return $guides[ $slug ];
		}
		foreach ( $guides as $guide ) {
			if ( ( $guide['id'] ?? '' ) === $slug ) {
				return $guide;
			}
		}
		return null;
	}

	/**
	 * Two starter guides with realistic measurement data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function templates(): array {
		return array(
			'ring-size' => array(
				'id'      => 'ring-size',
				'name'    => __( 'Ring size', 'wsp-elementor-product' ),
				'type'    => 'ring',
				'unit'    => 'mm',
				'columns' => array( __( 'Size', 'wsp-elementor-product' ), __( 'Inner diameter (mm)', 'wsp-elementor-product' ), __( 'Circumference (mm)', 'wsp-elementor-product' ) ),
				'rows'    => array(
					array( '46', '14.6', '45.9' ),
					array( '48', '15.3', '48.0' ),
					array( '50', '15.9', '50.0' ),
					array( '52', '16.5', '51.9' ),
					array( '54', '17.2', '54.0' ),
					array( '56', '17.8', '55.9' ),
					array( '58', '18.5', '58.1' ),
					array( '60', '19.1', '60.0' ),
					array( '62', '19.7', '61.9' ),
				),
				'measure' => __( 'Wrap a strip of paper around your finger, mark the join, and measure the length in millimetres — that is your circumference. Measure at the end of the day, when fingers are largest.', 'wsp-elementor-product' ),
				'fit_col' => 2,
			),
			'bracelet-size' => array(
				'id'      => 'bracelet-size',
				'name'    => __( 'Bracelet size', 'wsp-elementor-product' ),
				'type'    => 'bracelet',
				'unit'    => 'cm',
				'columns' => array( __( 'Size', 'wsp-elementor-product' ), __( 'Wrist (cm)', 'wsp-elementor-product' ), __( 'Bracelet length (cm)', 'wsp-elementor-product' ) ),
				'rows'    => array(
					array( 'S', '14–15', '16' ),
					array( 'M', '15–17', '18' ),
					array( 'L', '17–19', '20' ),
					array( 'XL', '19–21', '22' ),
				),
				'measure' => __( 'Measure your wrist just below the wrist bone with a soft tape, then add 2 cm for a comfortable fit (3 cm for a loose drape).', 'wsp-elementor-product' ),
				'fit_col' => 1,
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Shortcode.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'     => '',
				'button' => 'no',
				'label'  => '',
			),
			(array) $atts,
			'veltron_size_guide'
		);

		$id    = '' !== (string) $atts['id'] ? (string) $atts['id'] : self::guess_guide_id();
		$guide = '' !== $id ? self::guide( $id ) : null;
		if ( ! $guide ) {
			$all   = self::guides();
			$guide = reset( $all ) ?: null;
		}
		if ( ! $guide ) {
			return '';
		}

		wp_enqueue_style( 'wsp-size-guide' );
		wp_enqueue_script( 'wsp-size-guide' );

		$cfg   = self::config();
		$rows  = (array) ( $guide['rows'] ?? array() );
		$cols  = (array) ( $guide['columns'] ?? array() );
		$fit   = (int) ( $guide['fit_col'] ?? 1 );
		$table = array();
		foreach ( $rows as $row ) {
			$table[] = array_map( 'strval', (array) $row );
		}

		ob_start();
		?>
		<div class="wsp-size" data-wsp-size="<?php echo esc_attr( (string) wp_json_encode( array(
			'guide'   => (string) ( $guide['id'] ?? '' ),
			'rows'    => $table,
			'fitCol'  => $fit,
			'unit'    => (string) ( $guide['unit'] ?? 'cm' ),
			'strings' => array(
				'yourMeasure' => __( 'Your measurement', 'wsp-elementor-product' ),
				'find'        => __( 'Find my size', 'wsp-elementor-product' ),
				'recommend'   => __( 'We suggest size %s', 'wsp-elementor-product' ),
				'close'       => __( 'Between sizes? Take the larger one if you prefer a relaxed fit.', 'wsp-elementor-product' ),
				'invalid'     => __( 'Enter a number to get a recommendation.', 'wsp-elementor-product' ),
				'unitCm'      => __( 'cm', 'wsp-elementor-product' ),
				'unitIn'      => __( 'inch', 'wsp-elementor-product' ),
			),
		) ) ); ?>" data-guide="<?php echo esc_attr( (string) ( $guide['id'] ?? '' ) ); ?>"
			style="--wsp-size-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>">
			<?php if ( 'yes' === (string) $atts['button'] ) : ?>
				<button type="button" class="wsp-size-trigger"><?php echo esc_html( '' !== (string) $atts['label'] ? (string) $atts['label'] : (string) $cfg['link_label'] ); ?></button>
				<div class="wsp-size-modal" hidden>
					<div class="wsp-size-modal-backdrop" data-wsp-size-close></div>
					<div class="wsp-size-modal-body" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( (string) $guide['name'] ); ?>">
						<button type="button" class="wsp-size-modal-close" data-wsp-size-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">×</button>
			<?php endif; ?>

			<div class="wsp-size-inner">
				<h3 class="wsp-size-title"><?php echo esc_html( (string) ( $guide['name'] ?? '' ) ); ?></h3>

				<div class="wsp-size-tools">
					<div class="wsp-size-units" role="group" aria-label="<?php esc_attr_e( 'Units', 'wsp-elementor-product' ); ?>">
						<button type="button" class="is-on" data-wsp-unit="original"><?php echo esc_html( (string) ( $guide['unit'] ?? 'cm' ) ); ?></button>
						<button type="button" data-wsp-unit="alt"><?php echo esc_html( 'inch' === ( $guide['unit'] ?? 'cm' ) ? 'cm' : 'inch' ); ?></button>
					</div>
				</div>

				<div class="wsp-size-table-wrap">
					<table class="wsp-size-table">
						<thead>
							<tr>
								<?php foreach ( $cols as $col ) : ?>
									<th><?php echo esc_html( (string) $col ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<?php foreach ( (array) $row as $index => $cell ) : ?>
										<td data-col="<?php echo (int) $index; ?>" data-original="<?php echo esc_attr( (string) $cell ); ?>"><?php echo esc_html( (string) $cell ); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<form class="wsp-size-finder">
					<label>
						<span><?php esc_html_e( 'Your measurement', 'wsp-elementor-product' ); ?></span>
						<input type="number" step="0.1" min="1" name="measure" placeholder="<?php echo esc_attr( (string) ( $guide['unit'] ?? 'cm' ) ); ?>" />
					</label>
					<button type="submit"><?php esc_html_e( 'Find my size', 'wsp-elementor-product' ); ?></button>
				</form>
				<p class="wsp-size-result" role="status" aria-live="polite"></p>

				<?php if ( ! empty( $guide['measure'] ) ) : ?>
					<p class="wsp-size-note"><?php echo esc_html( (string) $guide['measure'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( 'yes' === (string) $atts['button'] ) : ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Guess the right guide for the current product from its categories.
	 */
	public static function guess_guide_id(): string {
		$guides = self::guides();
		if ( empty( $guides ) ) {
			return '';
		}
		$product_id = (int) get_queried_object_id();
		$terms      = $product_id > 0 ? wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) ) : array();
		$terms      = is_array( $terms ) ? $terms : array();
		foreach ( $guides as $id => $guide ) {
			$type = (string) ( $guide['type'] ?? '' );
			foreach ( $terms as $term ) {
				if ( '' !== $type && false !== strpos( (string) $term, $type ) ) {
					return (string) $id;
				}
			}
		}
		$first = array_key_first( $guides );
		return (string) $first;
	}

	/**
	 * "Size guide" link on the product page.
	 */
	public static function product_link(): void {
		if ( empty( self::guides() ) ) {
			return;
		}
		$cfg = self::config();
		wp_enqueue_style( 'wsp-size-guide' );
		wp_enqueue_script( 'wsp-size-guide' );
		$id = self::guess_guide_id();
		echo '<p class="wsp-size-link">' . self::shortcode( array( 'id' => $id, 'button' => 'yes' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save a guide.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$guides = self::guides();
		$id     = sanitize_key( Suite_Util::post_string( 'guide_id' ) );

		$cols = Suite_Util::post_string( 'columns', '' );
		$columns = array_values( array_filter( array_map( 'trim', explode( '|', $cols ) ) ) );
		if ( count( $columns ) < 2 ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}

		$rows = array();
		$raw  = isset( $_POST['rows'] ) ? (string) wp_unslash( $_POST['rows'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$cells = array_map( 'trim', explode( '|', $line ) );
			if ( count( $cells ) < 2 ) {
				continue;
			}
			$rows[] = array_slice( $cells, 0, count( $columns ) );
		}
		if ( empty( $rows ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}

		$guides[ $id ] = array(
			'id'      => '' !== $id ? $id : 'guide_' . substr( md5( microtime( true ) ), 0, 6 ),
			'name'    => Suite_Util::post_string( 'name', __( 'Size guide', 'wsp-elementor-product' ) ),
			'type'    => sanitize_key( Suite_Util::post_string( 'type', 'garment' ) ),
			'unit'    => in_array( Suite_Util::post_string( 'unit' ), array( 'cm', 'mm', 'inch' ), true ) ? Suite_Util::post_string( 'unit' ) : 'cm',
			'columns' => array_map( 'sanitize_text_field', $columns ),
			'rows'    => array_map( static function ( $row ) {
				return array_map( 'sanitize_text_field', $row );
			}, $rows ),
			'measure' => Suite_Util::post_textarea( 'measure' ),
			'fit_col' => max( 0, min( 4, Suite_Util::post_int( 'fit_col', 1 ) ) ),
		);

		update_option( self::OPTION, $guides, false );

		$cfg = self::config();
		$cfg['link_label']   = Suite_Util::post_string( 'link_label', (string) $cfg['link_label'] );
		$cfg['accent']       = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		$cfg['product_link'] = empty( $_POST['product_link'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		Suite_Util::store( self::OPTION . '_cfg', $cfg );

		Suite_Util::redirect( self::MENU_SLUG . '&guide=' . rawurlencode( (string) $guides[ $id ]['id'] ) );
	}

	/**
	 * Delete a guide.
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$guides = self::guides();
		unset( $guides[ sanitize_key( Suite_Util::post_string( 'guide_id' ) ) ] );
		update_option( self::OPTION, $guides, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Install starter guides.
	 */
	public static function handle_seed(): void {
		Suite_Util::guard_post( self::NONCE );
		$guides = self::guides();
		foreach ( self::templates() as $id => $guide ) {
			if ( ! isset( $guides[ $id ] ) ) {
				$guides[ $id ] = $guide;
			}
		}
		update_option( self::OPTION, $guides, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$guides   = self::guides();
		$cfg      = self::config();
		$guide_id = isset( $_GET['guide'] ) ? sanitize_key( wp_unslash( (string) $_GET['guide'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing  = '' !== $guide_id && isset( $guides[ $guide_id ] ) ? $guides[ $guide_id ] : null;
		$ver      = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Size Guide & Fit', 'wsp-elementor-product' ),
			__( 'Real measurement tables with unit conversion — and a finder that turns a tape measure into a recommended size.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-grid is-side">
			<div>
				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head">
						<h2 style="margin:0"><?php esc_html_e( 'Guides', 'wsp-elementor-product' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="wsp_size_seed" />
							<?php wp_nonce_field( self::NONCE ); ?>
							<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Install ring + bracelet templates', 'wsp-elementor-product' ); ?></button>
						</form>
					</div>
					<?php if ( empty( $guides ) ) : ?>
						<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No guides yet. Install the templates — they contain real measurement data you can edit.', 'wsp-elementor-product' ); ?></div></div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<thead><tr><th><?php esc_html_e( 'Guide', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'Type', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'Rows', 'wsp-elementor-product' ); ?></th><th></th></tr></thead>
							<tbody>
								<?php foreach ( $guides as $id => $guide ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) $guide['name'] ); ?></strong><span class="wsp-suite-hint">[veltron_size_guide id="<?php echo esc_attr( (string) $id ); ?>"]</span></td>
										<td><span class="wsp-suite-pill"><?php echo esc_html( (string) ( $guide['type'] ?? '' ) ); ?></span></td>
										<td class="is-num"><?php echo count( (array) $guide['rows'] ); ?></td>
										<td class="is-actions">
											<a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&guide=' . rawurlencode( (string) $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this guide?', 'wsp-elementor-product' ) ); ?>');">
												<input type="hidden" name="action" value="wsp_size_delete" />
												<input type="hidden" name="guide_id" value="<?php echo esc_attr( (string) $id ); ?>" />
												<?php wp_nonce_field( self::NONCE ); ?>
												<button type="submit" class="wsp-suite-btn is-danger">×</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'Table syntax', 'wsp-elementor-product' ); ?></h2>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Columns separated by “|”. One row per line, same number of columns. Numbers may contain ranges (14–15) — the finder reads the first number in each cell.', 'wsp-elementor-product' ); ?></p>
					<pre class="wsp-suite-code" style="display:block;padding:12px;white-space:pre-wrap">Size | Inner diameter (mm) | Circumference (mm)
46 | 14.6 | 45.9
48 | 15.3 | 48.0</pre>
				</div>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_size_save" />
					<input type="hidden" name="guide_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? '' ) ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php echo $editing ? esc_html__( 'Edit guide', 'wsp-elementor-product' ) : esc_html__( 'New guide', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Name', 'wsp-elementor-product' ), 'name', $editing['name'] ?? '' );
						Suite_Util::field(
							__( 'Type', 'wsp-elementor-product' ),
							'type',
							$editing['type'] ?? 'garment',
							array(
								'type'    => 'select',
								'options' => array(
									'garment'  => __( 'Garment (S/M/L)', 'wsp-elementor-product' ),
									'ring'     => __( 'Ring', 'wsp-elementor-product' ),
									'bracelet' => __( 'Bracelet', 'wsp-elementor-product' ),
									'shoe'     => __( 'Shoe', 'wsp-elementor-product' ),
								),
							)
						);
						Suite_Util::field(
							__( 'Unit', 'wsp-elementor-product' ),
							'unit',
							$editing['unit'] ?? 'cm',
							array(
								'type'    => 'select',
								'options' => array(
									'cm'   => 'cm',
									'mm'   => 'mm',
									'inch' => 'inch',
								),
							)
						);
						?>
						<label class="wsp-suite-field wsp-suite-field-full">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Columns (pipe separated)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="columns" value="<?php echo esc_attr( implode( ' | ', (array) ( $editing['columns'] ?? array( 'Size', 'Measurement' ) ) ) ); ?>" />
						</label>
						<label class="wsp-suite-field wsp-suite-field-full">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Rows', 'wsp-elementor-product' ); ?></span>
							<textarea name="rows" rows="8"><?php
							foreach ( (array) ( $editing['rows'] ?? array() ) as $row ) {
								echo esc_textarea( implode( ' | ', (array) $row ) . "\n" );
							}
							?></textarea>
						</label>
						<?php
						Suite_Util::field( __( 'Which column is the size?', 'wsp-elementor-product' ), 'fit_col', $editing['fit_col'] ?? 1, array( 'type' => 'number', 'min' => 0, 'max' => 4, 'hint' => __( '0 = first column. The finder reads this column to match measurements.', 'wsp-elementor-product' ) ) );
						?>
						<label class="wsp-suite-field wsp-suite-field-full">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Measuring note', 'wsp-elementor-product' ); ?></span>
							<textarea name="measure" rows="3"><?php echo esc_textarea( (string) ( $editing['measure'] ?? '' ) ); ?></textarea>
						</label>
						<?php
						Suite_Util::field( __( 'Product page link label', 'wsp-elementor-product' ), 'link_label', $cfg['link_label'] );
						Suite_Util::field( __( 'Accent', 'wsp-elementor-product' ), 'accent', $cfg['accent'], array( 'type' => 'color' ) );
						?>
					</div>
					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php Suite_Util::toggle( 'product_link', 'yes' === (string) $cfg['product_link'], __( 'Show the link on product pages', 'wsp-elementor-product' ) ); ?>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save guide', 'wsp-elementor-product' ) : esc_html__( 'Create guide', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
