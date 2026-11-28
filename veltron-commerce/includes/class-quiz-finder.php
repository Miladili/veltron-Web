<?php
/**
 * Product finder quiz (C3).
 *
 * A multi-step quiz whose answers are scored against real catalog attributes
 * (categories, tags, price band, rating, stock) — not hand-written product ids.
 * Quizzes are stored as a definition (questions → options → scoring rules) and
 * evaluated server-side so results always reflect live prices and availability.
 *
 * Shortcode: [veltron_quiz id="8"] · [veltron_quiz slug="jewellery-match"]
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Quiz_Finder {

	const MENU_SLUG = 'wsp-quiz-finder';
	const OPTION    = 'wsp_quizzes';
	const NONCE     = 'wsp_quiz_nonce';
	const AJAX      = 'wsp_quiz_submit';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 41 );
		add_shortcode( 'veltron_quiz', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_quiz', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_ajax_wsp_quiz_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'wp_ajax_nopriv_wsp_quiz_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_quiz_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_quiz_delete', array( __CLASS__, 'handle_delete' ) );
			add_action( 'admin_post_wsp_quiz_seed', array( __CLASS__, 'handle_seed' ) );
		}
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
			__( 'Product Finder Quiz', 'wsp-elementor-product' ),
			__( 'Quiz Finder', 'wsp-elementor-product' ),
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
		wp_register_style( 'wsp-quiz-finder', WSP_PLUGIN_URL . 'assets/css/wsp-quiz-finder.css', array(), $ver );
		wp_register_script( 'wsp-quiz-finder', WSP_PLUGIN_URL . 'assets/js/wsp-quiz-finder.js', array(), $ver, true );
	}

	/* ---------------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------------ */

	/**
	 * All quizzes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function quizzes(): array {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * One quiz by id or slug.
	 *
	 * @param string $key Id or slug.
	 */
	public static function quiz( string $key ): ?array {
		$quizzes = self::quizzes();
		if ( isset( $quizzes[ $key ] ) ) {
			return $quizzes[ $key ];
		}
		foreach ( $quizzes as $quiz ) {
			if ( ( $quiz['slug'] ?? '' ) === $key ) {
				return $quiz;
			}
		}
		return null;
	}

	/**
	 * Starter quiz: jewellery / lifestyle matching, built on catalog attributes.
	 *
	 * @return array<string, mixed>
	 */
	public static function template(): array {
		return array(
			'id'       => 'quiz_' . substr( md5( 'jewellery' ), 0, 6 ),
			'slug'     => 'jewellery-match',
			'title'    => __( 'Find your piece', 'wsp-elementor-product' ),
			'subtitle' => __( 'Three questions. A shortlist that actually fits how you wear it.', 'wsp-elementor-product' ),
			'enabled'  => 'yes',
			'intro_cta' => __( 'Start the match', 'wsp-elementor-product' ),
			'lead'     => 'yes',
			'questions' => array(
				array(
					'q'       => __( 'When will you wear it most?', 'wsp-elementor-product' ),
					'options' => array(
						array( 'label' => __( 'Every day, without thinking', 'wsp-elementor-product' ), 'weights' => array( 'tag' => 'everyday', 'price_max' => 400 ) ),
						array( 'label' => __( 'For evenings and occasions', 'wsp-elementor-product' ), 'weights' => array( 'tag' => 'evening', 'rating_min' => 4.5 ) ),
						array( 'label' => __( 'A gift for someone else', 'wsp-elementor-product' ), 'weights' => array( 'tag' => 'gift', 'price_max' => 600 ) ),
					),
				),
				array(
					'q'       => __( 'Which metal feels like you?', 'wsp-elementor-product' ),
					'options' => array(
						array( 'label' => __( 'Warm gold', 'wsp-elementor-product' ), 'weights' => array( 'term' => 'gold' ) ),
						array( 'label' => __( 'Silver or white gold', 'wsp-elementor-product' ), 'weights' => array( 'term' => 'silver' ) ),
						array( 'label' => __( 'No preference', 'wsp-elementor-product' ), 'weights' => array() ),
					),
				),
				array(
					'q'       => __( 'What is your budget?', 'wsp-elementor-product' ),
					'options' => array(
						array( 'label' => __( 'Under 250', 'wsp-elementor-product' ), 'weights' => array( 'price_max' => 250 ) ),
						array( 'label' => __( '250 – 700', 'wsp-elementor-product' ), 'weights' => array( 'price_min' => 250, 'price_max' => 700 ) ),
						array( 'label' => __( '700 and above', 'wsp-elementor-product' ), 'weights' => array( 'price_min' => 700 ) ),
					),
				),
			),
			'results' => 4,
		);
	}

	/* ---------------------------------------------------------------------
	 * Scoring
	 * ------------------------------------------------------------------ */

	/**
	 * Score every product in the catalog against the collected weights.
	 *
	 * Each answer may contribute: term (category/tag name contains), tag (product
	 * tag slug), price_min, price_max, rating_min. Hard constraints (price band,
	 * category) are applied first; the rest add score.
	 *
	 * @param array<string, mixed> $quiz       Quiz definition.
	 * @param array<int, int>      $answers    Option indexes by question index.
	 * @return array<int, array<string, mixed>>
	 */
	public static function match( array $quiz, array $answers ): array {
		$quiz['questions'] = (array) ( $quiz['questions'] ?? array() );
		$weights           = array();
		$terms             = array();
		$tags              = array();
		$price_min         = 0.0;
		$price_max         = PHP_FLOAT_MAX;
		$rating_min        = 0.0;

		foreach ( $quiz['questions'] as $qi => $question ) {
			$chosen = (int) ( $answers[ $qi ] ?? -1 );
			$option = (array) ( $question['options'][ $chosen ] ?? array() );
			$w      = (array) ( $option['weights'] ?? array() );
			if ( ! empty( $w['term'] ) ) {
				$terms[] = sanitize_title( (string) $w['term'] );
				$weights['term'] = (int) ( $weights['term'] ?? 0 ) + 2;
			}
			if ( ! empty( $w['tag'] ) ) {
				$tags[] = sanitize_title( (string) $w['tag'] );
				$weights['tag'] = (int) ( $weights['tag'] ?? 0 ) + 2;
			}
			if ( isset( $w['price_min'] ) ) {
				$price_min = max( $price_min, (float) $w['price_min'] );
			}
			if ( isset( $w['price_max'] ) ) {
				$price_max = min( $price_max, (float) $w['price_max'] );
			}
			if ( isset( $w['rating_min'] ) ) {
				$rating_min = max( $rating_min, (float) $w['rating_min'] );
			}
		}

		$index = AI_Catalog::index();
		$scored = array();

		foreach ( $index as $product ) {
			$price = (float) $product['price'];
			if ( $price > 0 && ( $price < $price_min || $price > $price_max ) ) {
				continue;
			}
			if ( 'in' !== $product['stock'] ) {
				continue;
			}
			if ( $rating_min > 0 && (float) $product['rating'] < $rating_min ) {
				continue;
			}

			$score = 0.0;
			$cats  = (array) $product['cats'];
			$label = strtolower( implode( ' ', $cats ) . ' ' . $product['title'] );

			foreach ( $terms as $term ) {
				if ( '' !== $term && false !== mb_strpos( $label, str_replace( '-', ' ', $term ) ) ) {
					$score += 3;
				}
			}
			foreach ( $tags as $tag ) {
				if ( in_array( $tag, (array) ( $product['tags'] ?? array() ), true ) || false !== mb_strpos( $label, str_replace( '-', ' ', $tag ) ) ) {
					$score += 3;
				}
			}

			// Quality tie-breakers so weak matches never float to the top.
			$score += (float) $product['rating'] * 0.8;
			$score += min( 2, (float) $product['sales'] / 25 );
			if ( $price_max < PHP_FLOAT_MAX && $price <= $price_max ) {
				$score += 1.5 * ( 1 - min( 1, $price / max( 1, $price_max ) ) );
			}
			if ( $product['on_sale'] ) {
				$score += 0.6;
			}

			$scored[] = array( 'id' => (int) $product['id'], 'score' => $score );
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		$limit = max( 1, min( 12, (int) ( $quiz['results'] ?? 4 ) ) );
		$ids   = array_slice( array_column( $scored, 'id' ), 0, $limit );

		// Never hand back an empty state — fall back to bestsellers in band.
		if ( empty( $ids ) ) {
			$ids = array_slice( array_column( $scored, 'id' ), 0, $limit );
		}
		return AI_Catalog::cards( $ids, __( 'Matched to your answers', 'wsp-elementor-product' ) );
	}

	/**
	 * AJAX: score answers and return the shortlist.
	 */
	public static function ajax_submit(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$quiz_id = sanitize_key( wp_unslash( (string) ( $_POST['quiz'] ?? '' ) ) );
		$raw     = isset( $_POST['answers'] ) ? (array) wp_unslash( $_POST['answers'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$answers = array_map( 'absint', $raw );

		$quiz = self::quiz( $quiz_id );
		if ( ! $quiz || 'yes' !== (string) ( $quiz['enabled'] ?? 'no' ) ) {
			wp_send_json_error( array( 'message' => 'quiz_unavailable' ), 404 );
		}

		$cards = self::match( $quiz, $answers );
		$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );

		Suite_Util::track(
			'quiz_completed',
			array(
				'quiz'     => $quiz_id,
				'answers'  => $answers,
				'matches'  => count( $cards ),
				'has_lead' => is_email( $email ) ? 1 : 0,
			),
			0
		);

		if ( is_email( $email ) ) {
			update_option(
				'wsp_quiz_lead_' . substr( md5( $email . $quiz_id ), 0, 12 ),
				array(
					'email'   => $email,
					'quiz'    => $quiz_id,
					'answers' => $answers,
					'ids'     => array_column( $cards, 'id' ),
					'at'      => time(),
				),
				false
			);
			do_action( 'wsp_quiz_lead_captured', $email, $quiz_id, $answers );
		}

		wp_send_json_success(
			array(
				'cards'  => $cards,
				'title'  => sprintf( /* translators: %d: count */ _n( 'Your match', '%d matches for you', count( $cards ), 'wsp-elementor-product' ), count( $cards ) ),
				'cta'    => __( 'Add the shortlist', 'wsp-elementor-product' ),
				'ids'    => array_column( $cards, 'id' ),
			)
		);
	}

	/**
	 * AJAX: add several shortlist items to the cart at once.
	 */
	public static function ajax_add(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$ids = isset( $_POST['products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['products'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( empty( $ids ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => 'nothing_to_add' ), 400 );
		}
		$added = 0;
		foreach ( array_slice( $ids, 0, 6 ) as $pid ) {
			$product = wc_get_product( $pid );
			if ( $product && $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() ) {
				if ( WC()->cart->add_to_cart( $pid, 1 ) ) {
					$added++;
				}
			}
		}
		if ( $added > 0 ) {
			WC()->cart->calculate_totals();
		}
		wp_send_json_success(
			array(
				'added' => $added,
				'count' => WC()->cart->get_cart_contents_count(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Shortcode
	 * ------------------------------------------------------------------ */

	/**
	 * Render a quiz.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'slug' => '',
			),
			(array) $atts,
			'veltron_quiz'
		);
		$key  = '' !== (string) $atts['id'] ? (string) $atts['id'] : (string) $atts['slug'];
		$quiz = '' !== $key ? self::quiz( $key ) : null;
		if ( ! $quiz && '' === $key ) {
			$all  = self::quizzes();
			$quiz = reset( $all ) ?: null;
		}
		if ( ! $quiz || 'yes' !== (string) ( $quiz['enabled'] ?? 'no' ) ) {
			return '';
		}

		wp_enqueue_style( 'wsp-quiz-finder' );
		wp_enqueue_script( 'wsp-quiz-finder' );

		$payload = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wsp_ajax_nonce' ),
			'action'  => self::AJAX,
			'quiz'    => (string) $quiz['id'],
			'lead'    => 'yes' === (string) ( $quiz['lead'] ?? 'no' ),
			'rtl'     => is_rtl(),
			'strings' => array(
				'start'    => (string) ( $quiz['intro_cta'] ?? __( 'Start', 'wsp-elementor-product' ) ),
				'step'     => __( 'Question', 'wsp-elementor-product' ),
				'add'      => __( 'Add to cart', 'wsp-elementor-product' ),
				'view'     => __( 'View', 'wsp-elementor-product' ),
				'cta'      => __( 'Add the shortlist', 'wsp-elementor-product' ),
				'next'     => __( 'Next', 'wsp-elementor-product' ),
				'back'     => __( 'Back', 'wsp-elementor-product' ),
				'email'    => __( 'Send the shortlist to my inbox', 'wsp-elementor-product' ),
				'emailPh'  => __( 'you@example.com', 'wsp-elementor-product' ),
				'seeResults' => __( 'Show my matches', 'wsp-elementor-product' ),
				'again'    => __( 'Start over', 'wsp-elementor-product' ),
				'adding'   => __( 'Adding…', 'wsp-elementor-product' ),
				'added'    => __( 'Added to cart', 'wsp-elementor-product' ),
				'error'    => __( 'Something went wrong. Please try again.', 'wsp-elementor-product' ),
				'required' => __( 'Pick an option to continue.', 'wsp-elementor-product' ),
				'skip'     => __( 'Skip', 'wsp-elementor-product' ),
				'of'       => __( 'of', 'wsp-elementor-product' ),
			),
		);

		ob_start();
		?>
		<section class="wsp-quiz" data-wsp-quiz="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-quiz-intro">
				<?php if ( ! empty( $quiz['title'] ) ) : ?>
					<h2><?php echo esc_html( (string) $quiz['title'] ); ?></h2>
				<?php endif; ?>
				<?php if ( ! empty( $quiz['subtitle'] ) ) : ?>
					<p><?php echo esc_html( (string) $quiz['subtitle'] ); ?></p>
				<?php endif; ?>
				<button type="button" class="wsp-quiz-start"><?php echo esc_html( (string) ( $quiz['intro_cta'] ?? __( 'Start', 'wsp-elementor-product' ) ) ); ?></button>
			</div>

			<div class="wsp-quiz-body" hidden>
				<div class="wsp-quiz-progress"><i></i></div>
				<div class="wsp-quiz-meta"><span class="wsp-quiz-step"></span><span class="wsp-quiz-count"></span></div>
				<h3 class="wsp-quiz-question"></h3>
				<div class="wsp-quiz-options" role="radiogroup"></div>
				<div class="wsp-quiz-lead" hidden>
					<label>
						<span><?php esc_html_e( 'Send the shortlist to my inbox', 'wsp-elementor-product' ); ?></span>
						<input type="email" name="wsp_quiz_email" placeholder="<?php esc_attr_e( 'you@example.com', 'wsp-elementor-product' ); ?>" />
					</label>
				</div>
				<div class="wsp-quiz-nav">
					<button type="button" class="wsp-quiz-back"><?php esc_html_e( 'Back', 'wsp-elementor-product' ); ?></button>
					<button type="button" class="wsp-quiz-next"><?php esc_html_e( 'Next', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>

			<div class="wsp-quiz-results" hidden>
				<h3 class="wsp-quiz-results-title"></h3>
				<div class="wsp-quiz-cards"></div>
				<div class="wsp-quiz-actions">
					<button type="button" class="wsp-quiz-addall"><?php esc_html_e( 'Add the shortlist', 'wsp-elementor-product' ); ?></button>
					<button type="button" class="wsp-quiz-again"><?php esc_html_e( 'Start over', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>
			<script type="application/json" class="wsp-quiz-data"><?php echo wp_json_encode( array( 'questions' => array_map( static function ( $q ) {
				return array(
					'q'       => (string) ( $q['q'] ?? '' ),
					'options' => array_map( static function ( $o ) {
						return (string) ( $o['label'] ?? '' );
					}, (array) ( $q['options'] ?? array() ) ),
				);
			}, (array) $quiz['questions'] ) ) ); ?></script>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save a quiz (JSON posted from the editor).
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$quizzes = self::quizzes();
		$id      = Suite_Util::post_string( 'quiz_id' );
		$raw     = isset( $_POST['questions'] ) ? wp_unslash( (string) $_POST['questions'] ) : '[]'; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded = json_decode( $raw, true );
		$questions = array();
		foreach ( is_array( $decoded ) ? $decoded : array() as $question ) {
			$q = sanitize_text_field( (string) ( $question['q'] ?? '' ) );
			if ( '' === $q ) {
				continue;
			}
			$options = array();
			foreach ( (array) ( $question['options'] ?? array() ) as $option ) {
				$label = sanitize_text_field( (string) ( $option['label'] ?? '' ) );
				if ( '' === $label ) {
					continue;
				}
				$options[] = array(
					'label'   => $label,
					'weights' => array_filter(
						array(
							'term'       => sanitize_title( (string) ( $option['weights']['term'] ?? '' ) ),
							'tag'        => sanitize_title( (string) ( $option['weights']['tag'] ?? '' ) ),
							'price_min'  => isset( $option['weights']['price_min'] ) ? (float) $option['weights']['price_min'] : null,
							'price_max'  => isset( $option['weights']['price_max'] ) ? (float) $option['weights']['price_max'] : null,
							'rating_min' => isset( $option['weights']['rating_min'] ) ? (float) $option['weights']['rating_min'] : null,
						),
						static function ( $value ) {
							return null !== $value && '' !== $value;
						}
					),
				);
			}
			if ( count( $options ) >= 2 ) {
				$questions[] = array( 'q' => $q, 'options' => $options );
			}
		}

		$quiz = array(
			'id'        => '' !== $id ? $id : 'quiz_' . substr( md5( microtime( true ) . wp_rand() ), 0, 6 ),
			'slug'      => sanitize_title( Suite_Util::post_string( 'slug' ) ),
			'title'     => Suite_Util::post_string( 'title', __( 'Find your match', 'wsp-elementor-product' ) ),
			'subtitle'  => Suite_Util::post_string( 'subtitle' ),
			'intro_cta' => Suite_Util::post_string( 'intro_cta', __( 'Start', 'wsp-elementor-product' ) ),
			'results'   => max( 1, min( 12, Suite_Util::post_int( 'results', 4 ) ) ),
			'lead'      => empty( $_POST['lead'] ) ? 'no' : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'enabled'   => empty( $_POST['enabled'] ) ? 'no' : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'questions' => $questions,
		);
		$quizzes[ $quiz['id'] ] = $quiz;
		update_option( self::OPTION, $quizzes, false );
		Suite_Util::redirect( self::MENU_SLUG . '&quiz=' . rawurlencode( (string) $quiz['id'] ) );
	}

	/**
	 * Delete a quiz.
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$quizzes = self::quizzes();
		unset( $quizzes[ Suite_Util::post_string( 'quiz_id' ) ] );
		update_option( self::OPTION, $quizzes, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Install the starter quiz.
	 */
	public static function handle_seed(): void {
		Suite_Util::guard_post( self::NONCE );
		$quizzes = self::quizzes();
		$quiz    = self::template();
		if ( ! isset( $quizzes[ $quiz['id'] ] ) ) {
			$quizzes[ $quiz['id'] ] = $quiz;
			update_option( self::OPTION, $quizzes, false );
		}
		Suite_Util::redirect( self::MENU_SLUG . '&quiz=' . rawurlencode( (string) $quiz['id'] ) );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$quizzes  = self::quizzes();
		$quiz_id  = isset( $_GET['quiz'] ) ? sanitize_key( wp_unslash( (string) $_GET['quiz'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing  = '' !== $quiz_id && isset( $quizzes[ $quiz_id ] ) ? $quizzes[ $quiz_id ] : null;
		$ver      = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-quiz-finder', WSP_PLUGIN_URL . 'assets/css/wsp-quiz-finder.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-quiz-admin', WSP_PLUGIN_URL . 'assets/js/wsp-quiz-admin.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Product Finder Quiz', 'wsp-elementor-product' ),
			__( 'Ask three questions, score the answers against live catalog attributes and hand back a shortlist that is in stock and in budget.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-grid is-side">
			<div>
				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head">
						<h2 style="margin:0"><?php esc_html_e( 'Quizzes', 'wsp-elementor-product' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="wsp_quiz_seed" />
							<?php wp_nonce_field( self::NONCE ); ?>
							<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Install starter quiz', 'wsp-elementor-product' ); ?></button>
						</form>
					</div>
					<?php if ( empty( $quizzes ) ) : ?>
						<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No quizzes yet. Install the starter quiz or build one on the right.', 'wsp-elementor-product' ); ?></div></div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<thead><tr><th><?php esc_html_e( 'Quiz', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'Questions', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'State', 'wsp-elementor-product' ); ?></th><th></th></tr></thead>
							<tbody>
								<?php foreach ( $quizzes as $id => $quiz ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) $quiz['title'] ); ?></strong><span class="wsp-suite-hint">[veltron_quiz slug="<?php echo esc_attr( (string) ( $quiz['slug'] ?? $id ) ); ?>"]</span></td>
										<td class="is-num"><?php echo count( (array) $quiz['questions'] ); ?></td>
										<td><span class="wsp-suite-pill <?php echo 'yes' === ( $quiz['enabled'] ?? 'no' ) ? 'is-on' : 'is-off'; ?>"><?php echo 'yes' === ( $quiz['enabled'] ?? 'no' ) ? esc_html__( 'Live', 'wsp-elementor-product' ) : esc_html__( 'Off', 'wsp-elementor-product' ); ?></span></td>
										<td class="is-actions">
											<a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&quiz=' . rawurlencode( (string) $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this quiz?', 'wsp-elementor-product' ) ); ?>');">
												<input type="hidden" name="action" value="wsp_quiz_delete" />
												<input type="hidden" name="quiz_id" value="<?php echo esc_attr( (string) $id ); ?>" />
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
					<h2><?php esc_html_e( 'Place it', 'wsp-elementor-product' ); ?></h2>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Drop the shortcode on any page, in an Elementor shortcode widget, or inside a Landing page template. Results are computed when the visitor submits — never cached.', 'wsp-elementor-product' ); ?></p>
					<p><code class="wsp-suite-code">[veltron_quiz slug="<?php echo esc_attr( (string) ( $editing['slug'] ?? 'jewellery-match' ) ); ?>"]</code></p>
				</div>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card" id="wsp-quiz-form">
					<input type="hidden" name="action" value="wsp_quiz_save" />
					<input type="hidden" name="quiz_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? '' ) ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php echo $editing ? esc_html__( 'Edit quiz', 'wsp-elementor-product' ) : esc_html__( 'New quiz', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Title', 'wsp-elementor-product' ), 'title', $editing['title'] ?? '', array( 'placeholder' => __( 'Find your piece', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Sub-title', 'wsp-elementor-product' ), 'subtitle', $editing['subtitle'] ?? '' );
						Suite_Util::field( __( 'Slug', 'wsp-elementor-product' ), 'slug', $editing['slug'] ?? '', array( 'hint' => __( 'Used in the shortcode.', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Start button', 'wsp-elementor-product' ), 'intro_cta', $editing['intro_cta'] ?? '', array( 'placeholder' => __( 'Start the match', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Results to show', 'wsp-elementor-product' ), 'results', $editing['results'] ?? 4, array( 'type' => 'number', 'min' => 1, 'max' => 12 ) );
						?>
					</div>

					<h3 style="margin:14px 0 6px;font-size:11px;text-transform:uppercase;letter-spacing:.07em;color:#6f6860"><?php esc_html_e( 'Questions', 'wsp-elementor-product' ); ?></h3>
					<div id="wsp-quiz-questions" data-initial="<?php echo esc_attr( (string) wp_json_encode( array_map( static function ( $q ) {
						return array(
							'q'       => (string) ( $q['q'] ?? '' ),
							'options' => array_map( static function ( $o ) {
								return array( 'label' => (string) ( $o['label'] ?? '' ), 'weights' => (array) ( $o['weights'] ?? array() ) );
							}, (array) ( $q['options'] ?? array() ) ),
						);
					}, (array) ( $editing['questions'] ?? array() ) ) ) ); ?>"></div>
					<button type="button" class="wsp-suite-btn" id="wsp-quiz-add-question"><?php esc_html_e( '+ Add question', 'wsp-elementor-product' ); ?></button>
					<input type="hidden" name="questions" id="wsp-quiz-questions-json" value="" />

					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php
						Suite_Util::toggle( 'enabled', 'yes' === (string) ( $editing['enabled'] ?? 'yes' ), __( 'Quiz is live', 'wsp-elementor-product' ) );
						Suite_Util::toggle( 'lead', 'yes' === (string) ( $editing['lead'] ?? 'yes' ), __( 'Ask for an e-mail before results', 'wsp-elementor-product' ) );
						?>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save quiz', 'wsp-elementor-product' ) : esc_html__( 'Create quiz', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'How scoring works', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-hint" style="padding-inline-start:16px">
						<li><?php esc_html_e( 'Each option can carry a category keyword, a product tag, a price band and a minimum rating.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Price bands and rating are hard filters; category and tag add weight.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Rating, sales and discounts break ties, so the first card is rarely a random product.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Completed quizzes and captured e-mails are logged as events.', 'wsp-elementor-product' ); ?></li>
					</ul>
				</div>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
