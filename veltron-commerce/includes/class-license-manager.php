<?php
/**
 * Feature Capability & Installation State Helper for Veltron Commerce.
 *
 * Commercial marketplace release: all features, widgets, design presets, and suites
 * are unlocked by default for licensed marketplace customers without client-side key
 * generation, remote phone-home checks, or donation prompts.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class License_Manager {

	const OPTION_KEY = 'wsp_license_state';

	/**
	 * Cached state.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $state_cache = null;

	/**
	 * Register lifecycle cleanup hooks (no admin menus or external license sync).
	 */
	public static function init(): void {
		self::unschedule_cron();
	}

	/**
	 * Clear any legacy license sync cron hook from earlier versions.
	 */
	public static function unschedule_cron(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'wsp_daily_license_sync' );
		}
	}

	/**
	 * Normalize current site domain.
	 */
	public static function get_site_domain(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return 'localhost';
		}
		$host = strtolower( trim( $host ) );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host;
	}

	/**
	 * Detect whether a domain is a local or staging environment.
	 */
	public static function is_staging_domain( string $domain = '' ): bool {
		$host = '' !== $domain ? strtolower( trim( $domain ) ) : self::get_site_domain();
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		foreach ( array( '.local', '.test', '.dev', '.invalid', '.localhost', 'staging.', 'dev.', 'test.', 'local.' ) as $marker ) {
			if ( false !== strpos( $host, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether the current user has site-administrator permissions.
	 */
	public static function is_creator_owner(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Public alias for administrator capability check.
	 */
	public static function is_owner(): bool {
		return self::is_creator_owner();
	}

	/**
	 * Default active state for commercial installations.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'status'       => 'active',
			'tier_level'   => 'commercial',
			'tier'         => 'Commercial',
			'domain'       => self::get_site_domain(),
			'expires_at'   => 'lifetime',
			'last_checked' => 0,
			'mode'         => 'marketplace',
		);
	}

	/**
	 * Return unlocked installation state.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_state(): array {
		if ( null === self::$state_cache ) {
			self::$state_cache = self::get_defaults();
		}
		return self::$state_cache;
	}

	/**
	 * Active tier identifier.
	 */
	public static function get_tier_level(): string {
		return 'commercial';
	}

	/**
	 * All features are included in the commercial build.
	 */
	public static function get_feature_min_tier( string $feature = '' ): string {
		unset( $feature );
		return 'commercial';
	}

	/**
	 * Human-readable badge label for included capabilities.
	 */
	public static function get_tier_badge_label( string $tier = '' ): string {
		unset( $tier );
		return __( 'Included', 'wsp-elementor-product' );
	}

	/**
	 * All commercial features are unconditionally unlocked.
	 */
	public static function can_use_feature( string $feature = '' ): bool {
		unset( $feature );
		return true;
	}

	/**
	 * Installation is active.
	 */
	public static function is_active(): bool {
		return true;
	}

	/**
	 * Standard WordPress / marketplace ZIP updates are supported.
	 */
	public static function can_receive_updates(): bool {
		return true;
	}

	/**
	 * Legacy no-op retained solely for backward compatibility with external templates.
	 */
	public static function render_locked_notice( string $feature = '', string $title = '' ): void {
		unset( $feature, $title );
		// Commercial release has no feature locks or upgrade prompts.
	}
}
