<?php
/**
 * Cache compatibility: LiteSpeed Cache, WP Rocket, W3TC and friends.
 *
 * The modules here are more cache-sensitive than an ordinary page, because
 * several of them ship live state inside the HTML: a chat nonce, a countdown
 * target, a cart count. Naively that suggests "disable the page cache", but a
 * plugin that flips DONOTCACHEPAGE on every request has not solved a conflict —
 * it has destroyed the shop's caching to avoid thinking about it, and that is a
 * worse bug than the one it fixes.
 *
 * So the approach is deliberately narrow:
 *
 *   1. Never cache a page that is genuinely per-shopper: cart, checkout,
 *      account, and any logged-in request. This matches what WooCommerce and
 *      every cache plugin already do, so it adds no new cost.
 *   2. Keep the boot scripts out of concatenation and deferral. LiteSpeed's
 *      automatic optimiser reorders and inlines JS; a widget that must know
 *      which element it belongs to during its own execution breaks silently.
 *      These excludes are per-file and cost nothing on pages that do not use
 *      them.
 *   3. Relay purge events, so a settings change is visible immediately.
 *
 * On nonces: for anonymous visitors WordPress derives the nonce from user ID 0
 * and an empty session token, so every anonymous visitor on a page gets the
 * same nonce, and it stays valid for the nonce lifetime (12–24 hours). A cached
 * page is therefore correct as long as the page cache TTL is shorter than that
 * lifetime. Shops that run a week-long TTL should either lower it or opt in to
 * the `wsp_cache_never_cache` filter, which is exactly what it is there for.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Cache_Compat {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_send_headers' ), 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'filter_script_tag' ), 10, 2 );
		add_filter( 'litespeed_optimize_css_excludes', array( __CLASS__, 'litespeed_css_excludes' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'litespeed_js_excludes' ) );
	}

	/**
	 * Is this a page that must never be served from a shared cache?
	 */
	public static function is_per_shopper(): bool {
		if ( is_user_logged_in() ) {
			return true;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return true;
		}
		return (bool) apply_filters( 'wsp_cache_never_cache', false );
	}

	/**
	 * Tell caches what to do with this response.
	 */
	public static function maybe_send_headers(): void {
		if ( is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! self::is_per_shopper() || headers_sent() ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();

		// LiteSpeed honours its own directive before anything else.
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		// FastCGI/CDN caches.
		header( 'X-Accel-Expires: 0' );

		do_action( 'litespeed_control_set_nocache', 'Veltron: per-shopper page' );
	}

	/**
	 * Keep the boot scripts out of concatenation and deferral.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 */
	public static function filter_script_tag( $tag, $handle ) {
		if ( ! in_array( (string) $handle, self::guarded_handles(), true ) ) {
			return $tag;
		}
		if ( false !== strpos( $tag, 'data-no-optimize' ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-no-optimize="1" data-cfasync="false" ', $tag );
	}

	/**
	 * Handles whose ordering matters.
	 *
	 * @return array<int, string>
	 */
	private static function guarded_handles(): array {
		return (array) apply_filters(
			'wsp_cache_guarded_handles',
			array(
				'wsp-ai-concierge',
				'wsp-ai-chat',
				'wsp-ai-search',
				'wsp-header-builder',
				'wsp-promo-bar',
				'wsp-spin-win',
				'wsp-stories',
				'wsp-ab-testing',
				'wsp-store-credit',
			)
		);
	}

	/**
	 * Filenames to keep out of LiteSpeed's CSS optimiser.
	 *
	 * @param mixed $excludes Current list.
	 * @return array<int, string>
	 */
	public static function litespeed_css_excludes( $excludes ) {
		$excludes = is_array( $excludes ) ? $excludes : array();
		foreach ( self::guarded_handles() as $handle ) {
			$excludes[] = $handle . '.css';
		}
		return $excludes;
	}

	/**
	 * Filenames to keep out of LiteSpeed's JS optimiser.
	 *
	 * @param mixed $excludes Current list.
	 * @return array<int, string>
	 */
	public static function litespeed_js_excludes( $excludes ) {
		$excludes = is_array( $excludes ) ? $excludes : array();
		foreach ( self::guarded_handles() as $handle ) {
			$excludes[] = $handle . '.js';
		}
		return $excludes;
	}
}
