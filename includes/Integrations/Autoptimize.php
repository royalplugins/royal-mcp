<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autoptimize: cache status and clearing.
 *
 * Autoptimize caches the CSS and JS files it builds, not pages, so there is no
 * per-page clear. Clearing goes through its own autoptimizeCache::clearall,
 * which also tells page cache plugins to clear, as its admin bar button does.
 */
class Autoptimize {

	const PLUGIN = 'Autoptimize';

	/** Settings returned by autoptimize_get_cache_status. */
	const SETTINGS = [
		'optimize_js'        => 'autoptimize_js',
		'aggregate_js'       => 'autoptimize_js_aggregate',
		'optimize_css'       => 'autoptimize_css',
		'aggregate_css'      => 'autoptimize_css_aggregate',
		'inline_css'         => 'autoptimize_css_inline',
		'defer_css'          => 'autoptimize_css_defer',
		'optimize_html'      => 'autoptimize_html',
		'optimize_logged_in' => 'autoptimize_optimize_logged',
		'optimize_checkout'  => 'autoptimize_optimize_checkout',
	];

	public static function is_available() {
		return defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) && class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'autoptimize_get_cache_status',
				'description' => 'Autoptimize status: plugin version, whether its cache folder is available, how many optimised CSS/JS files it holds and their total size (from Autoptimize\'s own count, refreshed at most hourly on large caches), and which optimisations are on (JS, CSS, HTML, aggregation, inline and deferred CSS, logged-in users, checkout). Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'autoptimize_clear_cache',
				'description' => 'Clear Autoptimize\'s cache of optimised CSS and JS files through its own autoptimizeCache::clearall (the same as "Delete Cache" in its admin bar). Autoptimize then tells active page cache plugins to clear their pages too, at the end of the request, because cached pages point to the old files. Autoptimize caches files, not pages, so there is no per-page clear. Returns cleared true when Autoptimize confirms the clear, false when its cache folder is not available or clearing is switched off on this site. Files are rebuilt as visitors load pages; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		CachePlugins::require_admin( self::PLUGIN );
		if ( ! self::is_available() ) {
			throw new \Exception( 'Autoptimize is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'autoptimize_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'autoptimize_clear_cache':
				CachePlugins::check_args( $args, [] );
				$ret = CachePlugins::quietly( static function () {
					return \autoptimizeCache::clearall();
				} );
				$out = [ 'scope' => 'all' ];
				if ( true !== $ret ) {
					$out['note'] = 'Autoptimize did not clear its cache: its cache folder is not available or clearing is switched off on this site.';
				} else {
					$out['page_caches_follow'] = true;
				}
				return CachePlugins::result( true === $ret, $out );
			default:
				throw new \Exception( 'Unknown Autoptimize tool: ' . esc_html( $name ) );
		}
	}

	private static function option( $key ) {
		if ( class_exists( 'autoptimizeOptionWrapper' ) && method_exists( 'autoptimizeOptionWrapper', 'get_option' ) ) {
			return \autoptimizeOptionWrapper::get_option( $key );
		}
		return get_option( $key );
	}

	private static function status() {
		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$v                  = self::option( $key );
			$settings[ $label ] = ! empty( $v ) && 'off' !== $v;
		}
		$available = method_exists( 'autoptimizeCache', 'cacheavail' ) ? (bool) \autoptimizeCache::cacheavail() : null;
		$stats     = $available && method_exists( 'autoptimizeCache', 'stats' ) ? \autoptimizeCache::stats() : null;
		$files     = is_array( $stats ) && isset( $stats[0] ) ? (int) $stats[0] : ( $available ? 0 : null );
		$bytes     = is_array( $stats ) && isset( $stats[1] ) ? (int) $stats[1] : ( $available ? 0 : null );
		$counted   = is_array( $stats ) && isset( $stats[2] ) && (int) $stats[2] > 0 ? gmdate( 'c', (int) $stats[2] ) : null;
		return [
			'plugin_version'  => (string) AUTOPTIMIZE_PLUGIN_VERSION,
			'cache_available' => $available,
			'cached_files'    => $files,
			'cached_bytes'    => $bytes,
			'counted_at'      => $counted,
			'settings'        => $settings,
		];
	}
}
