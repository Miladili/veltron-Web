<?php
/**
 * Veltron Live Chat Desk — real-time human + AI customer conversations.
 *
 * A refresh-free admin inbox (long-poll / cursor based) with:
 *  - sound + desktop notifications for new customer messages and handoffs,
 *  - a live product picker inside the reply composer (image cards, add-to-chat),
 *  - "AI suggest" button that drafts a grounded answer for the agent,
 *  - AI product recommendations embedded into the outbound message,
 *  - visitor info panel (language, device, page, orders, RFM segment),
 *  - agent assignment, quick canned replies and conversation closing.
 *
 * Storage: `{prefix}wsp_ai_chat_sessions` + `{prefix}wsp_ai_chat_messages`.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Live_Chat {

	const MENU_SLUG      = 'wsp-ai-live-chat';
	const NONCE_ADMIN    = 'wsp_ai_chat_admin_nonce';
	const NONCE_VISITOR  = 'wsp_ai_chat_visitor_nonce';

	// Admin endpoints.
	const AJAX_ADMIN_POLL   = 'wsp_ai_chat_admin_poll';
	const AJAX_ADMIN_SEND   = 'wsp_ai_chat_admin_send';
	const AJAX_ADMIN_STATE  = 'wsp_ai_chat_admin_state';
	const AJAX_ADMIN_SEARCH = 'wsp_ai_chat_product_search';
	const AJAX_ADMIN_AI     = 'wsp_ai_chat_ai_draft';
	const AJAX_ADMIN_CLOSE  = 'wsp_ai_chat_close';
	const AJAX_ADMIN_READ   = 'wsp_ai_chat_mark_read';

	// Visitor endpoints.
	const AJAX_VISITOR_POLL = 'wsp_ai_chat_visitor_poll';
	const AJAX_VISITOR_SEND = 'wsp_ai_chat_visitor_send';
	const AJAX_VISITOR_OPEN = 'wsp_ai_chat_visitor_open';

	/**
	 * Language recorded on a session.
	 *
	 * @param int $session_id Session ID.
	 * @return string Two-letter code or ''.
	 */
	public static function session_lang( int $session_id ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lang = (string) $wpdb->get_var(
			$wpdb->prepare( 'SELECT lang FROM ' . self::table_sessions() . ' WHERE id = %d', $session_id )
		);
		return strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 30 );
			add_action( 'admin_post_wsp_livechat_save', array( __CLASS__, 'handle_save' ) );
			foreach ( array( self::AJAX_ADMIN_POLL, self::AJAX_ADMIN_SEND, self::AJAX_ADMIN_STATE, self::AJAX_ADMIN_SEARCH, self::AJAX_ADMIN_AI, self::AJAX_ADMIN_CLOSE, self::AJAX_ADMIN_READ ) as $action ) {
				add_action( 'wp_ajax_' . $action, array( __CLASS__, 'route_admin_ajax' ) );
			}
		}
		foreach ( array( self::AJAX_VISITOR_POLL, self::AJAX_VISITOR_SEND, self::AJAX_VISITOR_OPEN ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'route_visitor_ajax' ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, 'route_visitor_ajax' ) );
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 22 );
		add_shortcode( 'veltron_live_chat', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_live_chat', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating_widget' ), 70 );
	}

	/**
	 * Enabled?
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'ai_live_chat' ) ) {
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
		$saved = get_option( 'wsp_ai_livechat_config', array() );
		$defs  = array(
			'enabled'           => 'no',
			'agent_name'        => '',
			'agent_avatar'      => '',
			'working_hours'     => '24/7',
			'offline_message'   => '',
			'poll_interval'     => 3,
			'notify_sound'      => 'yes',
			'notify_desktop'    => 'yes',
			'auto_ai_first'     => 'yes',
			'ai_greeting'       => '',
			'visitor_typing'    => 'yes',
			'quick_replies'     => array(),
			'retention_days'    => 90,
			'allow_attachments' => 'no',
			'floating'          => 'no',
			'hide_on_cart_checkout' => 'yes',
			'email_transcript'  => 'no',
		);
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		foreach ( $saved as $k => $v ) {
			if ( array_key_exists( $k, $defs ) ) {
				$defs[ $k ] = $v;
			}
		}
		if ( '' === (string) $defs['offline_message'] ) {
			$defs['offline_message'] = __( 'We are currently away. Leave a message and we will reply by email.', 'wsp-elementor-product' );
		}
		if ( empty( $defs['quick_replies'] ) ) {
			$defs['quick_replies'] = array(
				__( 'Hi! How can I help you today?', 'wsp-elementor-product' ),
				__( 'Thank you! Your order ships within 24 hours.', 'wsp-elementor-product' ),
				__( 'Could you share your order number, please?', 'wsp-elementor-product' ),
				__( 'We accept returns within 30 days.', 'wsp-elementor-product' ),
			);
		}
		return $defs;
	}

	/* ---------------------------------------------------------------------
	 * Schema helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Sessions table.
	 */
	public static function table_sessions(): string {
		return AI_Core::sessions_table();
	}

	/**
	 * Messages table.
	 */
	public static function table_messages(): string {
		return AI_Core::messages_table();
	}

	/**
	 * Create (or resume) a visitor session and optionally store the first message.
	 *
	 * @param array<string, mixed> $args Session args (name,email,lang,channel,message,page_url).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create_session( array $args ) {
		global $wpdb;
		$email = sanitize_email( (string) ( $args['email'] ?? '' ) );
		$name  = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		$lang  = sanitize_key( (string) ( $args['lang'] ?? 'en' ) );
		$chan  = sanitize_key( (string) ( $args['channel'] ?? 'livechat' ) );
		$page  = esc_url_raw( (string) ( $args['page_url'] ?? '' ) );

		// Reuse an open session for the same email + channel within 12 hours.
		$existing = null;
		if ( '' !== $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM ' . self::table_sessions() . " WHERE customer_email = %s AND status = 'open' AND created_at > %s ORDER BY id DESC LIMIT 1",
					$email,
					gmdate( 'Y-m-d H:i:s', time() - 12 * HOUR_IN_SECONDS )
				),
				ARRAY_A
			);
		}

		if ( $existing ) {
			$session_id = (int) $existing['id'];
			$token      = (string) $existing['token'];
		} else {
			$token = wp_generate_password( 40, false, false );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				self::table_sessions(),
				array(
					'token'          => $token,
					'user_id'        => get_current_user_id(),
					'customer_name'  => $name,
					'customer_email' => $email,
					'customer_phone' => sanitize_text_field( (string) ( $args['phone'] ?? '' ) ),
					'lang'           => $lang,
					'channel'        => $chan,
					'status'         => 'open',
					'last_message_at' => gmdate( 'Y-m-d H:i:s' ),
					'page_url'       => $page,
					'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
			$session_id = (int) $wpdb->insert_id;
			if ( $session_id <= 0 ) {
				return new \WP_Error( 'wsp_chat_insert_failed', __( 'Could not start the conversation.', 'wsp-elementor-product' ) );
			}
			do_action( 'wsp_ai_chat_session_opened', $session_id, $args );
		}

		$first = isset( $args['message'] ) ? sanitize_textarea_field( (string) $args['message'] ) : '';
		if ( '' !== $first ) {
			self::add_message(
				$session_id,
				'user',
				$first,
				array(
					'lang'       => $lang,
					'page_url'   => $page,
					'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				)
			);
		}

		return array(
			'id'    => $session_id,
			'token' => $token,
		);
	}

	/**
	 * Insert a message row.
	 *
	 * @param int                       $session_id Session.
	 * @param string                    $role       user|agent|ai|system.
	 * @param string                    $content    Text.
	 * @param array<string, mixed>      $meta       Extra meta.
	 * @param array<int, array<string,mixed>> $products Product cards to attach.
	 * @return int Inserted ID.
	 */
	public static function add_message( int $session_id, string $role, string $content, array $meta = array(), array $products = array() ): int {
		global $wpdb;
		$role = in_array( $role, array( 'user', 'agent', 'ai', 'system' ), true ) ? $role : 'user';

		// Critical: sanitise hard, never trust markup from the client.
		$content = wp_kses_post( $content );
		$content = wp_check_invalid_utf8( $content );

		// Every message records the language it was written in, so the other
		// side can read it translated. Callers may pass one explicitly; agents
		// are assumed to write in their own admin locale; anything else falls
		// back to the session language and then the site language.
		$lang = sanitize_key( (string) ( $meta['lang'] ?? '' ) );
		if ( '' === $lang ) {
			if ( 'agent' === $role && get_current_user_id() > 0 ) {
				$lang = strtolower( substr( (string) get_user_locale( get_current_user_id() ), 0, 2 ) );
			}
			if ( '' === $lang ) {
				$session_lang = self::session_lang( $session_id );
				$lang         = '' !== $session_lang ? $session_lang : strtolower( substr( (string) get_locale(), 0, 2 ) );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table_messages(),
			array(
				'session_id' => $session_id,
				'role'       => $role,
				'content'    => $content,
				'products'   => empty( $products ) ? null : wp_json_encode( $products ),
				'agent_id'   => 'agent' === $role ? get_current_user_id() : 0,
				'lang'       => $lang,
				'meta'       => empty( $meta ) ? null : wp_json_encode( $meta ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;

		$unread_col = 'user' === $role ? 'unread_for_admin' : 'unread_for_user';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table_sessions() . " SET {$unread_col} = {$unread_col} + 1, last_message_at = %s WHERE id = %d",
				gmdate( 'Y-m-d H:i:s' ),
				$session_id
			)
		);

		do_action( 'wsp_ai_chat_message_added', $id, $session_id, $role, $content );
		return $id;
	}

	/**
	 * Fetch text messages for a session after a cursor.
	 *
	 * @param int $session_id Session.
	 * @param int $after_id   Last seen message ID.
	 * @param int $limit      Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function messages( int $session_id, int $after_id = 0, int $limit = 80 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, role, content, products, agent_id, lang, meta, created_at FROM ' . self::table_messages() . ' WHERE session_id = %d AND id > %d ORDER BY id ASC LIMIT %d',
				$session_id,
				$after_id,
				$limit
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$products = null;
			if ( ! empty( $r['products'] ) ) {
				$decoded = json_decode( (string) $r['products'], true );
				if ( is_array( $decoded ) ) {
					$products = array();
					foreach ( $decoded as $pid ) {
						$card = is_array( $pid ) ? $pid : AI_Catalog::card( (int) $pid );
						if ( ! empty( $card ) ) {
							$products[] = $card;
						}
					}
				}
			}
			$out[] = array(
				'id'       => (int) $r['id'],
				'role'     => (string) $r['role'],
				'content'  => (string) $r['content'],
				'products' => $products,
				'agent_id' => (int) $r['agent_id'],
				'lang'     => (string) $r['lang'],
				'meta'     => ! empty( $r['meta'] ) ? json_decode( (string) $r['meta'], true ) : null,
				'time'     => mysql2date( 'H:i', (string) $r['created_at'], false ),
				'iso'      => (string) $r['created_at'],
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Admin UI
	 * ------------------------------------------------------------------ */

	/**
	 * Number of open conversations that contain unread customer messages.
	 */
	public static function count_waiting(): int {
		global $wpdb;
		$table = self::table_sessions();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'open' AND unread_for_admin > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Register the submenu.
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
			__( 'AI Live Chat Desk', 'wsp-elementor-product' ),
			__( 'AI Live Chat Desk', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Register admin + frontend assets.
	 */
	public static function register_assets(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-ai-chat', WSP_PLUGIN_URL . 'assets/css/wsp-ai-chat.css', array(), $ver );
		wp_register_script( 'wsp-ai-chat', WSP_PLUGIN_URL . 'assets/js/wsp-ai-chat.js', array(), $ver, true );
	}

	/**
	 * Render the admin chat desk.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$cfg   = self::config();
		$ver   = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-ai-chat', WSP_PLUGIN_URL . 'assets/css/wsp-ai-chat.css', array(), $ver );
		wp_enqueue_script( 'wsp-ai-chat', WSP_PLUGIN_URL . 'assets/js/wsp-ai-chat.js', array(), $ver, true );
		global $wpdb;
		$sessions_table = self::table_sessions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$open_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sessions_table} WHERE status = 'open'" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unread_total = (int) $wpdb->get_var( "SELECT COALESCE(SUM(unread_for_admin),0) FROM {$sessions_table} WHERE status = 'open'" );

		$payload = array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( self::NONCE_ADMIN ),
			'actions'     => array(
				'poll'    => self::AJAX_ADMIN_POLL,
				'send'    => self::AJAX_ADMIN_SEND,
				'state'   => self::AJAX_ADMIN_STATE,
				'search'  => self::AJAX_ADMIN_SEARCH,
				'ai'      => self::AJAX_ADMIN_AI,
				'close'   => self::AJAX_ADMIN_CLOSE,
				'read'    => self::AJAX_ADMIN_READ,
			),
			'pollInterval' => max( 2, (int) $cfg['poll_interval'] ) * 1000,
			'sound'        => 'yes' === $cfg['notify_sound'],
			'desktop'      => 'yes' === $cfg['notify_desktop'],
			'quick'        => array_values( (array) $cfg['quick_replies'] ),
			'me'           => wp_get_current_user()->display_name,
			'openCount'    => $open_count,
			'unreadTotal'  => $unread_total,
			'strings'      => array(
				'empty'        => __( 'No conversations yet. New chats from the storefront concierge appear here instantly.', 'wsp-elementor-product' ),
				'select'       => __( 'Select a conversation to start replying.', 'wsp-elementor-product' ),
				'placeholder'  => __( 'Write a reply… (Shift + Enter for a new line)', 'wsp-elementor-product' ),
				'send'         => __( 'Send', 'wsp-elementor-product' ),
				'aiDraft'      => __( 'AI draft', 'wsp-elementor-product' ),
				'briefEmpty'   => __( 'Paste the customer request first.', 'wsp-elementor-product' ),
				'productPick'  => __( 'Attach products', 'wsp-elementor-product' ),
				'searchProd'   => __( 'Search products by name, SKU, description…', 'wsp-elementor-product' ),
				'attach'       => __( 'Attach', 'wsp-elementor-product' ),
				'close'        => __( 'Close chat', 'wsp-elementor-product' ),
				'reopen'       => __( 'Reopen', 'wsp-elementor-product' ),
				'newMsg'       => __( 'New message from', 'wsp-elementor-product' ),
				'handoff'      => __( 'Visitor requested a human', 'wsp-elementor-product' ),
				'online'       => __( 'Live', 'wsp-elementor-product' ),
				'closed'       => __( 'Closed', 'wsp-elementor-product' ),
				'typing'       => __( 'typing…', 'wsp-elementor-product' ),
				'noProducts'   => __( 'No matching products.', 'wsp-elementor-product' ),
				'order'        => __( 'Orders', 'wsp-elementor-product' ),
				'spent'        => __( 'Lifetime value', 'wsp-elementor-product' ),
				'segment'      => __( 'AI segment', 'wsp-elementor-product' ),
				'aiThinking'   => __( 'Drafting with AI…', 'wsp-elementor-product' ),
				'copied'       => __( 'Copied', 'wsp-elementor-product' ),
				'guest'        => __( 'Guest', 'wsp-elementor-product' ),
				'email'        => __( 'Email', 'wsp-elementor-product' ),
				'phone'        => __( 'Phone', 'wsp-elementor-product' ),
				'recent'       => __( 'Recent orders', 'wsp-elementor-product' ),
				'started'      => __( 'Started', 'wsp-elementor-product' ),
				'open'         => __( 'Open', 'wsp-elementor-product' ),
				'unread'       => __( 'unread', 'wsp-elementor-product' ),
				'error'        => __( 'Something went wrong. Please retry.', 'wsp-elementor-product' ),
			),
			'orderUrl' => admin_url( 'post.php?post=' ),
		);
		?>
		<div class="wrap wsp-hub-wrap wsp-ai-chat-admin" id="wsp-ai-chat-app"
			data-wsp-chat="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php endif; ?>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$saved = isset( $_GET['wsp_saved'] ) ? sanitize_key( wp_unslash( (string) $_GET['wsp_saved'] ) ) : '';
			if ( 'chat' === $saved ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Live chat settings saved.', 'wsp-elementor-product' ) . '</p></div>';
			}
			?>
			<details class="wac-settings"<?php echo 'yes' !== (string) $cfg['enabled'] ? ' open' : ''; ?>>
				<summary>
					<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
					<?php esc_html_e( 'Widget settings — turn the storefront chat on/off', 'wsp-elementor-product' ); ?>
					<span class="wac-state-pill <?php echo 'yes' === (string) $cfg['enabled'] ? 'is-on' : 'is-off'; ?>">
						<?php echo 'yes' === (string) $cfg['enabled'] ? esc_html__( 'Chat is ON', 'wsp-elementor-product' ) : esc_html__( 'Chat is OFF', 'wsp-elementor-product' ); ?>
					</span>
				</summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wac-settings-form">
					<input type="hidden" name="action" value="wsp_livechat_save" />
					<?php wp_nonce_field( 'wsp_livechat_nonce' ); ?>

					<div class="wac-settings-grid">
						<label class="wac-toggle">
							<input type="checkbox" name="enabled" value="yes" <?php checked( 'yes', (string) $cfg['enabled'] ); ?> />
							<span><strong><?php esc_html_e( 'Enable live chat', 'wsp-elementor-product' ); ?></strong>
							<em><?php esc_html_e( 'Master switch. When off, no widget, no bubble and no AJAX endpoints are exposed.', 'wsp-elementor-product' ); ?></em></span>
						</label>

						<label class="wac-toggle">
							<input type="checkbox" name="floating" value="yes" <?php checked( 'yes', (string) $cfg['floating'] ); ?> />
							<span><strong><?php esc_html_e( 'Show the floating bubble', 'wsp-elementor-product' ); ?></strong>
							<em><?php esc_html_e( 'A round chat button in the corner of every storefront page.', 'wsp-elementor-product' ); ?></em></span>
						</label>

						<label class="wac-toggle">
							<input type="checkbox" name="hide_on_cart_checkout" value="yes" <?php checked( 'yes', (string) $cfg['hide_on_cart_checkout'] ); ?> />
							<span><strong><?php esc_html_e( 'Hide on cart & checkout', 'wsp-elementor-product' ); ?></strong>
							<em><?php esc_html_e( 'Keeps the payment flow free of distractions.', 'wsp-elementor-product' ); ?></em></span>
						</label>

						<label class="wac-toggle">
							<input type="checkbox" name="notify_sound" value="yes" <?php checked( 'yes', (string) $cfg['notify_sound'] ); ?> />
							<span><strong><?php esc_html_e( 'Sound on new message', 'wsp-elementor-product' ); ?></strong>
							<em><?php esc_html_e( 'Plays a short tone on this desk when a visitor writes.', 'wsp-elementor-product' ); ?></em></span>
						</label>
					</div>

					<div class="wac-settings-fields">
						<p>
							<label for="wac-agent-name"><?php esc_html_e( 'Display name', 'wsp-elementor-product' ); ?></label>
							<input type="text" id="wac-agent-name" name="agent_name" value="<?php echo esc_attr( (string) $cfg['agent_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
						</p>
						<p>
							<label for="wac-agent-avatar"><?php esc_html_e( 'Avatar URL', 'wsp-elementor-product' ); ?></label>
							<input type="url" id="wac-agent-avatar" name="agent_avatar" value="<?php echo esc_attr( (string) $cfg['agent_avatar'] ); ?>" placeholder="https://" />
						</p>
						<p>
							<label for="wac-hours"><?php esc_html_e( 'Working hours', 'wsp-elementor-product' ); ?></label>
							<input type="text" id="wac-hours" name="working_hours" value="<?php echo esc_attr( (string) $cfg['working_hours'] ); ?>" placeholder="24/7" />
						</p>
						<p>
							<label for="wac-poll"><?php esc_html_e( 'Refresh interval (seconds)', 'wsp-elementor-product' ); ?></label>
							<input type="number" min="3" max="20" id="wac-poll" name="poll_interval" value="<?php echo esc_attr( (string) $cfg['poll_interval'] ); ?>" />
						</p>
						<p class="is-wide">
							<label for="wac-greeting"><?php esc_html_e( 'Greeting shown when the chat opens', 'wsp-elementor-product' ); ?></label>
							<textarea id="wac-greeting" name="ai_greeting" rows="2" placeholder="<?php esc_attr_e( 'Hello! Ask about a product, sizing, delivery or your order.', 'wsp-elementor-product' ); ?>"><?php echo esc_textarea( (string) $cfg['ai_greeting'] ); ?></textarea>
						</p>
						<p class="is-wide">
							<label for="wac-offline"><?php esc_html_e( 'Offline message', 'wsp-elementor-product' ); ?></label>
							<textarea id="wac-offline" name="offline_message" rows="2"><?php echo esc_textarea( (string) $cfg['offline_message'] ); ?></textarea>
						</p>
					</div>

					<p class="wac-settings-note">
						<?php esc_html_e( 'The chat also works without the bubble: place', 'wsp-elementor-product' ); ?>
						<code>[veltron_live_chat]</code>
						<?php esc_html_e( 'anywhere to embed an inline panel.', 'wsp-elementor-product' ); ?>
					</p>

					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save live chat settings', 'wsp-elementor-product' ); ?></button></p>
				</form>
			</details>

			<div class="wac-shell">
				<aside class="wac-sidebar">
					<div class="wac-sidebar-head">
						<h2><?php esc_html_e( 'Conversations', 'wsp-elementor-product' ); ?></h2>
						<span class="wac-live-dot" title="<?php esc_attr_e( 'Live', 'wsp-elementor-product' ); ?>"></span>
						<span class="wac-counts"></span>
					</div>
					<div class="wac-filter">
						<input type="search" class="wac-filter-input" placeholder="<?php esc_attr_e( 'Search name, email, message…', 'wsp-elementor-product' ); ?>" />
						<select class="wac-filter-status">
							<option value="open"><?php esc_html_e( 'Open', 'wsp-elementor-product' ); ?></option>
							<option value="closed"><?php esc_html_e( 'Closed', 'wsp-elementor-product' ); ?></option>
							<option value="all"><?php esc_html_e( 'All', 'wsp-elementor-product' ); ?></option>
						</select>
					</div>
					<div class="wac-list" aria-live="polite"></div>
				</aside>
				<section class="wac-main">
					<div class="wac-empty"><?php esc_html_e( 'Select a conversation to start replying.', 'wsp-elementor-product' ); ?></div>
					<div class="wac-thread" hidden>
						<header class="wac-thread-head">
							<div class="wac-visitor">
								<strong class="wac-visitor-name"></strong>
								<span class="wac-visitor-meta"></span>
							</div>
							<div class="wac-thread-actions">
								<button type="button" class="button wac-close-btn"><?php esc_html_e( 'Close chat', 'wsp-elementor-product' ); ?></button>
							</div>
						</header>
						<div class="wac-messages" role="log" aria-live="polite"></div>
						<div class="wac-compose">
							<div class="wac-quick"></div>
							<textarea class="wac-input" rows="3" placeholder="<?php esc_attr_e( 'Write a reply…', 'wsp-elementor-product' ); ?>"></textarea>
							<div class="wac-compose-bar">
								<button type="button" class="button wac-ai-btn">
									<span class="dashicons dashicons-superhero"></span> <?php esc_html_e( 'AI draft', 'wsp-elementor-product' ); ?>
								</button>
								<button type="button" class="button wac-brief-btn" title="<?php esc_attr_e( 'Describe the customer request and let the AI pick products', 'wsp-elementor-product' ); ?>">
									<span class="dashicons dashicons-clipboard"></span> <?php esc_html_e( 'From a brief', 'wsp-elementor-product' ); ?>
								</button>
								<button type="button" class="button wac-pick-btn">
									<span class="dashicons dashicons-products"></span> <?php esc_html_e( 'Attach products', 'wsp-elementor-product' ); ?>
								</button>
								<span class="wac-attached"></span>
								<button type="button" class="button button-primary wac-send"><?php esc_html_e( 'Send', 'wsp-elementor-product' ); ?></button>
							</div>
							<div class="wac-picker" hidden>
								<input type="search" class="wac-picker-input" placeholder="<?php esc_attr_e( 'Search products…', 'wsp-elementor-product' ); ?>" />
								<div class="wac-picker-results"></div>
							</div>
							<div class="wac-brief" hidden>
								<div class="wac-brief-head">
									<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
									<?php esc_html_e( 'Paste what the customer wants — the AI finds the products and writes the reply.', 'wsp-elementor-product' ); ?>
								</div>
								<textarea class="wac-brief-input" rows="3" placeholder="<?php esc_attr_e( 'e.g. “She wants a birthday gift under €100, prefers gold, needs it by Friday.”', 'wsp-elementor-product' ); ?>"></textarea>
								<div class="wac-brief-bar">
									<button type="button" class="button button-primary wac-brief-go"><?php esc_html_e( 'Suggest products & draft', 'wsp-elementor-product' ); ?></button>
									<button type="button" class="button wac-brief-cancel"><?php esc_html_e( 'Cancel', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</div>
					</div>
					<aside class="wac-context" hidden>
						<h3><?php esc_html_e( 'Visitor', 'wsp-elementor-product' ); ?></h3>
						<dl class="wac-context-list"></dl>
					</aside>
				</section>
			</div>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * AJAX routing
	 * ------------------------------------------------------------------ */

	/**
	 * Route admin AJAX actions with a single nonce + capability gate.
	 */
	public static function route_admin_ajax(): void {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		switch ( $action ) {
			case self::AJAX_ADMIN_POLL:
				self::ajax_admin_poll();
				break;
			case self::AJAX_ADMIN_SEND:
				self::ajax_admin_send();
				break;
			case self::AJAX_ADMIN_STATE:
				self::ajax_admin_state();
				break;
			case self::AJAX_ADMIN_SEARCH:
				self::ajax_admin_product_search();
				break;
			case self::AJAX_ADMIN_AI:
				self::ajax_admin_ai_draft();
				break;
			case self::AJAX_ADMIN_CLOSE:
				self::ajax_admin_close();
				break;
			case self::AJAX_ADMIN_READ:
				self::ajax_admin_mark_read();
				break;
			default:
				wp_send_json_error( array( 'message' => 'unknown_action' ), 400 );
		}
	}

	/**
	 * Route visitor AJAX actions (token-based auth, no WP user required).
	 */
	public static function route_visitor_ajax(): void {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Visitor endpoints authenticate through the session token, so they accept
		// both nonce-protected widget calls and token-only calls from injected tabs.
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['nonce'] ) ) : '';
		if ( '' !== $nonce && ! wp_verify_nonce( $nonce, self::NONCE_VISITOR ) ) {
			wp_send_json_error( array( 'message' => 'invalid_nonce' ), 403 );
		}
		switch ( $action ) {
			case self::AJAX_VISITOR_OPEN:
				self::ajax_visitor_open();
				break;
			case self::AJAX_VISITOR_POLL:
				self::ajax_visitor_poll();
				break;
			case self::AJAX_VISITOR_SEND:
				self::ajax_visitor_send();
				break;
			default:
				wp_send_json_error( array( 'message' => 'unknown_action' ), 400 );
		}
	}

	/**
	 * Validate a visitor token to a session row.
	 *
	 * @param string $token Session token.
	 * @return array<string, mixed>|null
	 */
	private static function session_from_token( string $token ): ?array {
		if ( strlen( $token ) < 20 ) {
			return null;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table_sessions() . ' WHERE token = %s LIMIT 1',
				$token
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	/**
	 * Admin: poll the session list + active thread.
	 */
	private static function ajax_admin_poll(): void {
		global $wpdb;
		$status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : 'open';
		$search   = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['search'] ) ) : '';
		$active   = absint( $_POST['active'] ?? 0 );
		$cursor   = absint( $_POST['cursor'] ?? 0 );
		$table    = self::table_sessions();
		$where    = array( '1=1' );
		$params   = array();
		if ( 'open' === $status || 'closed' === $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(customer_name LIKE %s OR customer_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY COALESCE(last_message_at, created_at) DESC LIMIT 60';
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql = $wpdb->prepare( $sql, $params );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		$sessions = array();
		foreach ( (array) $rows as $r ) {
			$last = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$last = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT content FROM ' . self::table_messages() . ' WHERE session_id = %d ORDER BY id DESC LIMIT 1',
					(int) $r['id']
				)
			);
			$sessions[] = array(
				'id'            => (int) $r['id'],
				'name'          => (string) ( $r['customer_name'] ? $r['customer_name'] : __( 'Guest', 'wsp-elementor-product' ) ),
				'email'         => (string) $r['customer_email'],
				'lang'          => (string) $r['lang'],
				'channel'       => (string) $r['channel'],
				'status'        => (string) $r['status'],
				'unread'        => (int) $r['unread_for_admin'],
				'last'          => wp_trim_words( wp_strip_all_tags( $last ), 14, '…' ),
				'last_at'       => (string) $r['last_message_at'],
				'ago'           => human_time_diff( strtotime( (string) $r['last_message_at'] . ' UTC' ) ),
			);
		}

		$messages = array();
		$session  = null;
		if ( $active > 0 ) {
			$session = self::session_row( $active );
			$messages = self::messages( $active, $cursor );
			// The agent reads the shopper's messages in the agent's own language.
			// Their own outbound text is left untouched so the thread still reads
			// as what was actually sent.
			$agent_lang = strtolower( substr( (string) get_user_meta( get_current_user_id(), 'locale', true ), 0, 2 ) );
			$agent_lang = '' !== $agent_lang ? $agent_lang : strtolower( substr( (string) get_locale(), 0, 2 ) );
			foreach ( $messages as $i => $m ) {
				if ( 'agent' === (string) ( $m['role'] ?? '' ) ) {
					continue;
				}
				$messages[ $i ] = self::localize_message( $m, $agent_lang );
			}
		}

		wp_send_json_success(
			array(
				'sessions' => $sessions,
				'messages' => $messages,
				'session'  => $session ? self::session_payload( $session ) : null,
				'time'     => time(),
			)
		);
	}

	/**
	 * Full session row by id.
	 *
	 * @param int $id Session ID.
	 * @return array<string, mixed>|null
	 */
	private static function session_row( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table_sessions() . ' WHERE id = %d', $id ),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	/**
	 * Hydrate a session with visitor context (orders, RFM, page, device).
	 *
	 * @param array<string, mixed> $r Session row.
	 * @return array<string, mixed>
	 */
	private static function session_payload( array $r ): array {
		$email = (string) $r['customer_email'];
		$orders = 0;
		$spent  = 0.0;
		$recent = array();
		if ( '' !== $email && function_exists( 'wc_get_orders' ) ) {
			$list = wc_get_orders(
				array(
					'billing_email' => $email,
					'limit'         => 5,
					'orderby'       => 'date',
					'order'         => 'DESC',
				)
			);
			foreach ( (array) $list as $o ) {
				$orders++;
				$spent += (float) $o->get_total();
				$recent[] = array(
					'id'     => $o->get_id(),
					'status' => wc_get_order_status_name( $o->get_status() ),
					'total'  => wp_strip_all_tags( $o->get_formatted_order_total() ),
					'date'   => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'Y-m-d' ) : '',
				);
			}
		}
		$rfm = class_exists( __NAMESPACE__ . '\\AI_RFM' ) ? AI_RFM::segment_for_email( $email ) : array();

		return array(
			'id'       => (int) $r['id'],
			'name'     => (string) $r['customer_name'],
			'email'    => $email,
			'phone'    => (string) $r['customer_phone'],
			'lang'     => (string) $r['lang'],
			'status'   => (string) $r['status'],
			'channel'  => (string) $r['channel'],
			'page'     => (string) $r['page_url'],
			'created'  => (string) $r['created_at'],
			'orders'   => $orders,
			'spent'    => wc_price( $spent ) ? wp_strip_all_tags( wc_price( $spent ) ) : '',
			'recent'   => $recent,
			'segment'  => (string) ( $rfm['segment'] ?? '' ),
			'rfm'      => $rfm,
		);
	}

	/**
	 * Admin: send a message (with optional attached products).
	 */
	private static function ajax_admin_send(): void {
		$session_id = absint( $_POST['session'] ?? 0 );
		$content    = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		$products   = isset( $_POST['products'] ) && is_array( $_POST['products'] ) ? array_map( 'absint', wp_unslash( $_POST['products'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( $session_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'invalid_session' ), 400 );
		}
		if ( '' === trim( $content ) && empty( $products ) ) {
			wp_send_json_error( array( 'message' => __( 'Write a message or attach a product.', 'wsp-elementor-product' ) ), 400 );
		}
		$session = self::session_row( $session_id );
		if ( ! $session ) {
			wp_send_json_error( array( 'message' => 'session_not_found' ), 404 );
		}
		$cards = array();
		foreach ( array_slice( $products, 0, 6 ) as $pid ) {
			$card = AI_Catalog::card( (int) $pid );
			if ( $card ) {
				$cards[] = $card;
			}
		}
		$id = self::add_message(
			$session_id,
			'agent',
			$content,
			array(
				'agent_name' => wp_get_current_user()->display_name,
				'lang'       => (string) $session['lang'],
			),
			$cards
		);
		do_action( 'wsp_ai_chat_agent_replied', $session_id, $id, $content );
		wp_send_json_success( array( 'id' => $id ) );
	}

	/**
	 * Admin: session payload refresh.
	 */
	private static function ajax_admin_state(): void {
		$session_id = absint( $_POST['session'] ?? 0 );
		$session    = self::session_row( $session_id );
		if ( ! $session ) {
			wp_send_json_error( array( 'message' => 'session_not_found' ), 404 );
		}
		wp_send_json_success( array( 'session' => self::session_payload( $session ) ) );
	}

	/**
	 * Admin: live product search for the picker.
	 */
	private static function ajax_admin_product_search(): void {
		$q = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['q'] ) ) : '';
		$items = AI_Catalog::suggest( $q, 14 );
		wp_send_json_success(
			array(
				'items' => array_map(
					static function ( $c ) {
						return array(
							'id'    => (int) $c['id'],
							'title' => (string) $c['title'],
							'image' => (string) $c['image'],
							'price' => wp_strip_all_tags( (string) $c['price_html'] ),
							'stock' => ! empty( $c['in_stock'] ),
						);
					},
					$items
				),
			)
		);
	}

	/**
	 * Admin: draft a reply with AI using the whole conversation as context.
	 */
	private static function ajax_admin_ai_draft(): void {
		$session_id = absint( $_POST['session'] ?? 0 );
		$session    = self::session_row( $session_id );
		if ( ! $session ) {
			wp_send_json_error( array( 'message' => 'session_not_found' ), 404 );
		}
		$history = self::messages( $session_id, 0, 40 );
		$last    = '';
		$transcript = array();
		foreach ( $history as $m ) {
			$transcript[] = array(
				'role'    => 'user' === $m['role'] ? 'user' : 'assistant',
				'content' => $m['content'],
			);
			if ( 'user' === $m['role'] ) {
				$last = $m['content'];
			}
		}
		// The agent can paste what the customer wrote elsewhere (Instagram, a
		// phone note) and ask for matching products without leaving the desk.
		$brief = isset( $_POST['brief'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['brief'] ) ) : '';
		$brief = mb_substr( trim( $brief ), 0, 800 );
		$query = '' !== $brief ? $brief : $last;

		$cards = array();
		if ( '' !== $query ) {
			$res   = AI_Catalog::search( $query, array( 'limit' => 6 ) );
			$cards = $res['items'];
		}
		$lang = (string) ( $session['lang'] ? $session['lang'] : wsp_detect_lang() );

		$internal = static function () use ( $query, $cards, $lang ) {
			// The fallback strings must be in the shopper's language too. $lang was
			// already resolved above and then ignored here, so a Persian shopper
			// with no AI engine got an English reply from the "multilingual" chat.
			$name = self::localise( __( 'Hi!', 'wsp-elementor-product' ), $lang );
			if ( empty( $cards ) ) {
				return array( 'text' => self::localise( __( 'Thanks for reaching out — could you tell me a bit more so I can help precisely?', 'wsp-elementor-product' ), $lang ) );
			}
			$lines = array( $name );
			foreach ( array_slice( $cards, 0, 3 ) as $c ) {
				$lines[] = '• ' . $c['title'] . ' — ' . wp_strip_all_tags( (string) $c['price_html'] );
			}
			return array( 'text' => implode( "\n", $lines ) );
		};

		$llm = AI_Core::complete(
			array(
				'module'      => 'chat_agent',
				'system'      => AI_Core::store_system_prompt(
					$lang,
					'You are drafting a reply for a HUMAN support agent. Write the exact message the agent can send. Be concise (max 60 words), warm, professional, no markdown, no placeholders. Only cite products from the catalog below.',
					true
				),
				'messages'    => $transcript,
				'prompt'      => 'Catalog candidates you may cite:' . "\n" . AI_Catalog::grounding( $cards ),
				'max_tokens'  => 260,
				'temperature' => 0.4,
				'cache_ttl'   => 0,
				'internal'    => $internal,
			)
		);
		$text = ! empty( $llm['ok'] ) ? trim( wp_strip_all_tags( (string) $llm['text'] ) ) : '';
		if ( '' === $text ) {
			$text = (string) ( call_user_func( $internal )['text'] ?? '' );
		}
		wp_send_json_success(
			array(
				'draft'    => $text,
				'products' => array_slice( $cards, 0, 3 ),
				'mode'     => (string) ( $llm['mode'] ?? 'internal' ),
			)
		);
	}

	/**
	 * Admin: close a conversation.
	 */
	private static function ajax_admin_close(): void {
		global $wpdb;
		$session_id = absint( $_POST['session'] ?? 0 );
		$status     = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : 'closed';
		$status     = in_array( $status, array( 'open', 'closed' ), true ) ? $status : 'closed';
		if ( $session_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'invalid_session' ), 400 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update( self::table_sessions(), array( 'status' => $status ), array( 'id' => $session_id ), array( '%s' ), array( '%d' ) );
		self::add_message( $session_id, 'system', 'closed' === $status ? __( 'Conversation closed.', 'wsp-elementor-product' ) : __( 'Conversation reopened.', 'wsp-elementor-product' ) );
		wp_send_json_success( array( 'status' => $status ) );
	}

	/**
	 * Admin: mark the active thread as read.
	 */
	private static function ajax_admin_mark_read(): void {
		global $wpdb;
		$session_id = absint( $_POST['session'] ?? 0 );
		if ( $session_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'invalid_session' ), 400 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update( self::table_sessions(), array( 'unread_for_admin' => 0 ), array( 'id' => $session_id ), array( '%d' ), array( '%d' ) );
		wp_send_json_success( array( 'ok' => true ) );
	}

	/* ---------------------------------------------------------------------
	 * Visitor endpoints
	 * ------------------------------------------------------------------ */

	/**
	 * Visitor: open a session (from the chat widget).
	 */
	private static function ajax_visitor_open(): void {
		if ( ! AI_Search::rate_limit_ok( 'chat_open', 8, 300 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many chats. Please wait a few minutes.', 'wsp-elementor-product' ) ), 429 );
		}
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		$session = self::create_session(
			array(
				'name'     => $name,
				'email'    => $email,
				'lang'     => wsp_detect_lang(),
				'channel'  => 'livechat',
				'message'  => $message,
				'page_url' => isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['page_url'] ) ) : '',
			)
		);
		if ( is_wp_error( $session ) ) {
			wp_send_json_error( array( 'message' => $session->get_error_message() ), 500 );
		}
		wp_send_json_success( $session );
	}

	/**
	 * Visitor: long-poll for agent replies.
	 */
	private static function ajax_visitor_poll(): void {
		$token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : '';
		$cursor   = absint( $_POST['cursor'] ?? 0 );
		$session  = self::session_from_token( $token );
		if ( ! $session ) {
			wp_send_json_error( array( 'message' => 'invalid_token' ), 403 );
		}
		$messages = self::messages( (int) $session['id'], $cursor );
		// The shopper reads in their own language, whatever the agent typed in.
		$messages = self::localize_thread( $messages, (string) ( $session['lang'] ? $session['lang'] : wsp_detect_lang() ) );
		wp_send_json_success(
			array(
				'messages' => $messages,
				'status'   => (string) $session['status'],
			)
		);
	}

	/**
	 * Translate a chat message for its reader, once, and remember the result.
	 *
	 * A German agent writing "Ihre Bestellung ist unterwegs" to a Persian
	 * shopper is noise. Every message therefore carries the language it was
	 * written in, and is served to each reader in their own language.
	 *
	 * Cost control, because this runs on every poll:
	 *  - the result is cached in the message's own `meta` column, so a message
	 *    is translated exactly once per target language, ever;
	 *  - short messages (no letters, or under 3 characters) are skipped;
	 *  - if the message is already in the reader's language nothing happens;
	 *  - the built-in engine answers instantly, so a shop with no API key still
	 *    gets translation, just at dictionary quality.
	 *
	 * @param array<string, mixed> $row    Message row.
	 * @param string               $target Reader's language.
	 * @return array<string, mixed> Row with `content` in the reader's language.
	 */
	public static function localize_message( array $row, string $target ): array {
		$text   = (string) ( $row['content'] ?? '' );
		$target = strtolower( substr( sanitize_key( $target ), 0, 5 ) );
		$source = strtolower( substr( sanitize_key( (string) ( $row['lang'] ?? '' ) ), 0, 5 ) );

		if ( '' === trim( $text ) || strlen( $text ) < 3 || '' === $target ) {
			return $row;
		}
		// Already readable by the target audience.
		if ( '' !== $source && $source === $target ) {
			return $row;
		}
		// Nothing to translate in pure numbers / emoji (tracking numbers, prices).
		if ( ! preg_match( '/\p{L}{2,}/u', $text ) ) {
			return $row;
		}

		$meta = array();
		if ( ! empty( $row['meta'] ) ) {
			$decoded = json_decode( (string) $row['meta'], true );
			if ( is_array( $decoded ) ) {
				$meta = $decoded;
			}
		}
		$cache = isset( $meta['i18n'] ) && is_array( $meta['i18n'] ) ? $meta['i18n'] : array();
		if ( isset( $cache[ $target ] ) && '' !== (string) $cache[ $target ] ) {
			$row['content'] = (string) $cache[ $target ];
			$row['translated'] = true;
			return $row;
		}

		$from = '' !== $source ? AI_Core::language_name( $source ) : 'the source language';
		$into = AI_Core::language_name( $target );

		$res = AI_Core::complete(
			array(
				'module'     => 'chat_translate',
				'system'     => 'You translate live-chat messages between a shop and its customer. Output the translation only, no quotes, no notes. Preserve order numbers, coupon codes, prices, product names and URLs exactly.',
				'prompt'     => "Translate this message from {$from} into {$into}:\n\n{$text}",
				'max_tokens' => 400,
				'temperature' => 0.2,
				'cache_ttl'  => WEEK_IN_SECONDS,
				'internal'   => static function () use ( $text, $target ) {
					if ( class_exists( __NAMESPACE__ . '\\AI_Copywriter' ) ) {
						return array( 'text' => (string) AI_Copywriter::translate_text( $text, $target ) );
					}
					return array( 'text' => $text );
				},
			)
		);

		$out = trim( (string) ( $res['text'] ?? '' ) );
		if ( '' === $out ) {
			return $row;
		}
		// Do not cache a non-answer (model echoed the prompt back).
		if ( strlen( $out ) > strlen( $text ) * 4 + 80 ) {
			return $row;
		}

		$cache[ $target ] = $out;
		$meta['i18n']     = $cache;
		$row['content']   = $out;
		$row['translated'] = true;

		// Persist so the next poll is free. The row is already sanitised by the
		// caller; only our own JSON goes back to the database.
		if ( ! empty( $row['id'] ) ) {
			global $wpdb;
			$args = array( 'meta' => (string) wp_json_encode( $meta ) );
			$wpdb->update( self::table_messages(), $args, array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) );
		}

		return $row;
	}

	/**
	 * Translate a whole thread into one reader's language.
	 *
	 * @param array<int, array<string, mixed>> $rows   Messages.
	 * @param string                           $target Language code.
	 * @return array<int, array<string, mixed>>
	 */
	public static function localize_thread( array $rows, string $target ): array {
		foreach ( $rows as $i => $row ) {
			$rows[ $i ] = self::localize_message( $row, $target );
		}
		return $rows;
	}

	/**
	 * Visitor: send a message.
	 */
	private static function ajax_visitor_send(): void {
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : '';
		$content = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		$session = self::session_from_token( $token );
		if ( ! $session ) {
			wp_send_json_error( array( 'message' => 'invalid_token' ), 403 );
		}
		if ( 'closed' === (string) $session['status'] ) {
			wp_send_json_error( array( 'message' => 'session_closed' ), 409 );
		}
		if ( ! AI_Search::rate_limit_ok( 'chat_send_' . (int) $session['id'], 30, 120 ) ) {
			wp_send_json_error( array( 'message' => __( 'Please slow down a little.', 'wsp-elementor-product' ) ), 429 );
		}
		$content = mb_substr( trim( $content ), 0, 1200 );
		if ( '' === $content ) {
			wp_send_json_error( array( 'message' => 'empty' ), 400 );
		}
		$id = self::add_message(
			(int) $session['id'],
			'user',
			$content,
			array( 'lang' => (string) $session['lang'] )
		);
		wp_send_json_success( array( 'id' => $id ) );
	}

	/**
	 * Scheduled cleanup (hooked to wsp_ai_session_cleanup).
	 */
	public static function cleanup_stale_sessions(): void {
		global $wpdb;
		$cfg  = self::config();
		$days = max( 7, (int) $cfg['retention_days'] );
		$cut  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$sess = self::table_sessions();
		$msg  = self::table_messages();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$sess} WHERE created_at < %s LIMIT 500", $cut ) );
		foreach ( (array) $ids as $sid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->delete( $msg, array( 'session_id' => (int) $sid ), array( '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->delete( $sess, array( 'id' => (int) $sid ), array( '%d' ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Storefront widget
	 * ------------------------------------------------------------------ */

	/**
	 * Is the floating bubble allowed on this request?
	 */
	private static function should_float(): bool {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || 'yes' !== (string) $cfg['floating'] ) {
			return false;
		}
		if ( ! self::is_enabled() ) {
			return false;
		}
		if ( 'yes' === (string) $cfg['hide_on_cart_checkout']
			&& function_exists( 'is_cart' ) && ( is_cart() || ( function_exists( 'is_checkout' ) && is_checkout() ) ) ) {
			return false;
		}
		// Display rules decide page, device, audience and hours.
		if ( class_exists( __NAMESPACE__ . '\\Display_Rules' ) && ! Display_Rules::allowed( 'ai_live_chat' ) ) {
			return false;
		}
		// Do not double up when the shortcode already put a widget on the page.
		return ! did_action( 'wsp_ai_livechat_rendered' );
	}

	/**
	 * Floating bubble in the footer.
	 */
	/**
	 * Localise a short fixed phrase for a shopper.
	 *
	 * Same two-layer approach as the concierge: the offline phrase table first
	 * for commodity sentences, the engine for anything it cannot reach.
	 *
	 * @param string $text Source.
	 * @param string $lang Language code.
	 */
	public static function localise( string $text, string $lang ): string {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( '' === $lang || 'en' === $lang ) {
			return $text;
		}
		if ( class_exists( __NAMESPACE__ . '\\AI_Copywriter' ) ) {
			$out = (string) AI_Copywriter::translate_text( $text, $lang );
			if ( '' !== $out && $out !== $text ) {
				return $out;
			}
		}
		return $text;
	}

	/**
	 * Widget copy in the shopper's language.
	 *
	 * These strings used to come from __(), which translates into the *admin's*
	 * locale. On a Persian admin panel with a German storefront every label in
	 * the chat widget — the launcher's accessible name, the placeholder, the
	 * start button, the error line — was Persian for German customers and English
	 * for everyone else. Same trap that was fixed in the reply payloads; the
	 * markup had not been fixed with them.
	 *
	 * A static dictionary rather than a round-trip: these are 15 short labels
	 * that appear on every page load, and an engine call per label would make
	 * opening the chat feel slow for a sentence we already know.
	 *
	 * @param string $lang Language code.
	 * @return array<string, string>
	 */
	public static function strings( string $lang ): array {
		$dict = array(
			'open'        => array( 'en' => 'Chat with us', 'de' => 'Chatten Sie mit uns', 'fr' => 'Discutez avec nous', 'fa' => 'با ما گفتگو کنید', 'ar' => 'تحدث معنا', 'nl' => 'Chat met ons', 'es' => 'Chatea con nosotros', 'it' => 'Chatta con noi', 'tr' => 'Bizimle sohbet edin' ),
			'openLabel'   => array( 'en' => 'Open live chat', 'de' => 'Live-Chat öffnen', 'fr' => 'Ouvrir le chat en direct', 'fa' => 'باز کردن چت زنده', 'ar' => 'افتح الدردشة المباشرة', 'nl' => 'Livechat openen', 'es' => 'Abrir chat en directo', 'it' => 'Apri la chat dal vivo', 'tr' => 'Canlı sohbeti aç' ),
			'placeholder' => array( 'en' => 'Write your message…', 'de' => 'Schreiben Sie Ihre Nachricht…', 'fr' => 'Écrivez votre message…', 'fa' => 'پیام خود را بنویسید…', 'ar' => 'اكتب رسالتك…', 'nl' => 'Schrijf je bericht…', 'es' => 'Escribe tu mensaje…', 'it' => 'Scrivi il tuo messaggio…', 'tr' => 'Mesajınızı yazın…' ),
			'send'        => array( 'en' => 'Send', 'de' => 'Senden', 'fr' => 'Envoyer', 'fa' => 'ارسال', 'ar' => 'إرسال', 'nl' => 'Verzenden', 'es' => 'Enviar', 'it' => 'Invia', 'tr' => 'Gönder' ),
			'intro'       => array( 'en' => 'Hello! Ask about a product, sizing, delivery or your order.', 'de' => 'Hallo! Fragen Sie nach einem Produkt, der Größe, der Lieferung oder Ihrer Bestellung.', 'fr' => 'Bonjour ! Posez vos questions sur un produit, les tailles, la livraison ou votre commande.', 'fa' => 'سلام! درباره محصول، سایز، ارسال یا سفارش خود بپرسید.', 'ar' => 'مرحبًا! اسأل عن منتج أو المقاس أو التوصيل أو طلبك.', 'nl' => 'Hallo! Vraag naar een product, maat, levering of je bestelling.', 'es' => '¡Hola! Pregunta por un producto, tallas, envío o tu pedido.', 'it' => 'Ciao! Chiedi di un prodotto, delle taglie, della consegna o del tuo ordine.', 'tr' => 'Merhaba! Ürün, beden, teslimat veya siparişiniz hakkında sorun.' ),
			'name'        => array( 'en' => 'Your name', 'de' => 'Ihr Name', 'fr' => 'Votre nom', 'fa' => 'نام شما', 'ar' => 'اسمك', 'nl' => 'Je naam', 'es' => 'Tu nombre', 'it' => 'Il tuo nome', 'tr' => 'Adınız' ),
			'email'       => array( 'en' => 'Your e-mail', 'de' => 'Ihre E-Mail', 'fr' => 'Votre e-mail', 'fa' => 'ایمیل شما', 'ar' => 'بريدك الإلكتروني', 'nl' => 'Je e-mail', 'es' => 'Tu email', 'it' => 'La tua email', 'tr' => 'E-postanız' ),
			'start'       => array( 'en' => 'Start the chat', 'de' => 'Chat starten', 'fr' => 'Démarrer le chat', 'fa' => 'شروع گفتگو', 'ar' => 'ابدأ الدردشة', 'nl' => 'Start de chat', 'es' => 'Iniciar el chat', 'it' => 'Avvia la chat', 'tr' => 'Sohbeti başlat' ),
			'close'       => array( 'en' => 'Close', 'de' => 'Schließen', 'fr' => 'Fermer', 'fa' => 'بستن', 'ar' => 'إغلاق', 'nl' => 'Sluiten', 'es' => 'Cerrar', 'it' => 'Chiudi', 'tr' => 'Kapat' ),
			'minimise'    => array( 'en' => 'Minimise', 'de' => 'Minimieren', 'fr' => 'Réduire', 'fa' => 'کوچک کردن', 'ar' => 'تصغير', 'nl' => 'Minimaliseren', 'es' => 'Minimizar', 'it' => 'Riduci a icona', 'tr' => 'Küçült' ),
			'sending'     => array( 'en' => 'Sending…', 'de' => 'Wird gesendet…', 'fr' => 'Envoi…', 'fa' => 'در حال ارسال…', 'ar' => 'جارٍ الإرسال…', 'nl' => 'Versturen…', 'es' => 'Enviando…', 'it' => 'Invio…', 'tr' => 'Gönderiliyor…' ),
			'error'       => array( 'en' => 'Something went wrong. Please try again.', 'de' => 'Etwas ist schiefgelaufen. Bitte erneut versuchen.', 'fr' => 'Une erreur est survenue. Réessayez.', 'fa' => 'خطایی رخ داد. دوباره تلاش کنید.', 'ar' => 'حدث خطأ. حاول مرة أخرى.', 'nl' => 'Er ging iets mis. Probeer het opnieuw.', 'es' => 'Algo salió mal. Inténtalo de nuevo.', 'it' => 'Qualcosa è andato storto. Riprova.', 'tr' => 'Bir şeyler ters gitti. Tekrar deneyin.' ),
			'ended'       => array( 'en' => 'This conversation is closed. Refresh to start a new one.', 'de' => 'Dieses Gespräch ist beendet. Laden Sie neu, um ein neues zu beginnen.', 'fr' => 'Cette conversation est fermée. Actualisez pour en démarrer une nouvelle.', 'fa' => 'این گفتگو بسته شده است. برای شروع گفتگوی تازه صفحه را نوسازی کنید.', 'ar' => 'أُغلقت هذه المحادثة. حدّث الصفحة لبدء محادثة جديدة.', 'nl' => 'Dit gesprek is gesloten. Vernieuw om een nieuw gesprek te starten.', 'es' => 'Esta conversación está cerrada. Recarga para iniciar otra.', 'it' => 'Questa conversazione è chiusa. Ricarica per iniziarne una nuova.', 'tr' => 'Bu sohbet kapandı. Yenisini başlatmak için sayfayı yenileyin.' ),
			'hours'       => array( 'en' => 'We reply during', 'de' => 'Wir antworten während', 'fr' => 'Nous répondons pendant', 'fa' => 'پاسخ‌گویی در', 'ar' => 'نرد خلال', 'nl' => 'Wij reageren tijdens', 'es' => 'Respondemos durante', 'it' => 'Rispondiamo durante', 'tr' => 'Şu saatlerde yanıtlıyoruz' ),
			'emailNeeded' => array( 'en' => 'Please enter your e-mail so we can reply.', 'de' => 'Bitte geben Sie Ihre E-Mail an, damit wir antworten können.', 'fr' => 'Saisissez votre e-mail pour que nous puissions répondre.', 'fa' => 'ایمیل خود را وارد کنید تا بتوانیم پاسخ دهیم.', 'ar' => 'أدخل بريدك الإلكتروني حتى نتمكن من الرد.', 'nl' => 'Vul je e-mail in zodat we kunnen antwoorden.', 'es' => 'Introduce tu email para que podamos responder.', 'it' => 'Inserisci la tua email così possiamo rispondere.', 'tr' => 'Yanıt verebilmemiz için e-postanızı girin.' ),
			'repliesDuring' => array( 'en' => 'Replies during %s', 'de' => 'Antwortet während %s', 'fr' => 'Répond pendant %s', 'fa' => 'پاسخ‌گویی در %s', 'ar' => 'يرد خلال %s', 'nl' => 'Reageert tijdens %s', 'es' => 'Responde durante %s', 'it' => 'Risponde durante %s', 'tr' => 'Şu saatlerde yanıtlar: %s' ),
		);
		$short = strtolower( substr( (string) $lang, 0, 2 ) );
		$out   = array();
		foreach ( $dict as $key => $tr ) {
			$out[ $key ] = $tr[ $short ] ?? $tr['en'];
		}
		return $out;
	}

	public static function render_floating_widget(): void {
		if ( is_admin() || ! self::should_float() ) {
			return;
		}
		// The concierge draws its own launcher on wp_footer priority 60. If both
		// are switched on the shopper sees two chat bubbles on top of each other
		// — the single most common support complaint about chat plugins. The
		// concierge wins because it also answers; the live-chat desk stays
		// reachable from inside it through the "talk to a human" handoff.
		if ( class_exists( __NAMESPACE__ . '\\AI_Concierge' ) ) {
			$concierge = AI_Concierge::config();
			if ( 'yes' === (string) ( $concierge['enabled'] ?? 'no' ) && 'yes' === (string) ( $concierge['floating'] ?? 'no' ) ) {
				return;
			}
		}
		self::render_widget( true );
	}

	/**
	 * Shortcode: [veltron_live_chat] — an inline chat panel.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || ! self::is_enabled() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'inline' => 'yes', 'title' => '' ), (array) $atts, 'veltron_live_chat' );
		ob_start();
		self::render_widget( false, (string) $atts['title'] );
		return (string) ob_get_clean();
	}

	/**
	 * Markup for the visitor widget.
	 *
	 * @param bool   $floating Floating bubble (bottom corner) or inline panel.
	 * @param string $title    Optional title override.
	 */
	public static function render_widget( bool $floating = true, string $title = '' ): void {
		$cfg = self::config();

		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-ai-chat-front', WSP_PLUGIN_URL . 'assets/css/wsp-ai-chat-front.css', array(), $ver );
		wp_enqueue_script( 'wsp-ai-chat-front', WSP_PLUGIN_URL . 'assets/js/wsp-ai-chat-front.js', array(), $ver, true );

		$heading = '' !== $title ? $title : ( '' !== (string) $cfg['agent_name'] ? (string) $cfg['agent_name'] : get_bloginfo( 'name' ) );
		$lang    = wsp_detect_lang();
		$t       = self::strings( $lang );

		$payload = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE_VISITOR ),
			'actions'  => array(
				'open' => self::AJAX_VISITOR_OPEN,
				'poll' => self::AJAX_VISITOR_POLL,
				'send' => self::AJAX_VISITOR_SEND,
			),
			'poll'     => max( 3, min( 20, (int) $cfg['poll_interval'] ) ) * 1000,
			'greeting' => (string) $cfg['ai_greeting'],
			'offline'  => (string) $cfg['offline_message'],
			'hours'    => (string) $cfg['working_hours'],
			'requireEmail' => 'yes' === (string) $cfg['require_email_handoff'],
			'pageUrl'  => home_url( add_query_arg( array() ) ),
			'lang'     => $lang,
			'strings'  => array(
				'title'       => $heading,
				'avatar'      => (string) $cfg['agent_avatar'],
				'open'        => $t['open'],
				'placeholder' => $t['placeholder'],
				'send'        => $t['send'],
				'intro'       => $t['intro'],
				'name'        => $t['name'],
				'email'       => $t['email'],
				'start'       => $t['start'],
				'close'       => $t['close'],
				'minimize'    => $t['minimise'],
				'sending'     => $t['sending'],
				'error'       => $t['error'],
				'ended'       => $t['ended'],
				'hours'       => $t['hours'],
				'emailNeeded' => $t['emailNeeded'],
			),
		);

		do_action( 'wsp_ai_livechat_rendered' );
		?>
		<div class="wsp-lc<?php echo $floating ? ' is-floating' : ' is-inline'; ?>"
			id="wsp-lc-<?php echo $floating ? 'float' : 'inline'; ?>"
			data-wsp-lc="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>">
			<?php if ( $floating ) : ?>
				<button type="button" class="wsp-lc-bubble" aria-label="<?php echo esc_attr( $t['openLabel'] ); ?>">
					<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z" fill="currentColor"/></svg>
					<span class="wsp-lc-bubble-dot" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<div class="wsp-lc-panel" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr( $heading ); ?>" <?php echo $floating ? 'hidden' : ''; ?>>
				<header class="wsp-lc-head">
					<?php if ( '' !== (string) $cfg['agent_avatar'] ) : ?>
						<img class="wsp-lc-avatar" src="<?php echo esc_url( (string) $cfg['agent_avatar'] ); ?>" alt="" width="34" height="34" />
					<?php else : ?>
						<span class="wsp-lc-avatar is-initial" aria-hidden="true"><?php echo esc_html( mb_substr( $heading, 0, 1 ) ); ?></span>
					<?php endif; ?>
					<div class="wsp-lc-who">
						<strong><?php echo esc_html( $heading ); ?></strong>
						<small><?php echo esc_html( sprintf( $t['repliesDuring'], (string) $cfg['working_hours'] ) ); ?></small>
					</div>
					<button type="button" class="wsp-lc-min" aria-label="<?php echo esc_attr( $t['minimise'] ); ?>">−</button>
				</header>
				<div class="wsp-lc-log" aria-live="polite"></div>
				<form class="wsp-lc-start">
					<p class="wsp-lc-intro"><?php echo esc_html( $t['intro'] ); ?></p>
					<input type="text" name="name" placeholder="<?php echo esc_attr( $t['name'] ); ?>" autocomplete="name" />
					<input type="email" name="email" placeholder="<?php echo esc_attr( $t['email'] ); ?>" autocomplete="email" />
					<button type="submit"><?php echo esc_html( $t['start'] ); ?></button>
				</form>
				<form class="wsp-lc-form" hidden>
					<textarea class="wsp-lc-input" rows="1" maxlength="1200" placeholder="<?php echo esc_attr( $t['placeholder'] ); ?>"></textarea>
					<button type="submit" class="wsp-lc-send" aria-label="<?php echo esc_attr( $t['send'] ); ?>">
						<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M2 21l21-9L2 3v7l15 2-15 2z" fill="currentColor"/></svg>
					</button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the widget settings.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( 'wsp_livechat_nonce' );

		$cfg = self::config();
		foreach ( array( 'enabled', 'floating', 'hide_on_cart_checkout', 'notify_sound', 'notify_desktop', 'auto_ai_first', 'visitor_typing', 'email_transcript', 'allow_attachments' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$cfg['agent_name']      = sanitize_text_field( wp_unslash( (string) ( $_POST['agent_name'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['agent_avatar']    = esc_url_raw( wp_unslash( (string) ( $_POST['agent_avatar'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['working_hours']   = sanitize_text_field( wp_unslash( (string) ( $_POST['working_hours'] ?? '24/7' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['poll_interval']   = max( 3, min( 20, absint( $_POST['poll_interval'] ?? 3 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['ai_greeting']     = sanitize_textarea_field( wp_unslash( (string) ( $_POST['ai_greeting'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['offline_message'] = sanitize_textarea_field( wp_unslash( (string) ( $_POST['offline_message'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		update_option( 'wsp_ai_livechat_config', $cfg );
		wp_safe_redirect( add_query_arg( 'wsp_saved', 'chat', admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
	}
}
