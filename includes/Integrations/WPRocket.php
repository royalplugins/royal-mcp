<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Rocket: cache status, clearing and preload.
 *
 * Every action goes through WP Rocket's own public functions and hooks
 * (rocket_clean_domain, rocket_clean_files, rocket_clean_home,
 * rocket_clean_minify, get_rocket_option and its preload reset), so its own
 * follow-up work (preload, CDN and Cloudflare purges) runs as when the action
 * is started from its admin bar. No outside requests are made here.
 */
class WPRocket {

	const PLUGIN = 'WP Rocket';

	/** Settings returned by wprocket_get_cache_status. Keys, tokens and account details are never listed. */
	const SETTINGS = [
		'mobile_cache'          => 'cache_mobile',
		'separate_mobile_cache' => 'do_caching_mobile_files',
		'logged_in_user_cache'  => 'cache_logged_user',
		'preload'               => 'manual_preload',
		'minify_css'            => 'minify_css',
		'minify_js'             => 'minify_js',
		'remove_unused_css'     => 'remove_unused_css',
		'delay_js'              => 'delay_js',
		'defer_js'              => 'defer_all_js',
		'lazyload_images'       => 'lazyload',
		'lazyload_iframes'      => 'lazyload_iframes',
		'cdn'                   => 'cdn',
	];

	public static function is_available() {
		return defined( 'WP_ROCKET_VERSION' ) && function_exists( 'rocket_clean_domain' ) && function_exists( 'rocket_clean_files' );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'wprocket_get_cache_status',
				'description' => 'WP Rocket status: plugin version, whether WordPress is set up to serve its page cache (WP_CACHE and the advanced-cache.php drop-in), how long pages stay cached, whether preload is on, and which optimisations are on (mobile cache, logged-in user cache, CSS/JS minify, remove unused CSS, delay and defer JS, lazy load, CDN). Licence keys and account details are never returned. Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'wprocket_clear_cache',
				'description' => 'Clear the whole WP Rocket page cache through WP Rocket\'s own rocket_clean_domain (the same as "Clear and preload cache" in its admin bar): WP Rocket then runs its own follow-up work, including preload when it is on and CDN or Cloudflare purges it is set up for. include_minified true also clears its minified CSS/JS files. Refused while a content import is running. Pages are cached again as visitors load them or by preload; site content is untouched; there is no undo. Returns cleared true when WP Rocket confirms the clear, false when it found nothing to clear. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'include_minified' => [ 'type' => 'boolean', 'description' => 'Also clear the minified CSS and JS files. Default false.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'wprocket_purge_url',
				'description' => 'Clear WP Rocket\'s cached copy of one page on this site, through WP Rocket\'s own rocket_clean_files (rocket_clean_home for the home page). url must be a full address on this site without a query string; addresses on other sites and admin pages are refused. Returns cleared true when WP Rocket confirms the copy was removed, false with a reason when it found no cached copy, or status requested when this WP Rocket version does not report back. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'url' => [ 'type' => 'string', 'description' => 'Full address on this site, e.g. https://example.com/about/.' ],
					],
					'required'             => [ 'url' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'wprocket_preload',
				'description' => 'Start WP Rocket\'s preload: WP Rocket rebuilds its list of pages from the sitemap and visits them in the background through its own queue, so they are cached before visitors arrive. Needs preload switched on in WP Rocket\'s settings (wprocket_get_cache_status shows it); refused otherwise. Existing cached pages are not cleared (use wprocket_clear_cache for that, which preloads afterwards on its own). Returns status started; preload progress is shown in WP Rocket\'s dashboard. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// Capability before availability, so a low-privilege caller cannot learn which plugins are installed.
		CachePlugins::require_admin( self::PLUGIN );
		if ( ! self::is_available() ) {
			throw new \Exception( 'WP Rocket is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'wprocket_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'wprocket_clear_cache':
				CachePlugins::check_args( $args, [ 'include_minified' ] );
				return self::clear_all( CachePlugins::flag( $args, 'include_minified' ) );
			case 'wprocket_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				return self::purge_url( CachePlugins::check_url( $args['url'] ?? null ) );
			case 'wprocket_preload':
				CachePlugins::check_args( $args, [] );
				return self::preload();
			default:
				throw new \Exception( 'Unknown WP Rocket tool: ' . esc_html( $name ) );
		}
	}

	private static function option( $key ) {
		return function_exists( 'get_rocket_option' ) ? get_rocket_option( $key ) : null;
	}

	private static function importing() {
		return function_exists( 'rocket_is_importing' ) && rocket_is_importing();
	}

	private static function status() {
		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$settings[ $label ] = (bool) self::option( $key );
		}
		$interval = (int) self::option( 'purge_cron_interval' );
		$unit     = (string) self::option( 'purge_cron_unit' );
		$units    = [ 'MINUTE_IN_SECONDS' => MINUTE_IN_SECONDS, 'HOUR_IN_SECONDS' => HOUR_IN_SECONDS, 'DAY_IN_SECONDS' => DAY_IN_SECONDS ];
		return [
			'plugin_version'        => (string) WP_ROCKET_VERSION,
			'wp_cache_constant'     => defined( 'WP_CACHE' ) && WP_CACHE,
			'advanced_cache_dropin' => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'cache_lifespan'        => $interval > 0 ? [ 'value' => $interval, 'unit' => strtolower( str_replace( '_IN_SECONDS', '', $unit ) ), 'seconds' => isset( $units[ $unit ] ) ? $interval * $units[ $unit ] : null ] : null,
			'import_running'        => self::importing(),
			'settings'              => $settings,
		];
	}

