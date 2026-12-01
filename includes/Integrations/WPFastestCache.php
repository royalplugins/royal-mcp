<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Fastest Cache: cache status and clearing.
 *
 * Clearing goes through WP Fastest Cache's own public functions
 * (wpfc_clear_all_cache, wpfc_clear_post_cache_by_id, wpfc_clear_cache_by_url),
 * so its own clean-up and follow-up work run as when the cache is cleared from
 * its admin bar. A whole-cache clear is reported as done only when WP Fastest
 * Cache's own wpfc_delete_cache action fired for it.
 */
class WPFastestCache {

	const PLUGIN = 'WP Fastest Cache';

	/** Settings returned by wpfc_get_cache_status. CDN and other credentials are never listed. */
	const SETTINGS = [
		'cache'                => 'wpFastestCacheStatus',
		'preload'              => 'wpFastestCachePreload',
		'clear_on_new_post'    => 'wpFastestCacheNewPost',
		'clear_on_update_post' => 'wpFastestCacheUpdatePost',
		'logged_in_user_cache' => 'wpFastestCacheLoggedInUser',
		'mobile'               => 'wpFastestCacheMobile',
		'minify_html'          => 'wpFastestCacheMinifyHtml',
		'minify_css'           => 'wpFastestCacheMinifyCss',
		'combine_css'          => 'wpFastestCacheCombineCss',
		'minify_js'            => 'wpFastestCacheMinifyJs',
		'combine_js'           => 'wpFastestCacheCombineJs',
		'gzip'                 => 'wpFastestCacheGzip',
		'browser_caching'      => 'wpFastestCacheLBC',
		'render_blocking_js'   => 'wpFastestCacheRenderBlocking',
		'lazy_load'            => 'wpFastestCacheLazyLoad',
		'disable_emojis'       => 'wpFastestCacheDisableEmojis',
	];

	public static function is_available() {
		return class_exists( 'WpFastestCache', false ) && function_exists( 'wpfc_clear_all_cache' );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'wpfc_get_cache_status',
				'description' => 'WP Fastest Cache status: plugin version, whether the page cache is on, whether WordPress is set up to serve it (WP_CACHE), how many pages are cached and their size as WP Fastest Cache last counted them, and which options are on (preload, clear on new or updated post, logged-in user cache, mobile, HTML/CSS/JS minify and combine, gzip, browser caching, render-blocking JS, lazy load, emoji removal). CDN details are never returned. Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'wpfc_clear_cache',
				'description' => 'Clear the whole WP Fastest Cache page cache through its own wpfc_clear_all_cache (the same as "Clear All Cache" in its admin bar); include_minified true also clears its minified CSS/JS files. Returns cleared true when WP Fastest Cache confirms the clear, false when it could not (usually file permissions on wp-content/cache), or a refusal when clearing by code is switched off on this site. Pages are cached again as visitors load them or by WP Fastest Cache\'s preload; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'include_minified' => [ 'type' => 'boolean', 'description' => 'Also clear the minified CSS and JS files. Default false.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'wpfc_purge_url',
				'description' => 'Clear WP Fastest Cache\'s cached copy of one page on this site: by post when the address is a post or page (wpfc_clear_post_cache_by_id, which also clears the pages WP Fastest Cache links to it), otherwise by address (wpfc_clear_cache_by_url). url must be a full address on this site without a query string; addresses on other sites and admin pages are refused. WP Fastest Cache does not report back, so the answer has status requested. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'url' => [ 'type' => 'string', 'description' => 'Full address on this site, e.g. https://example.com/about/.' ],
					],
					'required'             => [ 'url' ],
					'additionalProperties' => false,
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		CachePlugins::require_admin( self::PLUGIN );
		if ( ! self::is_available() ) {
			throw new \Exception( 'WP Fastest Cache is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'wpfc_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'wpfc_clear_cache':
				CachePlugins::check_args( $args, [ 'include_minified' ] );
				$minified = CachePlugins::flag( $args, 'include_minified' );
				list( $done, $detail ) = self::purge_everything( $minified );
				$extra = [ 'scope' => 'all', 'minified_included' => $minified ];
				if ( false === $done ) {
					$extra['note'] = $detail;
				}
				return CachePlugins::result( $done, $extra );
			case 'wpfc_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				$url     = CachePlugins::check_url( $args['url'] ?? null );
				$post_id = CachePlugins::post_for_url( $url );
				list( $done, $detail ) = self::purge_page( $url, $post_id );
				return CachePlugins::result( $done, [ 'scope' => 'url', 'url' => $url, 'post_id' => $post_id ?: null, 'method' => $detail ], 'WP Fastest Cache took the request but does not report whether the page was removed.' );
			default:
				throw new \Exception( 'Unknown WP Fastest Cache tool: ' . esc_html( $name ) );
		}
	}

