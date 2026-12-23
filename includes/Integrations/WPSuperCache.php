<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * WP Super Cache: cache status and clearing.
 *
 * Clearing goes through WP Super Cache's own functions (wp_cache_clear_cache,
 * wpsc_delete_post_cache, wpsc_delete_url_cache), which only delete inside its
 * cache folder. A clear is refused when that folder is not a folder of its own
 * under wp-content (for example wp-content itself).
 */
class WPSuperCache {

	const PLUGIN = 'WP Super Cache';

	public static function is_available() {
		return defined( 'WPSC_VERSION_ID' ) && function_exists( 'wp_cache_clear_cache' );
	}

	/** Whether WP Super Cache is caching pages. */
	public static function page_cache_on() {
		return ! empty( $GLOBALS['cache_enabled'] );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'wpsc_get_cache_status',
				'description' => 'WP Super Cache status: plugin version, whether caching is on, whether WordPress is set up to serve it (WP_CACHE), the delivery mode (expert: files served by the web server; simple: served by PHP), cache lifetime, preload on, whether a preload is running, and the cached page counts and size as WP Super Cache last counted them on its own screen (null when it has not counted). Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'wpsc_clear_cache',
				'description' => 'Clear the whole WP Super Cache page cache through its own wp_cache_clear_cache (the same as "Delete Cache" on its screen; on multisite only this site\'s pages). Returns cleared true when WP Super Cache confirms it. Refused when its cache folder is not a folder of its own inside wp-content. Pages are cached again as visitors load them; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'wpsc_purge_url',
				'description' => 'Clear WP Super Cache\'s cached copy of one page on this site: by post when the address is a post or page (wpsc_delete_post_cache, which also clears the author page), otherwise by address (wpsc_delete_url_cache). url must be a full address on this site without a query string (WP Super Cache keeps no page with one); addresses on other sites and admin pages are refused. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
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
			throw new \Exception( 'WP Super Cache is not active' );
		}
		$args = is_array( $args ) ? $args : [];
		switch ( $name ) {
			case 'wpsc_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'wpsc_clear_cache':
				CachePlugins::check_args( $args, [] );
				list( $done, $detail ) = self::purge_everything();
				$extra = [ 'scope' => is_multisite() ? 'site' : 'all' ];
				if ( false === $done ) {
					$extra['note'] = $detail;
				}
				return CachePlugins::result( $done, $extra );
			case 'wpsc_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				$url     = CachePlugins::check_url( $args['url'] ?? null );
				$post_id = CachePlugins::post_for_url( $url );
				list( $done, $detail ) = self::purge_page( $url, $post_id );
				return CachePlugins::result( $done, [ 'scope' => 'url', 'url' => $url, 'post_id' => $post_id ?: null, 'method' => $detail ] );
			default:
				throw new \Exception( 'Unknown WP Super Cache tool: ' . esc_html( $name ) );
		}
	}

	/** The cache folder, refused unless it is a folder of its own inside wp-content. */
	private static function cache_dir() {
		$dir     = isset( $GLOBALS['cache_path'] ) && is_string( $GLOBALS['cache_path'] ) ? $GLOBALS['cache_path'] : '';
		$real    = '' !== $dir ? realpath( $dir ) : false;
		$content = realpath( WP_CONTENT_DIR );
		$norm    = static function ( $p ) {
			return rtrim( str_replace( '\\', '/', (string) $p ), '/' ) . '/';
		};
		if ( false === $real || false === $content || 0 !== strpos( $norm( $real ), $norm( $content ) ) || $norm( $real ) === $norm( $content ) ) {
			throw new Tool_Refusal( 'unsafe_cache_folder', 'WP Super Cache\'s cache folder is not a folder of its own inside wp-content, so Royal MCP does not clear it. Clear the cache from WP Super Cache\'s own screen.' );
		}
		return $real;
	}

	/** Clear the whole cache (this site's pages on multisite); [ done, detail ]. */
	public static function purge_everything() {
		self::cache_dir();
		$before = did_action( 'wp_cache_cleared' );
		CachePlugins::quietly( static function () {
			wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
		} );
		if ( did_action( 'wp_cache_cleared' ) > $before ) {
			return [ true, '' ];
		}
		return [ false, 'WP Super Cache did not confirm the clear.' ];
	}

	/** Clear one page; [ done, method ]. */
	public static function purge_page( $url, $post_id ) {
		self::cache_dir();
		if ( $post_id > 0 && function_exists( 'wpsc_delete_post_cache' ) && get_permalink( $post_id ) ) {
			$ok = CachePlugins::quietly( static function () use ( $post_id ) {
				return wpsc_delete_post_cache( (int) $post_id );
			} );
			return [ false === $ok ? false : true, 'by_post' ];
		}
		if ( ! function_exists( 'wpsc_delete_url_cache' ) ) {
			throw new \Exception( 'This version of WP Super Cache has no per-address purge.' );
		}
		// WP Super Cache matches the address against its stored home address, scheme included.
		$home = untrailingslashit( (string) get_option( 'home' ) );
		$hp   = (string) wp_parse_url( $home, PHP_URL_PATH );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$rel  = '' !== $hp && 0 === strpos( $path, $hp ) ? substr( $path, strlen( $hp ) ) : $path;
		$full = $home . ( '' !== $rel ? $rel : '/' );
		$ok   = CachePlugins::quietly( static function () use ( $full ) {
			return wpsc_delete_url_cache( $full );
		} );
		return [ false === $ok ? false : true, 'by_url' ];
	}

	private static function status() {
		$g     = $GLOBALS;
		$stats = get_option( 'supercache_stats' );
		$count = static function ( $part, $key ) use ( $stats ) {
			return is_array( $stats ) && isset( $stats[ $part ][ $key ] ) && is_numeric( $stats[ $part ][ $key ] ) ? (int) $stats[ $part ][ $key ] : null;
		};
		$file  = defined( 'WPCACHEHOME' ) ? WPCACHEHOME . 'wp-cache.php' : '';
		$life  = isset( $g['cache_max_time'] ) && is_numeric( $g['cache_max_time'] ) ? (int) $g['cache_max_time'] : null;
		return [
			'plugin_version'         => CachePlugins::header_version( $file ),
			'cache_enabled'          => ! empty( $g['cache_enabled'] ),
			'super_cache_enabled'    => ! empty( $g['super_cache_enabled'] ),
			'site_cache_disabled'    => is_multisite() && 1 === (int) get_option( 'wp_super_cache_disabled' ),
			'wp_cache_constant'      => defined( 'WP_CACHE' ) && WP_CACHE,
			'mode'                   => ! empty( $g['wp_cache_mod_rewrite'] ) ? 'expert' : 'simple',
			'cache_lifetime_seconds' => $life,
			'preload_on'             => ! empty( $g['wp_cache_preload_on'] ),
			'preload_running'        => function_exists( 'wpsc_is_preload_active' ) ? (bool) CachePlugins::quietly( 'wpsc_is_preload_active' ) : null,
			'cached_pages'           => [
				'supercache' => $count( 'supercache', 'cached' ),
				'wpcache'    => $count( 'wpcache', 'cached' ),
			],
			'stats_counted_at'       => is_array( $stats ) && isset( $stats['generated'] ) && is_numeric( $stats['generated'] ) ? gmdate( 'c', (int) $stats['generated'] ) : null,
		];
	}
}