	private static function clear_all( $minified ) {
		if ( self::importing() ) {
			throw new Tool_Refusal( 'import_running', 'A content import is running; WP Rocket does not clear its cache during an import. Try again when it has finished.' );
		}
		if ( did_action( 'rocket_after_clean_domain' ) ) {
			return CachePlugins::result( true, [ 'scope' => 'all', 'note' => 'WP Rocket\'s cache was already cleared earlier in this request.' ] );
		}
		$before = did_action( 'rocket_after_clean_domain' );
		$ret    = CachePlugins::quietly( static function () {
			return rocket_clean_domain();
		} );
		$extra = [ 'scope' => 'all', 'preload_follows' => (bool) self::option( 'manual_preload' ) ];
		if ( $minified ) {
			if ( function_exists( 'rocket_clean_minify' ) ) {
				CachePlugins::quietly( static function () {
					rocket_clean_minify();
				} );
				$extra['minified_cleared'] = true;
			} else {
				$extra['minified_cleared'] = false;
			}
		}
		if ( false === $ret ) {
			return CachePlugins::result( false, $extra + [ 'reason' => 'no_cacheable_urls', 'note' => 'WP Rocket found no cacheable addresses for this site.' ] );
		}
		return CachePlugins::result( did_action( 'rocket_after_clean_domain' ) > $before ? true : null, $extra, 'WP Rocket took the request but did not confirm it.' );
	}

	private static function purge_url( $url ) {
		if ( CachePlugins::is_home( $url ) && function_exists( 'rocket_clean_home' ) ) {
			CachePlugins::quietly( static function () {
				rocket_clean_home();
			} );
			return CachePlugins::result( null, [ 'scope' => 'url', 'url' => $url ], 'WP Rocket cleared the home page through rocket_clean_home, which does not report back.' );
		}
		$ret = CachePlugins::quietly( static function () use ( $url ) {
			return rocket_clean_files( [ $url ] );
		} );
		if ( is_array( $ret ) && $ret ) {
			$done = (bool) reset( $ret );
			$out  = [ 'scope' => 'url', 'url' => $url ];
			if ( ! $done ) {
				$out['reason'] = 'no_cached_copy';
				$out['note']   = 'WP Rocket found no cached copy of this page, or file permissions kept it from removing one.';
			}
			return CachePlugins::result( $done, $out );
		}
		return CachePlugins::result( null, [ 'scope' => 'url', 'url' => $url ], 'This WP Rocket version does not report whether the page was removed.' );
	}

	private static function preload() {
		if ( ! self::option( 'manual_preload' ) ) {
			throw new Tool_Refusal( 'preload_off', 'Preload is switched off in WP Rocket\'s settings (Preload > Activate Preloading). Switch it on in WP Rocket first.' );
		}
		if ( has_action( 'rocket_reset_preload' ) ) {
			CachePlugins::quietly( static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by WP Rocket
				do_action( 'rocket_reset_preload' );
			} );
			return [ 'started' => true, 'status' => 'started', 'note' => 'WP Rocket is rebuilding its page list from the sitemap and preloads the pages in the background.' ];
		}
		if ( function_exists( 'run_rocket_sitemap_preload' ) ) {
			CachePlugins::quietly( static function () {
				run_rocket_sitemap_preload();
			} );
			return [ 'started' => true, 'status' => 'started', 'note' => 'WP Rocket preloads the pages from the sitemap in the background.' ];
		}
		throw new Tool_Refusal( 'preload_unavailable', 'This WP Rocket version offers no preload start that Royal MCP can use. Start the preload from WP Rocket\'s dashboard.' );
	}
}