	/** Whether WP Fastest Cache's page cache is switched on. */
	public static function page_cache_on() {
		$raw     = get_option( 'WpFastestCache' );
		$options = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $options ) && ! empty( $options['wpFastestCacheStatus'] ) && 'off' !== $options['wpFastestCacheStatus'];
	}

	/** Clear the whole cache; [ done, detail ]. */
	public static function purge_everything( $minified ) {
		if ( defined( 'WPFC_DISABLE_HOOK_CLEAR_ALL_CACHE' ) && WPFC_DISABLE_HOOK_CLEAR_ALL_CACHE ) {
			throw new Tool_Refusal( 'clearing_disabled', 'Clearing WP Fastest Cache by code is switched off on this site (WPFC_DISABLE_HOOK_CLEAR_ALL_CACHE). Clear it from WP Fastest Cache\'s own screen.' );
		}
		$before = did_action( 'wpfc_delete_cache' );
		CachePlugins::quietly( static function () use ( $minified ) {
			wpfc_clear_all_cache( (bool) $minified );
		} );
		if ( did_action( 'wpfc_delete_cache' ) > $before ) {
			return [ true, '' ];
		}
		return [ false, 'WP Fastest Cache could not clear its cache folder (check the file permissions of wp-content/cache).' ];
	}

	/** Clear one page; [ null (not reported back), method ]. */
	public static function purge_page( $url, $post_id ) {
		if ( $post_id > 0 && function_exists( 'wpfc_clear_post_cache_by_id' ) ) {
			CachePlugins::quietly( static function () use ( $post_id ) {
				wpfc_clear_post_cache_by_id( (int) $post_id );
			} );
			return [ null, 'by_post' ];
		}
		if ( ! function_exists( 'wpfc_clear_cache_by_url' ) ) {
			throw new \Exception( 'This version of WP Fastest Cache has no per-address purge.' );
		}
		CachePlugins::quietly( static function () use ( $url ) {
			wpfc_clear_cache_by_url( (string) $url );
		} );
		return [ null, 'by_url' ];
	}

	private static function status() {
		$raw     = get_option( 'WpFastestCache' );
		$options = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$options = is_array( $options ) ? $options : [];

		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$settings[ $label ] = ! empty( $options[ $key ] ) && 'off' !== $options[ $key ];
		}
		$timeout = isset( $options['wpFastestCacheTimeOut'] ) && is_scalar( $options['wpFastestCacheTimeOut'] ) ? sanitize_key( (string) $options['wpFastestCacheTimeOut'] ) : '';
		$file    = defined( 'WPFC_MAIN_PATH' ) ? WPFC_MAIN_PATH . 'wpFastestCache.php' : '';
		return [
			'plugin_version'     => CachePlugins::header_version( $file ),
			'cache_enabled'      => $settings['cache'],
			'wp_cache_constant'  => defined( 'WP_CACHE' ) && WP_CACHE,
			'cached_pages'       => self::count_option( 'WpFastestCacheHTML' ),
			'cached_bytes'       => self::count_option( 'WpFastestCacheHTMLSIZE' ),
			'cached_mobile_pages' => self::count_option( 'WpFastestCacheMOBILE' ),
			'cache_timeout_rule' => '' !== $timeout ? $timeout : null,
			'settings'           => $settings,
		];
	}

	/** A count WP Fastest Cache stores as an option; null when it has not counted yet. */
	private static function count_option( $name ) {
		$v = get_option( $name, null );
		return is_numeric( $v ) ? (int) $v : null;
	}
}
