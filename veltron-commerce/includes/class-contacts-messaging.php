<?php
/**
 * Contacts Directory & Direct Email / SMS / WhatsApp Messaging Studio.
 *
 * Collects customer & visitor contacts automatically from contact inquiries,
 * WooCommerce orders, price-drop alerts, and product comments/reviews, while
 * allowing manual contact creation and direct Email / SMS / WhatsApp dispatch.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Contacts_Messaging {

	const MENU_SLUG          = 'wsp-contacts-messaging';
	const DB_VER_OPT         = 'wsp_contacts_db_ver';
	const DB_VERSION         = '1.0.0';
	const NONCE_ADMIN        = 'wsp_cm_admin_nonce';
	const NONCE_FRONT        = 'wsp_cm_front_nonce';
	const AJAX_SEND          = 'wsp_cm_send_message';
	const AJAX_STATUS        = 'wsp_cm_mark_status';
	const AJAX_ADD           = 'wsp_cm_add_contact';
	const AJAX_DELETE        = 'wsp_cm_delete_contact';
	const AJAX_SYNC          = 'wsp_cm_sync_sources';
	const AJAX_FRONT_SUBMIT  = 'wsp_submit_contact_message';

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 7 );
		add_shortcode( 'wsp_contact_form', array( __CLASS__, 'render_contact_form_shortcode' ) );

		// Capture frontend visitor messages / inquiries even without login.
		add_action( 'wp_ajax_' . self::AJAX_FRONT_SUBMIT, array( __CLASS__, 'ajax_frontend_submit' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_FRONT_SUBMIT, array( __CLASS__, 'ajax_frontend_submit' ) );

		// Auto-capture new comments & orders softly when they include messages/contact details.
		add_action( 'wp_insert_comment', array( __CLASS__, 'on_comment_inserted' ), 20, 2 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'on_new_order_capture' ), 25, 1 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 28 );
			add_action( 'wp_ajax_' . self::AJAX_SEND, array( __CLASS__, 'ajax_admin_send_message' ) );
			add_action( 'wp_ajax_' . self::AJAX_STATUS, array( __CLASS__, 'ajax_admin_mark_status' ) );
			add_action( 'wp_ajax_' . self::AJAX_ADD, array( __CLASS__, 'ajax_admin_add_contact' ) );
			add_action( 'wp_ajax_' . self::AJAX_DELETE, array( __CLASS__, 'ajax_admin_delete_contact' ) );
			add_action( 'wp_ajax_' . self::AJAX_SYNC, array( __CLASS__, 'ajax_admin_sync_sources' ) );
		}
	}

	/**
	 * Contacts & messages SQL table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_contacts_messages';
	}

	/**
	 * Check whether the Contacts & Messaging module is enabled.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'contacts_messaging' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Install or upgrade SQL schema when version changes.
	 */
	public static function maybe_install_schema( bool $force = false ): void {
		if ( ! $force && get_option( self::DB_VER_OPT ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			contact_name varchar(160) NOT NULL DEFAULT '',
			contact_email varchar(190) NOT NULL DEFAULT '',
			contact_phone varchar(60) NOT NULL DEFAULT '',
			lang varchar(12) NOT NULL DEFAULT 'en',
			source varchar(40) NOT NULL DEFAULT 'manual',
			subject varchar(255) NOT NULL DEFAULT '',
			message text NOT NULL,
			status varchar(24) NOT NULL DEFAULT 'new',
			last_channel varchar(24) NOT NULL DEFAULT '',
			last_reply_text text NOT NULL,
			reply_count int(11) NOT NULL DEFAULT 0,
			replied_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_idx (status),
			KEY email_idx (contact_email(100)),
			KEY phone_idx (contact_phone),
			KEY source_idx (source),
			KEY updated_idx (updated_at)
		) {$charset};";

		$prev_sup = $wpdb->suppress_errors( true );
		ob_start();
		dbDelta( $sql );
		ob_end_clean();
		$wpdb->suppress_errors( $prev_sup );
		update_option( self::DB_VER_OPT, self::DB_VERSION, true );
	}

	/**
	 * Invalidate Admin_Hub action counts cache.
	 */
	private static function invalidate_counts(): void {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
	}

	/**
	 * Count unread/new contact messages waiting for admin attention.
	 */
	public static function get_unread_count(): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'new'" );
	}

	/**
	 * Register submenu item inside Veltron Commerce Hub.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Contacts & Direct Messaging', 'wsp-elementor-product' ),
			__( 'Contacts & Messaging', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Normalize a phone number cleanly while keeping leading + or digits.
	 */
	public static function normalize_phone_clean( string $phone ): string {
		$raw = trim( $phone );
		if ( '' === $raw ) {
			return '';
		}
		$has_plus = ( 0 === strpos( $raw, '+' ) );
		$digits   = preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits || strlen( $digits ) < 6 ) {
			return '';
		}
		return ( $has_plus ? '+' : '' ) . $digits;
	}

	/**
	 * Build a wa.me link for opening a WhatsApp conversation directly with optional prefilled text.
	 */
	public static function build_whatsapp_url( string $phone, string $text = '' ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		if ( '' === $digits || strlen( $digits ) < 7 ) {
			return '';
		}
		// Normalize Iranian 09... local mobile format to 989... for WhatsApp compatibility.
		if ( 0 === strpos( $digits, '09' ) && 11 === strlen( $digits ) ) {
			$digits = '98' . substr( $digits, 1 );
		} elseif ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		$url = 'https://wa.me/' . $digits;
		if ( '' !== trim( $text ) ) {
			$url .= '?text=' . rawurlencode( $text );
		}
		return $url;
	}

	/**
	 * Insert or update a contact/message record.
	 *
	 * @param array<string, mixed> $args Contact payload.
	 */
	public static function save_contact_record( array $args ): int {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		$now   = current_time( 'mysql' );

		$user_id = absint( $args['user_id'] ?? 0 );
		$name    = sanitize_text_field( (string) ( $args['contact_name'] ?? '' ) );
		$email   = sanitize_email( (string) ( $args['contact_email'] ?? '' ) );
		$phone   = self::normalize_phone_clean( (string) ( $args['contact_phone'] ?? '' ) );
		$raw_lang = (string) ( $args['lang'] ?? '' );
		$lang     = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $raw_lang )
			: ( sanitize_key( substr( $raw_lang ?: 'en', 0, 2 ) ) ?: 'en' );
		if ( ! in_array( $lang, array( 'en', 'fa', 'de', 'fr' ), true ) ) {
			$lang = 'en';
		}
		$source  = sanitize_key( (string) ( $args['source'] ?? 'manual' ) ) ?: 'manual';
		$subject = sanitize_text_field( (string) ( $args['subject'] ?? '' ) );
		$message = sanitize_textarea_field( (string) ( $args['message'] ?? '' ) );
		$status  = sanitize_key( (string) ( $args['status'] ?? 'new' ) );
		if ( ! in_array( $status, array( 'new', 'read', 'replied', 'archived' ), true ) ) {
			$status = 'new';
		}
		$merge_only = ! empty( $args['merge_existing'] );

		if ( '' === $email && '' === $phone ) {
			return 0;
		}

		// When syncing passive contact lists (orders / alerts), merge into existing contact if already stored.
		if ( $merge_only ) {
			$existing = null;
			if ( '' !== $email ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$existing = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table} WHERE contact_email = %s ORDER BY id DESC LIMIT 1", $email ),
					ARRAY_A
				);
			}
			if ( ! $existing && '' !== $phone ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$existing = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table} WHERE contact_phone = %s ORDER BY id DESC LIMIT 1", $phone ),
					ARRAY_A
				);
			}
			if ( is_array( $existing ) && ! empty( $existing['id'] ) ) {
				$upd = array();
				$fmt = array();
				if ( '' === (string) $existing['contact_name'] && '' !== $name ) {
					$upd['contact_name'] = $name;
					$fmt[]               = '%s';
				}
				if ( '' === (string) $existing['contact_phone'] && '' !== $phone ) {
					$upd['contact_phone'] = $phone;
					$fmt[]                = '%s';
				}
				if ( '' === (string) $existing['contact_email'] && '' !== $email ) {
					$upd['contact_email'] = $email;
					$fmt[]                = '%s';
				}
				if ( 0 === (int) $existing['user_id'] && $user_id > 0 ) {
					$upd['user_id'] = $user_id;
					$fmt[]          = '%d';
				}
				if ( ! empty( $upd ) ) {
					$upd['updated_at'] = $now;
					$fmt[]             = '%s';
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->update( $table, $upd, array( 'id' => (int) $existing['id'] ), $fmt, array( '%d' ) );
				}
				return (int) $existing['id'];
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'user_id'         => $user_id,
				'contact_name'    => $name,
				'contact_email'   => $email,
				'contact_phone'   => $phone,
				'lang'            => $lang,
				'source'          => $source,
				'subject'         => $subject,
				'message'         => $message,
				'status'          => $status,
				'last_channel'    => '',
				'last_reply_text' => '',
				'reply_count'     => 0,
				'replied_at'      => null,
				'created_at'      => $now,
				'updated_at'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		$insert_id = (int) $wpdb->insert_id;
		if ( $insert_id > 0 && 'new' === $status ) {
			self::invalidate_counts();
		}
		return $insert_id;
	}

	/**
	 * Automatically log newly submitted customer comments/reviews with valid contact info into Contacts.
	 *
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public static function on_comment_inserted( $comment_id, $comment ): void {
		if ( ! ( $comment instanceof \WP_Comment ) || 'pingback' === $comment->comment_type || 'trackback' === $comment->comment_type ) {
			return;
		}
		if ( 'spam' === (string) $comment->comment_approved || 'trash' === (string) $comment->comment_approved ) {
			return;
		}
		$email = sanitize_email( (string) $comment->comment_author_email );
		if ( ! is_email( $email ) ) {
			return;
		}
		$uid   = absint( $comment->user_id );
		$phone = $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' )
			? Loyalty_Notifications::get_user_phone( $uid )
			: '';
		$lang  = $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' )
			? Loyalty_Notifications::get_user_lang( $uid )
			: ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en' );

		$post_title = $comment->comment_post_ID ? get_the_title( (int) $comment->comment_post_ID ) : '';
		self::save_contact_record(
			array(
				'user_id'       => $uid,
				'contact_name'  => (string) $comment->comment_author,
				'contact_email' => $email,
				'contact_phone' => $phone,
				'lang'          => $lang,
				'source'        => 'comment',
				'subject'       => $post_title ? sprintf( __( 'Comment on %s', 'wsp-elementor-product' ), $post_title ) : __( 'Website Comment', 'wsp-elementor-product' ),
				'message'       => wp_strip_all_tags( (string) $comment->comment_content ),
				'status'        => ( '0' === (string) $comment->comment_approved ) ? 'new' : 'read',
			)
		);
	}

	/**
	 * Silently enrich directory when a new WooCommerce order arrives (with optional customer note).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function on_new_order_capture( $order_id ): void {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		try {
			$order = wc_get_order( absint( $order_id ) );
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}
			$email = sanitize_email( (string) $order->get_billing_email() );
			$phone = (string) $order->get_billing_phone();
			if ( '' === $email && '' === $phone ) {
				return;
			}
			$uid  = (int) $order->get_customer_id();
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			$note = trim( (string) $order->get_customer_note() );
			$lang = '';
			if ( function_exists( 'pll_get_post_language' ) ) {
				$pll_o = pll_get_post_language( $order->get_id(), 'slug' );
				if ( is_string( $pll_o ) && '' !== $pll_o ) {
					$lang = $pll_o;
				}
			}
			if ( '' === $lang ) {
				$lang = (string) $order->get_meta( 'wpml_language', true );
			}
			if ( '' === $lang && $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				$lang = Loyalty_Notifications::get_user_lang( $uid );
			}
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				$lang = Polylang_Compat::clamp_customer_lang( $lang );
			}

			self::save_contact_record(
				array(
					'user_id'        => $uid,
					'contact_name'   => $name,
					'contact_email'  => $email,
					'contact_phone'  => $phone,
					'lang'           => $lang ?: 'en',
					'source'         => 'order',
					'subject'        => sprintf( __( 'Order #%s', 'wsp-elementor-product' ), $order->get_order_number() ),
					'message'        => $note,
					// Only mark unread when the buyer actually wrote a customer note with the order.
					'status'         => '' !== $note ? 'new' : 'read',
					'merge_existing' => '' === $note,
				)
			);
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Contacts_Messaging::on_new_order_capture' );
			}
		}
	}

	/**
	 * Sync contacts from WooCommerce orders, Price Drop signals, and WP comments on demand.
	 */
	public static function sync_from_store_sources(): int {
		self::maybe_install_schema();
		$added = 0;

		// 1. Recent WooCommerce orders.
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'limit'   => 60,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
			foreach ( (array) $orders as $order ) {
				if ( ! ( $order instanceof \WC_Order ) ) {
					continue;
				}
				$email = sanitize_email( (string) $order->get_billing_email() );
				$phone = (string) $order->get_billing_phone();
				if ( '' === $email && '' === $phone ) {
					continue;
				}
				$uid  = (int) $order->get_customer_id();
				$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
				$lang = '';
				if ( function_exists( 'pll_get_post_language' ) ) {
					$pll_o = pll_get_post_language( $order->get_id(), 'slug' );
					if ( is_string( $pll_o ) && '' !== $pll_o ) {
						$lang = $pll_o;
					}
				}
				if ( '' === $lang ) {
					$lang = (string) $order->get_meta( 'wpml_language', true );
				}
				if ( '' === $lang && $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
					$lang = Loyalty_Notifications::get_user_lang( $uid );
				}
				if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
					$lang = Polylang_Compat::clamp_customer_lang( $lang );
				}
				$id   = self::save_contact_record(
					array(
						'user_id'        => $uid,
						'contact_name'   => $name,
						'contact_email'  => $email,
						'contact_phone'  => $phone,
						'lang'           => $lang,
						'source'         => 'order',
						'subject'        => sprintf( __( 'Order #%s', 'wsp-elementor-product' ), $order->get_order_number() ),
						'message'        => trim( (string) $order->get_customer_note() ),
						'status'         => 'read',
						'merge_existing' => true,
					)
				);
				if ( $id > 0 ) {
					++$added;
				}
			}
		}

		// 2. Price Drop & Wishlist alerts with emails.
		if ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) ) {
			global $wpdb;
			$ptable = Price_Drop_Wishlist::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$prows = $wpdb->get_results(
				"SELECT user_id, contact_email, lang, product_id FROM {$ptable} WHERE contact_email <> '' ORDER BY updated_at DESC LIMIT 80",
				ARRAY_A
			);
			foreach ( (array) $prows as $pr ) {
				$uid   = (int) ( $pr['user_id'] ?? 0 );
				$email = sanitize_email( (string) ( $pr['contact_email'] ?? '' ) );
				if ( ! is_email( $email ) ) {
					continue;
				}
				$uobj  = $uid > 0 ? get_userdata( $uid ) : null;
				$phone = $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
				$id    = self::save_contact_record(
					array(
						'user_id'        => $uid,
						'contact_name'   => $uobj ? (string) $uobj->display_name : '',
						'contact_email'  => $email,
						'contact_phone'  => $phone,
						'lang'           => (string) ( $pr['lang'] ?? 'en' ),
						'source'         => 'price_alert',
						'subject'        => sprintf( __( 'Price Alert #%d', 'wsp-elementor-product' ), (int) ( $pr['product_id'] ?? 0 ) ),
						'message'        => '',
						'status'         => 'read',
						'merge_existing' => true,
					)
				);
				if ( $id > 0 ) {
					++$added;
				}
			}
		}

		// 3. Recent WordPress comments & product reviews.
		$comments = get_comments(
			array(
				'number' => 50,
				'status' => array( 'hold', 'approve' ),
				'type'   => array( '', 'comment', 'review' ),
			)
		);
		foreach ( (array) $comments as $c ) {
			if ( ! ( $c instanceof \WP_Comment ) ) {
				continue;
			}
			$email = sanitize_email( (string) $c->comment_author_email );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$uid   = absint( $c->user_id );
			$phone = $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
			$id    = self::save_contact_record(
				array(
					'user_id'        => $uid,
					'contact_name'   => (string) $c->comment_author,
					'contact_email'  => $email,
					'contact_phone'  => $phone,
					'lang'           => $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $uid ) : 'en',
					'source'         => 'comment',
					'subject'        => get_the_title( (int) $c->comment_post_ID ) ?: __( 'Website Comment', 'wsp-elementor-product' ),
					'message'        => wp_strip_all_tags( (string) $c->comment_content ),
					'status'         => ( '0' === (string) $c->comment_approved ) ? 'new' : 'read',
					'merge_existing' => true,
				)
			);
			if ( $id > 0 ) {
				++$added;
			}
		}

		self::invalidate_counts();
		return $added;
	}

	/**
	 * Frontend shortcode `[wsp_contact_form]` to let customers send messages, emails & phone numbers cleanly.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function render_contact_form_shortcode( array $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title'  => __( 'Send Us a Message', 'wsp-elementor-product' ),
				'source' => 'contact_form',
			),
			$atts,
			'wsp_contact_form'
		);
		$uid   = is_user_logged_in() ? get_current_user_id() : 0;
		$u     = $uid > 0 ? get_userdata( $uid ) : null;
		$phone = $uid > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
		$lang  = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$rtl   = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$nonce = wp_create_nonce( self::NONCE_FRONT );

		ob_start();
		?>
		<div class="wsp-contact-box" dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>" style="max-width:560px;padding:20px;border:1px solid #e2e8f0;border-radius:14px;background:#ffffff;margin:16px 0;">
			<?php if ( '' !== trim( (string) $atts['title'] ) ) : ?>
				<h3 style="margin:0 0 12px;font-size:18px;font-weight:700;"><?php echo esc_html( (string) $atts['title'] ); ?></h3>
			<?php endif; ?>
			<form class="wsp-front-contact-form" method="post" onsubmit="return wspFrontSubmitContact(this);">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>" />
				<input type="hidden" name="source" value="<?php echo esc_attr( sanitize_key( (string) $atts['source'] ) ); ?>" />
				<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Your Name', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="contact_name" value="<?php echo esc_attr( $u ? (string) $u->display_name : '' ); ?>" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;" />
					</div>
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Email Address', 'wsp-elementor-product' ); ?></label>
						<input type="email" name="contact_email" value="<?php echo esc_attr( $u ? (string) $u->user_email : '' ); ?>" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;" />
					</div>
				</div>
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Phone / WhatsApp Number', 'wsp-elementor-product' ); ?></label>
						<input type="tel" name="contact_phone" value="<?php echo esc_attr( $phone ); ?>" placeholder="+1..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;" />
					</div>
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Subject', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="subject" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;" />
					</div>
				</div>
				<div style="margin-bottom:12px;">
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Message', 'wsp-elementor-product' ); ?></label>
					<textarea name="message" rows="4" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;"></textarea>
				</div>
				<button type="submit" style="background:#ad8348;color:#ffffff;border:none;padding:10px 20px;border-radius:999px;font-weight:700;cursor:pointer;">
					<?php esc_html_e( 'Send Message', 'wsp-elementor-product' ); ?>
				</button>
				<div class="wsp-front-contact-msg" style="margin-top:8px;font-size:13px;font-weight:600;"></div>
			</form>
		</div>
		<script>
		if (typeof window.wspFrontSubmitContact !== 'function') {
			window.wspFrontSubmitContact = function(form) {
				var msgEl = form.querySelector('.wsp-front-contact-msg');
				var btn = form.querySelector('button[type="submit"]');
				var fd = new FormData(form);
				fd.append('action', '<?php echo esc_js( self::AJAX_FRONT_SUBMIT ); ?>');
				if (btn) btn.disabled = true;
				fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function(r){ return r.json(); })
					.then(function(res){
						if (btn) btn.disabled = false;
						if (res && res.success) {
							if (msgEl) { msgEl.style.color = '#15803d'; msgEl.textContent = (res.data && res.data.message) ? res.data.message : '<?php echo esc_js( __( 'Thank you! Your message has been received.', 'wsp-elementor-product' ) ); ?>'; }
							form.reset();
						} else {
							if (msgEl) { msgEl.style.color = '#b91c1c'; msgEl.textContent = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js( __( 'Please provide an email or phone number and your message.', 'wsp-elementor-product' ) ); ?>'; }
						}
					})
					.catch(function(){
						if (btn) btn.disabled = false;
						if (msgEl) { msgEl.style.color = '#b91c1c'; msgEl.textContent = '<?php echo esc_js( __( 'Could not send message. Please try again.', 'wsp-elementor-product' ) ); ?>'; }
					});
				return false;
			};
		}
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Store message submitted from `[wsp_contact_form]`.
	 */
	public static function ajax_frontend_submit(): void {
		check_ajax_referer( self::NONCE_FRONT, 'nonce' );

		$ip_raw  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : 'unknown'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$rl_key  = 'wsp_cm_rl_' . md5( $ip_raw );
		$hits    = (int) get_transient( $rl_key );
		if ( $hits >= 8 ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a few minutes and try again.', 'wsp-elementor-product' ) ), 429 );
		}
		set_transient( $rl_key, $hits + 1, 5 * MINUTE_IN_SECONDS );

		$name    = isset( $_POST['contact_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['contact_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email   = isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['contact_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$phone   = isset( $_POST['contact_phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['contact_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$source  = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( (string) $_POST['source'] ) ) : 'contact_form'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lang    = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : 'en'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $email && '' === self::normalize_phone_clean( $phone ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter an email address or phone number.', 'wsp-elementor-product' ) ), 400 );
		}
		if ( '' === trim( $message ) ) {
			wp_send_json_error( array( 'message' => __( 'Please write your message.', 'wsp-elementor-product' ) ), 400 );
		}

		$id = self::save_contact_record(
			array(
				'user_id'       => is_user_logged_in() ? get_current_user_id() : 0,
				'contact_name'  => $name,
				'contact_email' => $email,
				'contact_phone' => $phone,
				'lang'          => $lang,
				'source'        => $source ?: 'contact_form',
				'subject'       => $subject ?: __( 'Customer Message', 'wsp-elementor-product' ),
				'message'       => $message,
				'status'        => 'new',
			)
		);

		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Could not save your message.', 'wsp-elementor-product' ) ), 500 );
		}
		wp_send_json_success(
			array(
				'id'      => $id,
				'message' => __( 'Thank you! Your message has been sent to our team.', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * Send a direct Email and/or SMS message to a contact record or direct address/phone.
	 *
	 * @param array<string, mixed> $args Message payload.
	 * @return array<string, mixed>
	 */
	public static function dispatch_direct_message( array $args ): array {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();

		$contact_id = absint( $args['contact_id'] ?? 0 );
		$channel    = sanitize_key( (string) ( $args['channel'] ?? 'email' ) );
		if ( ! in_array( $channel, array( 'email', 'sms', 'both', 'whatsapp_log' ), true ) ) {
			$channel = 'email';
		}

		$name     = sanitize_text_field( (string) ( $args['contact_name'] ?? '' ) );
		$email    = sanitize_email( (string) ( $args['to_email'] ?? '' ) );
		$phone    = self::normalize_phone_clean( (string) ( $args['to_phone'] ?? '' ) );
		$raw_lang = (string) ( $args['lang'] ?? '' );
		$subject  = sanitize_text_field( (string) ( $args['subject'] ?? '' ) );
		$body     = trim( wp_kses_post( (string) ( $args['message'] ?? '' ) ) );
		$coupon   = sanitize_text_field( (string) ( $args['coupon_code'] ?? '' ) );
		$save_it  = ! empty( $args['save_contact'] );

		$row = null;
		if ( $contact_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $contact_id ), ARRAY_A );
			if ( is_array( $row ) ) {
				if ( '' === $email ) {
					$email = sanitize_email( (string) ( $row['contact_email'] ?? '' ) );
				}
				if ( '' === $phone ) {
					$phone = self::normalize_phone_clean( (string) ( $row['contact_phone'] ?? '' ) );
				}
				if ( '' === $name ) {
					$name = (string) ( $row['contact_name'] ?? '' );
				}
				if ( '' === $raw_lang && ! empty( $row['lang'] ) ) {
					$raw_lang = (string) $row['lang'];
				}
			}
		}

		$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $raw_lang )
			: ( sanitize_key( substr( $raw_lang ?: 'en', 0, 2 ) ) ?: 'en' );
		if ( ! in_array( $lang, array( 'en', 'fa', 'de', 'fr' ), true ) ) {
			$lang = 'en';
		}

		if ( '' === $body && 'whatsapp_log' !== $channel ) {
			return array( 'sent' => false, 'error' => __( 'Message text cannot be empty.', 'wsp-elementor-product' ) );
		}

		$email_ok  = false;
		$sms_ok    = false;
		$errors    = array();
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$rtl       = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$dir       = $rtl ? 'rtl' : 'ltr';
		$align     = $rtl ? 'right' : 'left';

		if ( in_array( $channel, array( 'email', 'both' ), true ) ) {
			if ( ! is_email( $email ) ) {
				$errors[] = __( 'Valid recipient email address is required for email delivery.', 'wsp-elementor-product' );
			} else {
				$subj_map = array(
					'fa' => sprintf( 'پیام از طرف %s', $site_name ),
					'de' => sprintf( 'Nachricht von %s', $site_name ),
					'fr' => sprintf( 'Message de %s', $site_name ),
					'en' => sprintf( 'Message from %s', $site_name ),
				);
				$subj_final = '' !== $subject ? $subject : ( $subj_map[ $lang ] ?? $subj_map['en'] );
				$ln_cfg     = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : array();
				$accent     = sanitize_hex_color( (string) ( $ln_cfg['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348';
				$dark       = sanitize_hex_color( (string) ( $ln_cfg['brand_dark'] ?? '#282624' ) ) ?: '#282624';
				$hi_map     = array(
					'fa' => $name ? sprintf( 'سلام %s عزیز،', $name ) : 'سلام دوست گرامی،',
					'de' => $name ? sprintf( 'Hallo %s,', $name ) : 'Guten Tag,',
					'fr' => $name ? sprintf( 'Bonjour %s,', $name ) : 'Bonjour,',
					'en' => $name ? sprintf( 'Hello %s,', $name ) : 'Hello,',
				);
				$hi_line    = $hi_map[ $lang ] ?? $hi_map['en'];

				$coupon_box = '';
				if ( '' !== $coupon ) {
					$cp_map     = array(
						'fa' => 'کد تخفیف اختصاصی شما:',
						'de' => 'Ihr persönlicher Gutscheincode:',
						'fr' => 'Votre code promo personnel :',
						'en' => 'Your personal discount code:',
					);
					$cp_label   = $cp_map[ $lang ] ?? $cp_map['en'];
					$coupon_box = '<div style="margin:16px 0;padding:12px 16px;background:#fffbf2;border:1.5px dashed ' . esc_attr( $accent ) . ';border-radius:10px;">'
						. '<div style="font-size:12px;color:#64748b;margin-bottom:4px;">' . esc_html( $cp_label ) . '</div>'
						. '<div style="font-size:18px;font-weight:800;letter-spacing:1.2px;color:' . esc_attr( $dark ) . ';">' . esc_html( $coupon ) . '</div>'
						. '</div>';
				}

				$html = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;color:#1e293b;">'
					. '<div style="background:' . esc_attr( $dark ) . ';color:#ffffff;padding:18px 24px;border-radius:12px 12px 0 0;">'
					. '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#e6c697;font-weight:700;">' . esc_html( $site_name ) . '</div>'
					. '<div style="font-size:19px;font-weight:800;margin-top:4px;">' . esc_html( $subj_final ) . '</div>'
					. '</div>'
					. '<div style="background:#ffffff;border:1px solid #e7dfd1;border-top:none;border-radius:0 0 12px 12px;padding:22px 24px;">'
					. '<p style="margin:0 0 12px;font-size:15px;font-weight:700;">' . esc_html( $hi_line ) . '</p>'
					. '<div style="font-size:14.5px;line-height:1.75;color:#334155;">' . wpautop( $body ) . '</div>'
					. $coupon_box
					. '<div style="margin-top:18px;"><a href="' . esc_url( home_url( '/' ) ) . '" style="display:inline-block;padding:10px 20px;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700;font-size:13.5px;">' . esc_html( $site_name ) . '</a></div>'
					. '</div></div>';

				if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'deliver_custom_email' ) ) {
					$eres     = Loyalty_Notifications::deliver_custom_email( $email, $subj_final, $html, $lang, 'contacts_direct' );
					$email_ok = ! empty( $eres['ok'] ) || ! empty( $eres['sent'] );
					if ( ! $email_ok ) {
						$e_msg = (string) ( $eres['message'] ?? $eres['detail'] ?? '' );
						if ( '' !== $e_msg ) {
							$errors[] = $e_msg;
						}
					}
				} else {
					$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;
					$full_fb  = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang ) . '"><head><meta charset="UTF-8"></head><body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';">' . $html . '</body></html>';
					$email_ok = (bool) wp_mail( $email, $subj_final, $full_fb, array( 'Content-Type: text/html; charset=UTF-8' ) );
					if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
						Polylang_Compat::restore_email_locale( $switched );
					}
				}
			}
		}

		if ( in_array( $channel, array( 'sms', 'both' ), true ) ) {
			if ( '' === $phone ) {
				$errors[] = __( 'Valid phone number is required for SMS delivery.', 'wsp-elementor-product' );
			} elseif ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'send_sms' ) ) {
				$sms_text = wp_strip_all_tags( $body );
				if ( '' !== $coupon ) {
					$sms_text .= "\n" . ( 'fa' === $lang ? 'کد تخفیف: ' : 'Code: ' ) . $coupon;
				}
				$sres   = Loyalty_Notifications::send_sms( $phone, $sms_text, $lang, array( 'type' => 'contacts_direct' ) );
				$sms_ok = ! empty( $sres['ok'] ) || ! empty( $sres['sent'] );
				if ( ! $sms_ok ) {
					$s_msg    = (string) ( $sres['message'] ?? $sres['detail'] ?? '' );
					$errors[] = '' !== $s_msg ? $s_msg : __( 'SMS gateway did not accept the message. Check Loyalty -> Notifications SMS settings.', 'wsp-elementor-product' );
				}
			} else {
				$errors[] = __( 'SMS engine is unavailable.', 'wsp-elementor-product' );
			}
		}

		$wa_ok   = ( 'whatsapp_log' === $channel );
		$any_ok  = ( $email_ok || $sms_ok || $wa_ok );
		$now     = current_time( 'mysql' );
		$used_ch = $wa_ok ? 'whatsapp' : ( ( $email_ok && $sms_ok ) ? 'both' : ( $email_ok ? 'email' : ( $sms_ok ? 'sms' : $channel ) ) );

		if ( $any_ok ) {
			if ( $contact_id <= 0 && $save_it ) {
				$contact_id = self::save_contact_record(
					array(
						'contact_name'   => $name,
						'contact_email'  => $email,
						'contact_phone'  => $phone,
						'lang'           => $lang,
						'source'         => 'manual',
						'subject'        => $subject ?: __( 'Direct Outreach', 'wsp-elementor-product' ),
						'message'        => '',
						'status'         => 'replied',
						'merge_existing' => true,
					)
				);
			}
			if ( $contact_id > 0 ) {
				$prev_cnt = is_array( $row ) ? (int) ( $row['reply_count'] ?? 0 ) : 0;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'          => 'replied',
						'last_channel'    => $used_ch,
						'last_reply_text' => wp_strip_all_tags( $body ),
						'reply_count'     => $prev_cnt + 1,
						'replied_at'      => $now,
						'updated_at'      => $now,
					),
					array( 'id' => $contact_id ),
					array( '%s', '%s', '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);
				self::invalidate_counts();
			}
		}

		return array(
			'sent'       => $any_ok,
			'email_sent' => $email_ok,
			'sms_sent'   => $sms_ok,
			'contact_id' => $contact_id,
			'error'      => implode( ' | ', array_filter( $errors ) ),
		);
	}

	/**
	 * Admin AJAX: Dispatch Email / SMS / WhatsApp log.
	 */
	public static function ajax_admin_send_message(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$res = self::dispatch_direct_message(
			array(
				'contact_id'   => isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'channel'      => isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( (string) $_POST['channel'] ) ) : 'email', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'contact_name' => isset( $_POST['contact_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['contact_name'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'to_email'     => isset( $_POST['to_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['to_email'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'to_phone'     => isset( $_POST['to_phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['to_phone'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'lang'         => isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : 'en', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'message'      => isset( $_POST['message'] ) ? wp_kses_post( wp_unslash( (string) $_POST['message'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'coupon_code'  => isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['coupon_code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'save_contact' => ! empty( $_POST['save_contact'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			)
		);

		if ( empty( $res['sent'] ) ) {
			wp_send_json_error( array( 'message' => $res['error'] ?: __( 'Delivery failed.', 'wsp-elementor-product' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Message delivered and logged successfully.', 'wsp-elementor-product' ),
				'email_sent' => ! empty( $res['email_sent'] ),
				'sms_sent'   => ! empty( $res['sms_sent'] ),
				'warning'    => $res['error'],
				'unread'     => self::get_unread_count(),
			)
		);
	}

	/**
	 * Admin AJAX: Update contact status (`read`, `replied`, `new`, `archived`, or `mark_all_read`).
	 */
	public static function ajax_admin_mark_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		$act   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : 'read'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( 'mark_all_read' === $act ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET status = 'read', updated_at = %s WHERE status = 'new'",
					current_time( 'mysql' )
				)
			);
			self::invalidate_counts();
			wp_send_json_success( array( 'unread' => 0 ) );
		}

		$id = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $id <= 0 || ! in_array( $act, array( 'new', 'read', 'replied', 'archived' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid status update.', 'wsp-elementor-product' ) ), 400 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'     => $act,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		self::invalidate_counts();
		wp_send_json_success( array( 'unread' => self::get_unread_count() ) );
	}

	/**
	 * Admin AJAX: Manually create a new contact entry.
	 */
	public static function ajax_admin_add_contact(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$id = self::save_contact_record(
			array(
				'contact_name'  => isset( $_POST['contact_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['contact_name'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'contact_email' => isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['contact_email'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'contact_phone' => isset( $_POST['contact_phone'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['contact_phone'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'lang'          => isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : 'en', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'source'        => 'manual',
				'subject'       => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ) : __( 'Manual Contact', 'wsp-elementor-product' ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'message'       => isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'status'        => ! empty( $_POST['mark_unread'] ) ? 'new' : 'read', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			)
		);
		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address or phone number.', 'wsp-elementor-product' ) ), 400 );
		}
		wp_send_json_success( array( 'id' => $id ) );
	}

	/**
	 * Admin AJAX: Remove a contact record.
	 */
	public static function ajax_admin_delete_contact(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$id = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid contact ID.', 'wsp-elementor-product' ) ), 400 );
		}
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		self::invalidate_counts();
		wp_send_json_success( array( 'unread' => self::get_unread_count() ) );
	}

	/**
	 * Admin AJAX: Sync contacts from orders, alerts & comments.
	 */
	public static function ajax_admin_sync_sources(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );
		$count = self::sync_from_store_sources();
		wp_send_json_success(
			array(
				'synced' => $count,
				'unread' => self::get_unread_count(),
			)
		);
	}

	/**
	 * Render Admin Hub page: Contacts & Direct Messaging Studio.
	 */
	public static function render_admin_page(): void {
		self::maybe_install_schema();

		global $wpdb;
		$table = self::table_name();

		// If the directory is empty on first visit, perform a fast initial sync once.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_all = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( 0 === $total_all && ! get_option( 'wsp_contacts_initial_synced' ) ) {
			self::sync_from_store_sources();
			update_option( 'wsp_contacts_initial_synced', 1, false );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total_all = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$where  = array( '1=1' );
		$params = array();
		if ( 'new' === $filter ) {
			$where[] = "status = 'new'";
		} elseif ( 'replied' === $filter ) {
			$where[] = "status = 'replied'";
		} elseif ( 'phone' === $filter ) {
			$where[] = "contact_phone <> ''";
		} elseif ( 'email' === $filter ) {
			$where[] = "contact_email <> ''";
		} elseif ( 'inquiries' === $filter ) {
			$where[] = "source IN ('contact_form','comment','product_inquiry')";
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(contact_name LIKE %s OR contact_email LIKE %s OR contact_phone LIKE %s OR message LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY CASE WHEN status = 'new' THEN 0 ELSE 1 END, updated_at DESC LIMIT 120";
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql = $wpdb->prepare( $sql, $params );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );

		// Summary counts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unread_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'new'" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$phone_cnt  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE contact_phone <> ''" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$replied_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'replied'" );

		$ln_cfg     = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : array();
		$sms_on     = ! empty( $ln_cfg['sms_enabled'] ) && 'yes' === (string) $ln_cfg['sms_enabled'];
		$sms_driver = (string) ( $ln_cfg['sms_driver'] ?? 'auto_plugin' );
		$ajax_nonce = wp_create_nonce( self::NONCE_ADMIN );

		$src_labels = array(
			'contact_form'    => __( 'Contact Form', 'wsp-elementor-product' ),
			'product_inquiry' => __( 'Product Inquiry', 'wsp-elementor-product' ),
			'comment'         => __( 'Comment / Review', 'wsp-elementor-product' ),
			'order'           => __( 'Store Order', 'wsp-elementor-product' ),
			'price_alert'     => __( 'Price Alert', 'wsp-elementor-product' ),
			'manual'          => __( 'Manual Entry', 'wsp-elementor-product' ),
		);
		?>
		<div class="wrap wsp-hub-wrap" data-wsp-cm-page data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Collected Contacts', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $total_all ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Messages, leads, orders & alerts', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi" style="<?php echo $unread_cnt > 0 ? 'border-color:#fca5a5;background:#fef2f2;' : ''; ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Unread / New Messages', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="color:<?php echo $unread_cnt > 0 ? '#dc2626' : '#0f172a'; ?>;"><?php echo esc_html( number_format_i18n( $unread_cnt ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Awaiting reply or review', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Phone / WhatsApp Numbers', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $phone_cnt ) ); ?></strong>
					<span class="wsp-hub-kpi-sub">
						<?php
						echo $sms_on
							/* translators: %s: active SMS driver */
							? esc_html( sprintf( __( 'SMS Gateway Ready (%s)', 'wsp-elementor-product' ), $sms_driver ) )
							: esc_html__( 'WhatsApp ready · Configure SMS in Loyalty', 'wsp-elementor-product' );
						?>
					</span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Replied Conversations', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $replied_cnt ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Shortcode: [wsp_contact_form]', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<div class="wsp-hub-two-col" style="margin-bottom:18px;display:grid;grid-template-columns:1.35fr 1fr;gap:16px;">
				<!-- Quick Direct Email / SMS Composer -->
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Quick Direct Send (Email, SMS or WhatsApp)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Send a manual email or text message directly to any customer email or phone number without leaving Veltron Commerce.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<form id="wsp-cm-quick-form" onsubmit="return wspCmSendQuick(this);" style="display:grid;gap:10px;">
						<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Recipient Name', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="contact_name" class="regular-text" style="width:100%;" placeholder="<?php esc_attr_e( 'Customer name', 'wsp-elementor-product' ); ?>" />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Email Address', 'wsp-elementor-product' ); ?></label>
								<input type="email" name="to_email" class="regular-text" style="width:100%;" placeholder="customer@example.com" />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Phone / Mobile', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="to_phone" id="wsp-cm-quick-phone" class="regular-text" style="width:100%;" placeholder="+98912... / +49..." />
							</div>
						</div>
						<div style="display:grid;grid-template-columns:140px 110px 1fr 140px;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></label>
								<select name="channel" style="width:100%;">
									<option value="email"><?php esc_html_e( 'Email Only', 'wsp-elementor-product' ); ?></option>
									<option value="sms"><?php esc_html_e( 'SMS Only', 'wsp-elementor-product' ); ?></option>
									<option value="both"><?php esc_html_e( 'Email + SMS', 'wsp-elementor-product' ); ?></option>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Language', 'wsp-elementor-product' ); ?></label>
								<?php $cm_site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_frontend_languages() : array( 'en' ); ?>
								<select name="lang" style="width:100%;">
									<?php foreach ( $cm_site_langs as $clc ) : ?>
										<option value="<?php echo esc_attr( $clc ); ?>"><?php echo esc_html( strtoupper( $clc ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Email Subject', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="subject" style="width:100%;" placeholder="<?php esc_attr_e( 'Subject line...', 'wsp-elementor-product' ); ?>" />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Coupon (Optional)', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="coupon_code" style="width:100%;" placeholder="VIP10" />
							</div>
						</div>
						<div>
							<textarea name="message" id="wsp-cm-quick-msg" rows="3" style="width:100%;" placeholder="<?php esc_attr_e( 'Write your email or SMS message here...', 'wsp-elementor-product' ); ?>" required></textarea>
						</div>
						<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
							<label style="font-size:12.5px;"><input type="checkbox" name="save_contact" value="1" checked /> <?php esc_html_e( 'Save recipient to Contacts Directory', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;gap:8px;align-items:center;">
								<button type="button" class="button button-secondary" onclick="wspCmOpenQuickWhatsApp();"><?php esc_html_e( 'Open in WhatsApp', 'wsp-elementor-product' ); ?></button>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Now', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
						<div id="wsp-cm-quick-status" style="font-size:12.5px;font-weight:600;"></div>
					</form>
				</section>

				<!-- Add Contact / Lead & Collector Info -->
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Add Contact & Auto-Collection', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Save a new contact manually or pull latest customer contacts from orders, comments & price alerts. Embed [wsp_contact_form] anywhere on your site.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<form id="wsp-cm-add-form" onsubmit="return wspCmAddContact(this);" style="display:grid;gap:9px;">
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
							<input type="text" name="contact_name" placeholder="<?php esc_attr_e( 'Full Name', 'wsp-elementor-product' ); ?>" />
							<select name="lang">
								<?php foreach ( $cm_site_langs as $clc ) : ?>
									<option value="<?php echo esc_attr( $clc ); ?>"><?php echo esc_html( Polylang_Compat::get_language_display( $clc ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
							<input type="email" name="contact_email" placeholder="email@domain.com" />
							<input type="text" name="contact_phone" placeholder="+98912... / +49..." />
						</div>
						<input type="text" name="subject" placeholder="<?php esc_attr_e( 'Note / Inquiry Topic', 'wsp-elementor-product' ); ?>" />
						<textarea name="message" rows="2" placeholder="<?php esc_attr_e( 'Customer message or internal note...', 'wsp-elementor-product' ); ?>"></textarea>
						<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
							<button type="submit" class="button button-secondary"><?php esc_html_e( '+ Add to Contacts', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="button button-primary" onclick="wspCmSyncSources(this);"><?php esc_html_e( 'Sync Orders, Alerts & Comments', 'wsp-elementor-product' ); ?></button>
						</div>
						<div id="wsp-cm-add-status" style="font-size:12.5px;font-weight:600;"></div>
					</form>
				</section>
			</div>

			<!-- Contacts & Messages Table -->
			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Contacts & Customer Messages Inbox', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Click Email or SMS / WhatsApp on any contact to compose a direct message, reply to an inquiry, or attach a personal coupon.', 'wsp-elementor-product' ); ?></p>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:6px;flex-wrap:wrap;">
							<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
							<select name="filter">
								<option value="all" <?php selected( $filter, 'all' ); ?>><?php esc_html_e( 'All Contacts', 'wsp-elementor-product' ); ?></option>
								<option value="new" <?php selected( $filter, 'new' ); ?>><?php echo esc_html( sprintf( __( 'Unread / New (%d)', 'wsp-elementor-product' ), $unread_cnt ) ); ?></option>
								<option value="inquiries" <?php selected( $filter, 'inquiries' ); ?>><?php esc_html_e( 'Messages & Comments', 'wsp-elementor-product' ); ?></option>
								<option value="phone" <?php selected( $filter, 'phone' ); ?>><?php esc_html_e( 'With Phone Number', 'wsp-elementor-product' ); ?></option>
								<option value="email" <?php selected( $filter, 'email' ); ?>><?php esc_html_e( 'With Email Address', 'wsp-elementor-product' ); ?></option>
								<option value="replied" <?php selected( $filter, 'replied' ); ?>><?php esc_html_e( 'Replied', 'wsp-elementor-product' ); ?></option>
							</select>
							<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone or text...', 'wsp-elementor-product' ); ?>" />
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
						</form>
						<?php if ( $unread_cnt > 0 ) : ?>
							<button type="button" class="button button-secondary" onclick="wspCmMarkAllRead(this);"><?php esc_html_e( 'Mark All Read', 'wsp-elementor-product' ); ?></button>
						<?php endif; ?>
					</div>
				</div>

				<div class="wsp-i18n-matrix-scroll">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Contact', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Email & Phone', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Source', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Message / Subject', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Status', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Actions (Send Email / SMS / WhatsApp)', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr><td colspan="6"><?php esc_html_e( 'No contacts or messages found yet. Click "Sync Orders, Alerts & Comments" above or add a contact manually.', 'wsp-elementor-product' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $r ) : ?>
									<?php
									$cid    = (int) $r['id'];
									$st     = (string) $r['status'];
									$c_name = (string) ( $r['contact_name'] ?: __( 'Visitor / Customer', 'wsp-elementor-product' ) );
									$c_mail = (string) ( $r['contact_email'] ?? '' );
									$c_tel  = (string) ( $r['contact_phone'] ?? '' );
									$c_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
										? Polylang_Compat::clamp_customer_lang( (string) ( $r['lang'] ?? '' ) )
										: (string) ( $r['lang'] ?: 'en' );
									$wa_url = '' !== $c_tel ? self::build_whatsapp_url( $c_tel ) : '';
									$is_new = ( 'new' === $st );
									?>
									<tr data-cm-row="<?php echo absint( $cid ); ?>" style="<?php echo $is_new ? 'background:#fff5f5;' : ''; ?>">
										<td>
											<strong><?php echo esc_html( $c_name ); ?></strong>
											<small style="color:#64748b;">(<?php echo esc_html( strtoupper( $c_lang ) ); ?>)</small>
											<div style="font-size:11px;color:#64748b;"><?php echo esc_html( (string) $r['updated_at'] ); ?></div>
										</td>
										<td>
											<?php if ( '' !== $c_mail ) : ?>
												<div>✉️ <code><?php echo esc_html( $c_mail ); ?></code></div>
											<?php endif; ?>
											<?php if ( '' !== $c_tel ) : ?>
												<div style="margin-top:3px;">📱 <code><?php echo esc_html( $c_tel ); ?></code></div>
											<?php endif; ?>
										</td>
										<td>
											<span class="wsp-dep-badge is-ok"><?php echo esc_html( $src_labels[ $r['source'] ] ?? ucfirst( (string) $r['source'] ) ); ?></span>
										</td>
										<td style="max-width:300px;">
											<?php if ( '' !== trim( (string) $r['subject'] ) ) : ?>
												<div style="font-weight:700;font-size:12.5px;margin-bottom:2px;"><?php echo esc_html( (string) $r['subject'] ); ?></div>
											<?php endif; ?>
											<?php if ( '' !== trim( (string) $r['message'] ) ) : ?>
												<div style="font-size:12.5px;color:#334155;white-space:pre-line;"><?php echo esc_html( wp_trim_words( (string) $r['message'], 28 ) ); ?></div>
											<?php else : ?>
												<span style="color:#94a3b8;">—</span>
											<?php endif; ?>
											<?php if ( '' !== trim( (string) $r['last_reply_text'] ) ) : ?>
												<div style="margin-top:4px;font-size:11px;color:#15803d;">
													↳ <?php echo esc_html( strtoupper( (string) $r['last_channel'] ) ); ?>: <?php echo esc_html( wp_trim_words( (string) $r['last_reply_text'], 12 ) ); ?>
												</div>
											<?php endif; ?>
										</td>
										<td>
											<?php if ( 'new' === $st ) : ?>
												<span class="wsp-menu-badge-red" style="margin:0;"><?php esc_html_e( 'New', 'wsp-elementor-product' ); ?></span>
											<?php elseif ( 'replied' === $st ) : ?>
												<span class="wsp-notif-badge is-ok"><?php echo esc_html( sprintf( __( 'Replied (%d×)', 'wsp-elementor-product' ), max( 1, (int) $r['reply_count'] ) ) ); ?></span>
											<?php else : ?>
												<span class="wsp-dep-badge"><?php echo esc_html( ucfirst( $st ) ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;">
												<button type="button" class="button button-primary button-small"
													data-cm-open-compose
													data-id="<?php echo absint( $cid ); ?>"
													data-name="<?php echo esc_attr( $c_name ); ?>"
													data-email="<?php echo esc_attr( $c_mail ); ?>"
													data-phone="<?php echo esc_attr( $c_tel ); ?>"
													data-lang="<?php echo esc_attr( $c_lang ); ?>"
													data-subject="<?php echo esc_attr( (string) $r['subject'] ); ?>"
													data-channel="<?php echo '' !== $c_mail ? 'email' : 'sms'; ?>">
													<?php esc_html_e( 'Send Email / SMS', 'wsp-elementor-product' ); ?>
												</button>
												<?php if ( '' !== $wa_url ) : ?>
													<a href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small" onclick="wspCmLogWhatsApp(<?php echo absint( $cid ); ?>);"><?php esc_html_e( 'WhatsApp', 'wsp-elementor-product' ); ?></a>
												<?php endif; ?>
												<?php if ( $is_new ) : ?>
													<button type="button" class="button button-small" onclick="wspCmMarkStatus(<?php echo absint( $cid ); ?>, 'read', this);"><?php esc_html_e( 'Mark Read', 'wsp-elementor-product' ); ?></button>
												<?php endif; ?>
												<button type="button" class="button button-small" style="color:#b91c1c;" onclick="wspCmDelete(<?php echo absint( $cid ); ?>, this);"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></button>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</section>

			<!-- Direct Reply / Compose Modal -->
			<div id="wsp-cm-modal" style="display:none;position:fixed;inset:0;z-index:100050;background:rgba(15,23,42,.58);align-items:center;justify-content:center;padding:18px;">
				<div style="background:#fff;border-radius:14px;max-width:620px;width:100%;padding:22px;box-shadow:0 24px 60px rgba(0,0,0,.28);">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
						<h3 style="margin:0;font-size:17px;" id="wsp-cm-modal-title"><?php esc_html_e( 'Send Direct Email / SMS', 'wsp-elementor-product' ); ?></h3>
						<button type="button" class="button" onclick="document.getElementById('wsp-cm-modal').style.display='none';">✕</button>
					</div>
					<form id="wsp-cm-modal-form" onsubmit="return wspCmSendModal(this);" style="display:grid;gap:10px;">
						<input type="hidden" name="contact_id" id="wsp-cm-m-id" value="0" />
						<input type="hidden" name="contact_name" id="wsp-cm-m-name" value="" />
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Email Address', 'wsp-elementor-product' ); ?></label>
								<input type="email" name="to_email" id="wsp-cm-m-email" style="width:100%;" />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Phone Number', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="to_phone" id="wsp-cm-m-phone" style="width:100%;" />
							</div>
						</div>
						<div style="display:grid;grid-template-columns:1fr 110px 1fr;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></label>
								<select name="channel" id="wsp-cm-m-channel" style="width:100%;">
									<option value="email"><?php esc_html_e( 'Email', 'wsp-elementor-product' ); ?></option>
									<option value="sms"><?php esc_html_e( 'SMS', 'wsp-elementor-product' ); ?></option>
									<option value="both"><?php esc_html_e( 'Both Email & SMS', 'wsp-elementor-product' ); ?></option>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Language', 'wsp-elementor-product' ); ?></label>
								<select name="lang" id="wsp-cm-m-lang" style="width:100%;">
									<?php foreach ( $cm_site_langs as $clc ) : ?>
										<option value="<?php echo esc_attr( $clc ); ?>"><?php echo esc_html( strtoupper( $clc ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Coupon Code (Optional)', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="coupon_code" id="wsp-cm-m-coupon" style="width:100%;" placeholder="WELCOME10" />
							</div>
						</div>
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Subject', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="subject" id="wsp-cm-m-subject" style="width:100%;" />
						</div>
						<div>
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:3px;">
								<label style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Message', 'wsp-elementor-product' ); ?></label>
								<div style="display:flex;gap:6px;">
									<button type="button" class="button button-small" onclick="wspCmApplyTemplate('reply');"><?php esc_html_e( 'Template: Reply', 'wsp-elementor-product' ); ?></button>
									<button type="button" class="button button-small" onclick="wspCmApplyTemplate('offer');"><?php esc_html_e( 'Template: Special Offer', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
							<textarea name="message" id="wsp-cm-m-message" rows="5" style="width:100%;" required></textarea>
						</div>
						<div id="wsp-cm-m-status" style="font-size:12.5px;font-weight:600;"></div>
						<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
							<a href="#" target="_blank" rel="noopener noreferrer" id="wsp-cm-m-wa" class="button button-secondary" style="display:none;" onclick="wspCmLogWhatsApp(parseInt(document.getElementById('wsp-cm-m-id').value || '0', 10));"><?php esc_html_e( 'Open in WhatsApp', 'wsp-elementor-product' ); ?></a>
							<div style="display:flex;gap:8px;margin-inline-start:auto;">
								<button type="button" class="button" onclick="document.getElementById('wsp-cm-modal').style.display='none';"><?php esc_html_e( 'Cancel', 'wsp-elementor-product' ); ?></button>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Message', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
					</form>
				</div>
			</div>
		</div>
		<script>
		(function(){
			var pageEl = document.querySelector('[data-wsp-cm-page]');
			var nonce  = pageEl ? pageEl.getAttribute('data-nonce') : '';
			var ajaxUrl = '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>';
			var storeName = '<?php echo esc_js( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>';

			function postCm(action, fd) {
				fd.append('action', action);
				fd.append('nonce', nonce);
				return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function(r){ return r.json(); });
			}

			document.addEventListener('click', function(e){
				var btn = e.target.closest('[data-cm-open-compose]');
				if (!btn) return;
				var id = btn.getAttribute('data-id') || '0';
				var name = btn.getAttribute('data-name') || '';
				var email = btn.getAttribute('data-email') || '';
				var phone = btn.getAttribute('data-phone') || '';
				var lang = btn.getAttribute('data-lang') || 'en';
				var subj = btn.getAttribute('data-subject') || '';
				var ch = btn.getAttribute('data-channel') || 'email';

				document.getElementById('wsp-cm-m-id').value = id;
				document.getElementById('wsp-cm-m-name').value = name;
				document.getElementById('wsp-cm-m-email').value = email;
				document.getElementById('wsp-cm-m-phone').value = phone;
				var langSel = document.getElementById('wsp-cm-m-lang');
				var hasOpt = false;
				for (var oi = 0; oi < langSel.options.length; oi++) {
					if (langSel.options[oi].value === lang) { hasOpt = true; break; }
				}
				langSel.value = hasOpt ? lang : (langSel.options[0] ? langSel.options[0].value : 'en');
				var resolvedLang = langSel.value || 'en';
				var defSubjMap = {
					de: 'Nachricht von ' + storeName,
					fr: 'Message de ' + storeName,
					fa: 'پیام از طرف ' + storeName,
					en: 'Message from ' + storeName
				};
				document.getElementById('wsp-cm-m-channel').value = ch;
				document.getElementById('wsp-cm-m-subject').value = subj ? ('Re: ' + subj) : (defSubjMap[resolvedLang] || defSubjMap.en);
				document.getElementById('wsp-cm-m-message').value = '';
				document.getElementById('wsp-cm-m-status').textContent = '';

				var waBtn = document.getElementById('wsp-cm-m-wa');
				var digits = phone.replace(/\D+/g, '');
				if (digits.length >= 7) {
					if (digits.indexOf('09') === 0 && digits.length === 11) digits = '98' + digits.slice(1);
					waBtn.href = 'https://wa.me/' + digits;
					waBtn.style.display = 'inline-block';
				} else {
					waBtn.style.display = 'none';
				}
				document.getElementById('wsp-cm-modal').style.display = 'flex';
			});

			window.wspCmApplyTemplate = function(kind) {
				var lang = document.getElementById('wsp-cm-m-lang').value || 'en';
				var name = document.getElementById('wsp-cm-m-name').value || '';
				var t = {
					reply: {
						fa: (name ? name + ' عزیز،\n' : '') + 'با تشکر از پیام شما در ' + storeName + '. در پاسخ به پیام شما باید عرض کنیم که تیم ما آماده راهنمایی بیشتر شماست.',
						de: (name ? 'Hallo ' + name + ',\n' : '') + 'vielen Dank für Ihre Nachricht an ' + storeName + '. Gerne helfen wir Ihnen direkt weiter.',
						fr: (name ? 'Bonjour ' + name + ',\n' : '') + 'merci pour votre message chez ' + storeName + '. Voici notre réponse à votre demande.',
						en: (name ? 'Hi ' + name + ',\n' : '') + 'thank you for reaching out to ' + storeName + '. In response to your message, our team is happy to assist you.'
					},
					offer: {
						fa: (name ? name + ' عزیز،\n' : '') + 'برای شما در ' + storeName + ' یک کد تخفیف ویژه در نظر گرفته‌ایم. می‌توانید در سفارش بعدی از آن استفاده کنید.',
						de: (name ? 'Hallo ' + name + ',\n' : '') + 'wir haben ein exklusives Angebot für Sie bei ' + storeName + ' vorbereitet.',
						fr: (name ? 'Bonjour ' + name + ',\n' : '') + 'nous avons préparé une offre spéciale rien que pour vous chez ' + storeName + '.',
						en: (name ? 'Hi ' + name + ',\n' : '') + 'we prepared a special personal offer for you at ' + storeName + '. Feel free to use it on your next order!'
					}
				};
				document.getElementById('wsp-cm-m-message').value = (t[kind] && t[kind][lang]) ? t[kind][lang] : t[kind].en;
			};

			window.wspCmSendQuick = function(form) {
				var st = document.getElementById('wsp-cm-quick-status');
				var fd = new FormData(form);
				st.style.color = '#475569';
				st.textContent = '<?php echo esc_js( __( 'Sending...', 'wsp-elementor-product' ) ); ?>';
				postCm('<?php echo esc_js( self::AJAX_SEND ); ?>', fd).then(function(res){
					if (res && res.success) {
						st.style.color = '#15803d';
						st.textContent = res.data.message + (res.data.warning ? ' (' + res.data.warning + ')' : '');
						form.reset();
						setTimeout(function(){ window.location.reload(); }, 900);
					} else {
						st.style.color = '#b91c1c';
						st.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error';
					}
				});
				return false;
			};

			window.wspCmSendModal = function(form) {
				var st = document.getElementById('wsp-cm-m-status');
				var fd = new FormData(form);
				st.style.color = '#475569';
				st.textContent = '<?php echo esc_js( __( 'Sending...', 'wsp-elementor-product' ) ); ?>';
				postCm('<?php echo esc_js( self::AJAX_SEND ); ?>', fd).then(function(res){
					if (res && res.success) {
						st.style.color = '#15803d';
						st.textContent = res.data.message + (res.data.warning ? ' (' + res.data.warning + ')' : '');
						setTimeout(function(){ window.location.reload(); }, 800);
					} else {
						st.style.color = '#b91c1c';
						st.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error';
					}
				});
				return false;
			};

			window.wspCmAddContact = function(form) {
				var st = document.getElementById('wsp-cm-add-status');
				var fd = new FormData(form);
				st.style.color = '#475569';
				st.textContent = '<?php echo esc_js( __( 'Saving...', 'wsp-elementor-product' ) ); ?>';
				postCm('<?php echo esc_js( self::AJAX_ADD ); ?>', fd).then(function(res){
					if (res && res.success) {
						window.location.reload();
					} else {
						st.style.color = '#b91c1c';
						st.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error';
					}
				});
				return false;
			};

			window.wspCmSyncSources = function(btn) {
				btn.disabled = true;
				postCm('<?php echo esc_js( self::AJAX_SYNC ); ?>', new FormData()).then(function(){
					window.location.reload();
				});
			};

			window.wspCmMarkStatus = function(id, status, btn) {
				if (btn) btn.disabled = true;
				var fd = new FormData();
				fd.append('contact_id', id);
				fd.append('status', status);
				postCm('<?php echo esc_js( self::AJAX_STATUS ); ?>', fd).then(function(){
					window.location.reload();
				});
			};

			window.wspCmMarkAllRead = function(btn) {
				if (btn) btn.disabled = true;
				var fd = new FormData();
				fd.append('status', 'mark_all_read');
				postCm('<?php echo esc_js( self::AJAX_STATUS ); ?>', fd).then(function(){
					window.location.reload();
				});
			};

			window.wspCmDelete = function(id, btn) {
				if (!confirm('<?php echo esc_js( __( 'Delete this contact record?', 'wsp-elementor-product' ) ); ?>')) return;
				if (btn) btn.disabled = true;
				var fd = new FormData();
				fd.append('contact_id', id);
				postCm('<?php echo esc_js( self::AJAX_DELETE ); ?>', fd).then(function(){
					window.location.reload();
				});
			};

			window.wspCmLogWhatsApp = function(id) {
				if (!id || id <= 0) return;
				var fd = new FormData();
				fd.append('contact_id', id);
				fd.append('channel', 'whatsapp_log');
				fd.append('message', 'WhatsApp outreach opened');
				postCm('<?php echo esc_js( self::AJAX_SEND ); ?>', fd);
			};

			window.wspCmOpenQuickWhatsApp = function() {
				var phone = (document.getElementById('wsp-cm-quick-phone') || {}).value || '';
				var text = (document.getElementById('wsp-cm-quick-msg') || {}).value || '';
				var digits = phone.replace(/\D+/g, '');
				if (digits.length < 7) {
					alert('<?php echo esc_js( __( 'Please enter a valid phone number first.', 'wsp-elementor-product' ) ); ?>');
					return;
				}
				if (digits.indexOf('09') === 0 && digits.length === 11) digits = '98' + digits.slice(1);
				window.open('https://wa.me/' + digits + (text ? ('?text=' + encodeURIComponent(text)) : ''), '_blank', 'noopener');
			};
		})();
		</script>
		<?php
	}
}
