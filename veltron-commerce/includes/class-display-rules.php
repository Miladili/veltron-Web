<?php
/**
 * Display rules shared by every storefront surface that can be switched on.
 *
 * Tidio's defining feature is not the chat bubble — it is that the bubble obeys
 * a rule set instead of appearing unconditionally. "Show on the shop and product
 * pages but not in the checkout, only to visitors on desktop, only Monday to
 * Friday between 09:00 and 18:00, and never to logged-in customers" is a normal
 * request from a shop owner, and a module that only knows "on" or "off" cannot
 * satisfy it.
 *
 * This is deliberately a separate class rather than a flag on each module: the
 * rules are identical for the concierge, the live chat, the promo bar and the
 * spin-to-win, and duplicating the evaluation four times is how those four drift
 * apart.
 *
 * Rule shape (all keys optional):
 *
 *     array(
 *         'pages'    => 'all' | 'include' | 'exclude',
 *         'match'    => array( 'home', 'shop', 'product', 'category', 'cart',
 *                              'checkout', 'account', 'search', 'blog' ),
 *         'urls'     => array( '/sale/*', '/category/uhren' ),   // include
 *         'not_urls' => array( '/checkout', '/my-account' ),     // exclude
 *         'devices'  => array( 'desktop', 'mobile', 'tablet' ),  // empty = all
 *         'audience' => 'everyone' | 'guests' | 'customers',
 *         'days'     => array( 1, 2, 3, 4, 5 ),                  // 0 = Sunday
 *         'from'     => '09:00',
 *         'to'       => '18:00',
 *     )
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Display_Rules {

	/**
	 * The surface keys that can carry rules.
	 *
	 * @return array<int, string>
	 */
	public static function surfaces(): array {
		return (array) apply_filters(
			'wsp_display_rule_surfaces',
			array( 'ai_concierge', 'ai_live_chat', 'promo_bar', 'spin_win', 'ai_search' )
		);
	}

	/**
	 * Rule defaults for a surface.
	 *
	 * Defaults are intentionally permissive — "all pages, everyone, always" —
	 * because a shop that never opens the rules screen must not silently lose a
	 * module it switched on.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'pages'    => 'all',
			'match'    => array(),
			'urls'     => array(),
			'not_urls' => array(),
			'devices'  => array(),
			'audience' => 'everyone',
			'days'     => array( 0, 1, 2, 3, 4, 5, 6 ),
			'from'     => '',
			'to'       => '',
		);
	}

	/**
	 * Stored rules for one surface.
	 *
	 * @param string $surface Surface key.
	 * @return array<string, mixed>
	 */
	public static function rules( string $surface ): array {
		$all = get_option( 'wsp_display_rules', array() );
		$all = is_array( $all ) ? $all : array();
		$raw = isset( $all[ $surface ] ) && is_array( $all[ $surface ] ) ? $all[ $surface ] : array();

		$out = self::defaults();
		foreach ( $out as $k => $v ) {
			if ( array_key_exists( $k, $raw ) ) {
				$out[ $k ] = is_array( $v ) ? (array) $raw[ $k ] : $raw[ $k ];
			}
		}
		return $out;
	}

	/**
	 * Persist rules for one surface.
	 *
	 * @param string               $surface Surface key.
	 * @param array<string, mixed> $rules   Rules.
	 */
	public static function save( string $surface, array $rules ): void {
		$all = get_option( 'wsp_display_rules', array() );
		$all = is_array( $all ) ? $all : array();

		$clean              = self::defaults();
		$clean['pages']     = in_array( (string) ( $rules['pages'] ?? 'all' ), array( 'all', 'include', 'exclude' ), true ) ? (string) $rules['pages'] : 'all';
		$clean['match']     = array_values( array_intersect( (array) ( $rules['match'] ?? array() ), self::page_keys() ) );
		$clean['urls']      = self::clean_patterns( (array) ( $rules['urls'] ?? array() ) );
		$clean['not_urls']  = self::clean_patterns( (array) ( $rules['not_urls'] ?? array() ) );
		$clean['devices']   = array_values( array_intersect( (array) ( $rules['devices'] ?? array() ), array( 'desktop', 'mobile', 'tablet' ) ) );
		$clean['audience']  = in_array( (string) ( $rules['audience'] ?? 'everyone' ), array( 'everyone', 'guests', 'customers' ), true ) ? (string) $rules['audience'] : 'everyone';
		$clean['days']      = array_values( array_filter( array_map( 'intval', (array) ( $rules['days'] ?? array( 0, 1, 2, 3, 4, 5, 6 ) ) ), static function ( $d ) {
			return $d >= 0 && $d <= 6;
		} ) );
		$clean['from']      = self::clean_time( (string) ( $rules['from'] ?? '' ) );
		$clean['to']        = self::clean_time( (string) ( $rules['to'] ?? '' ) );

		$all[ $surface ] = $clean;
		update_option( 'wsp_display_rules', $all, false );
	}

	/**
	 * Should the surface render on this request?
	 *
	 * @param string $surface Surface key.
	 */
	public static function allowed( string $surface ): bool {
		$rules = self::rules( $surface );

		// A filter first, so a site can override without owning the screen.
		$forced = apply_filters( 'wsp_display_rule_allowed', null, $surface, $rules );
		if ( null !== $forced ) {
			return (bool) $forced;
		}

		return self::check_pages( $rules )
			&& self::check_urls( $rules )
			&& self::check_audience( $rules )
			&& self::check_schedule( $rules )
			&& self::check_device( $rules );
	}

	/**
	 * Can this surface appear on the current page type?
	 *
	 * @param array<string, mixed> $rules Rules.
	 */
	private static function check_pages( array $rules ): bool {
		if ( 'all' === (string) $rules['pages'] || empty( $rules['match'] ) ) {
			return true;
		}
		$here  = self::current_page_key();
		$hit   = '' !== $here && in_array( $here, (array) $rules['match'], true );
		// Cart/checkout/account are always excluded from a "show on" rule that
		// does not list them: money pages are not the place for an upsell bubble,
		// and a shop owner ticking "product pages" does not mean "also checkout".
		if ( 'include' === (string) $rules['pages'] ) {
			return $hit;
		}
		return ! $hit; // exclude.
	}

	/**
	 * Do the URL patterns allow this request?
	 *
	 * @param array<string, mixed> $rules Rules.
	 */
	private static function check_urls( array $rules ): bool {
		$path = self::current_path();

		foreach ( (array) $rules['not_urls'] as $pattern ) {
			if ( self::matches( $path, (string) $pattern ) ) {
				return false;
			}
		}
		if ( empty( $rules['urls'] ) ) {
			return true;
		}
		foreach ( (array) $rules['urls'] as $pattern ) {
			if ( self::matches( $path, (string) $pattern ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Guests only, customers only, or everyone.
	 *
	 * @param array<string, mixed> $rules Rules.
	 */
	private static function check_audience( array $rules ): bool {
		$logged = is_user_logged_in();
		if ( 'guests' === (string) $rules['audience'] ) {
			return ! $logged;
		}
		if ( 'customers' === (string) $rules['audience'] ) {
			return $logged;
		}
		return true;
	}

	/**
	 * Day-of-week and time-of-day window.
	 *
	 * Evaluated in the site's own timezone, because "open 9 to 6" means the
	 * shop's 9 to 6, not the server's.
	 *
	 * @param array<string, mixed> $rules Rules.
	 */
	private static function check_schedule( array $rules ): bool {
		$has_days = is_array( $rules['days'] ) && count( $rules['days'] ) < 7;
		$has_time = '' !== (string) $rules['from'] && '' !== (string) $rules['to'];
		if ( ! $has_days && ! $has_time ) {
			return true;
		}

		$now   = (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$day   = (int) gmdate( 'w', $now );
		$clock = gmdate( 'H:i', $now );

		if ( $has_days && ! in_array( $day, array_map( 'intval', (array) $rules['days'] ), true ) ) {
			return false;
		}
		if ( ! $has_time ) {
			return true;
		}

		$from = (string) $rules['from'];
		$to   = (string) $rules['to'];

		// A window that wraps past midnight ("20:00" to "02:00") is a normal late
		// shift, not an empty window. Comparing as plain strings would make it
		// never match.
		if ( $from <= $to ) {
			return $clock >= $from && $clock <= $to;
		}
		return $clock >= $from || $clock <= $to;
	}

	/**
	 * Desktop / mobile / tablet targeting.
	 *
	 * Server-side this can only be a best guess from the user agent; that is the
	 * same trade-off every chat plugin makes, and it is why the rule is a coarse
	 * device class rather than a screen-width range.
	 *
	 * @param array<string, mixed> $rules Rules.
	 */
	private static function check_device( array $rules ): bool {
		$want = (array) $rules['devices'];
		if ( empty( $want ) ) {
			return true;
		}
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		$tablet = (bool) preg_match( '/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $ua );
		$mobile = ! $tablet && (bool) preg_match( '/iphone|ipod|android.*mobile|windows phone|blackberry|mobile/i', $ua );
		$here   = $tablet ? 'tablet' : ( $mobile ? 'mobile' : 'desktop' );
		return in_array( $here, $want, true );
	}

	/**
	 * Page-type keys a rule can name.
	 *
	 * @return array<int, string>
	 */
	public static function page_keys(): array {
		return array( 'home', 'shop', 'product', 'category', 'cart', 'checkout', 'account', 'search', 'blog', 'other' );
	}

	/**
	 * Which page type is being rendered?
	 */
	public static function current_page_key(): string {
		if ( is_front_page() || is_home() ) {
			return 'home';
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'shop';
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			return 'product';
		}
		if ( function_exists( 'is_product_category' ) && ( is_product_category() || is_product_tag() ) ) {
			return 'category';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'checkout';
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			return 'account';
		}
		if ( is_search() ) {
			return 'search';
		}
		if ( is_singular( 'post' ) || is_category() || is_tag() || is_author() ) {
			return 'blog';
		}
		return 'other';
	}

	/**
	 * Path of the current request, without the query string.
	 */
	private static function current_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$pos = strpos( $uri, '?' );
		if ( false !== $pos ) {
			$uri = substr( $uri, 0, $pos );
		}
		return '/' . ltrim( $uri, '/' );
	}

	/**
	 * Glob match: `*` is any run of characters, everything else is literal.
	 *
	 * Deliberately not a regex. A shop owner typing `/sale/*` into a text field
	 * should not be able to produce a catastrophic-backtracking pattern, and
	 * "starts with /sale/" is what they actually meant.
	 *
	 * @param string $path    Request path.
	 * @param string $pattern Pattern.
	 */
	private static function matches( string $path, string $pattern ): bool {
		$pattern = trim( $pattern );
		if ( '' === $pattern ) {
			return false;
		}
		$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
		return (bool) preg_match( $regex, $path );
	}

	/**
	 * Normalise a list of URL patterns.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return array<int, string>
	 */
	private static function clean_patterns( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$row = trim( (string) $row );
			if ( '' === $row ) {
				continue;
			}
			if ( '/' !== $row[0] ) {
				$row = '/' . $row;
			}
			$out[] = $row;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Normalise an HH:MM value, or empty for "no limit".
	 *
	 * @param string $value Raw value.
	 */
	private static function clean_time( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m ) ) {
			return '';
		}
		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}

	/**
	 * Human summary of a rule set, for the dashboard card.
	 *
	 * @param string $surface Surface key.
	 */
	public static function summary( string $surface ): string {
		$r    = self::rules( $surface );
		$bits = array();

		if ( 'all' === (string) $r['pages'] || empty( $r['match'] ) ) {
			$bits[] = __( 'all pages', 'wsp-elementor-product' );
		} else {
			$bits[] = ( 'include' === (string) $r['pages'] )
				/* translators: %s: page list */
				? sprintf( __( 'only: %s', 'wsp-elementor-product' ), implode( ', ', (array) $r['match'] ) )
				/* translators: %s: page list */
				: sprintf( __( 'except: %s', 'wsp-elementor-product' ), implode( ', ', (array) $r['match'] ) );
		}
		if ( 'everyone' !== (string) $r['audience'] ) {
			$bits[] = 'guests' === (string) $r['audience'] ? __( 'guests only', 'wsp-elementor-product' ) : __( 'customers only', 'wsp-elementor-product' );
		}
		if ( ! empty( $r['devices'] ) ) {
			$bits[] = implode( '/', (array) $r['devices'] );
		}
		if ( is_array( $r['days'] ) && count( $r['days'] ) < 7 ) {
			$bits[] = (string) count( $r['days'] ) . ' ' . __( 'days', 'wsp-elementor-product' );
		}
		if ( '' !== (string) $r['from'] && '' !== (string) $r['to'] ) {
			$bits[] = (string) $r['from'] . '–' . (string) $r['to'];
		}
		if ( ! empty( $r['not_urls'] ) ) {
			/* translators: %d: count */
			$bits[] = sprintf( __( '%d URL blocks', 'wsp-elementor-product' ), count( (array) $r['not_urls'] ) );
		}
		return implode( ' · ', $bits );
	}
}
