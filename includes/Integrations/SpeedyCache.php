<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * SpeedyCache: cache status and clearing.
 *
 * Clearing goes through SpeedyCache's own \SpeedyCache\Delete methods. SpeedyCache
 * picks its cache folder from the request's host name, so every call runs with the
 * host set to this site's own. CDN, object cache and preload settings are never read
 * or returned.
 */
class SpeedyCache {

	const PLUGIN = 'SpeedyCache';

	/** Settings returned by speedycache_get_cache_status, by SpeedyCache's option names. */
	const SETTINGS = [
		'cache'             => 'status',
		'gzip'              => 'gzip',
		'logged_in_user'    => 'logged_in_user',
		'mobile'            => 'mobile',
		'mobile_theme'      => 'mobile_theme',
		'browser_caching'   => 'lbc',
		'preload'           => 'preload',
		'minify_html'       => 'minify_html',
		'minify_css'        => 'minify_css',
		'combine_css'       => 'combine_css',
		'minify_js'         => 'minify_js',
		'combine_js'        => 'combine_js',
		'render_blocking'   => 'render_blocking',
		'disable_emojis'    => 'disable_emojis',
		'lazy_load'         => 'lazy_load',
	];

	public static function is_available() {
		return defined( 'SPEEDYCACHE_VERSION' ) && class_exists( '\\SpeedyCache\\Delete' );
	}

	public static function page_cache_on() {
		$o = get_option( 'speedycache_options' );
		return is_array( $o ) && ! empty( $o['status'] );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'speedycache_get_cache_status',
				'description' => 'SpeedyCache status: plugin version, whether the page cache is on, whether WordPress is set up to serve it (WP_CACHE and its advanced-cache.php file), how many pages are in its cache folder for this site (counted, up to 5,000), and which options are on (gzip, logged-in user cache, mobile, browser caching, preload, HTML/CSS/JS minify and combine, render blocking, emoji removal, lazy load). CDN and object cache details are never returned. Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'speedycache_clear_cache',
				'description' => 'Clear the whole SpeedyCache page cache through its own \\SpeedyCache\\Delete::run (the same as "Delete Cache" in its admin bar: pages, mobile pages and critical CSS; also a Varnish or CDN purge when SpeedyCache is set to send one). include_minified true also clears its minified CSS/JS files. Pages are cached again as visitors load them or by SpeedyCache\'s preload; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'include_minified' => [ 'type' => 'boolean', 'description' => 'Also clear the minified CSS and JS files. Default false.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'speedycache_purge_url',
				'description' => 'Clear SpeedyCache\'s cached copy of one page on this site (desktop and mobile copies): by post when the address is a post or page (\\SpeedyCache\\Delete::cache), otherwise by address (\\SpeedyCache\\Delete::url). url must be a full address on this site without a query string; addresses on other sites and admin pages are refused. SpeedyCache does not report back, so the answer has status requested. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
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
			throw new \Exception( 'SpeedyCache is not active' );
		}
		$args = is_array( $args ) ? $args : [];
		switch ( $name ) {
			case 'speedycache_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'speedycache_clear_cache':
				CachePlugins::check_args( $args, [ 'include_minified' ] );
				$minified = CachePlugins::flag( $args, 'include_minified' );
				list( $done, $detail ) = self::purge_everything( $minified );
				$extra = [ 'scope' => 'all', 'minified_included' => $minified ];
				if ( false === $done ) {
					$extra['note'] = $detail;
				}
				return CachePlugins::result( $done, $extra );
			case 'speedycache_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				$url     = CachePlugins::check_url( $args['url'] ?? null );
				$post_id = CachePlugins::post_for_url( $url );
				list( $done, $detail ) = self::purge_page( $url, $post_id );
				return CachePlugins::result( $done, [ 'scope' => 'url', 'url' => $url, 'post_id' => $post_id ?: null, 'method' => $detail ], 'SpeedyCache took the request but does not report whether the page was removed.' );
			default:
				throw new \Exception( 'Unknown SpeedyCache tool: ' . esc_html( $name ) );
		}
	}

	/** Runs a call into SpeedyCache with the request host set to this site's own, quietly. */
	private static function on_own_host( callable $fn ) {
		$had  = array_key_exists( 'HTTP_HOST', $_SERVER );
		$keep = $had ? $_SERVER['HTTP_HOST'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- kept only to put back as it was
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$port = wp_parse_url( home_url( '/' ), PHP_URL_PORT );
		$_SERVER['HTTP_HOST'] = $host . ( $port ? ':' . (int) $port : '' );
		try {
			return CachePlugins::quietly( $fn );
		} finally {
			if ( $had ) {
				$_SERVER['HTTP_HOST'] = $keep;
			} else {
				unset( $_SERVER['HTTP_HOST'] );
			}
		}
	}

	/** Clear the whole cache; [ done, detail ]. */
	public static function purge_everything( $minified ) {
		$dir = self::pages_dir();
		self::on_own_host( static function () use ( $minified ) {
			\SpeedyCache\Delete::run( $minified ? [ 'minified' => true ] : [] );
		} );
		if ( null !== $dir && is_dir( $dir ) && self::count_pages( $dir, 1 ) > 0 ) {
			return [ false, 'SpeedyCache could not remove its cache files (check the file permissions of wp-content/cache/speedycache).' ];
		}
		return [ true, '' ];
	}

	/** Clear one page; [ null (not reported back), method ]. */
	public static function purge_page( $url, $post_id ) {
		if ( $post_id > 0 && is_callable( [ '\\SpeedyCache\\Delete', 'cache' ] ) ) {
			self::on_own_host( static function () use ( $post_id ) {
				\SpeedyCache\Delete::cache( (int) $post_id );
			} );
			return [ null, 'by_post' ];
		}
		if ( ! is_callable( [ '\\SpeedyCache\\Delete', 'url' ] ) ) {
			throw new \Exception( 'This version of SpeedyCache has no per-address purge.' );
		}
		self::on_own_host( static function () use ( $url ) {
			\SpeedyCache\Delete::url( (string) $url );
		} );
		return [ null, 'by_url' ];
	}

	/** This site's page cache folder, or null. */
	private static function pages_dir() {
		if ( ! defined( 'SPEEDYCACHE_CACHE_DIR' ) ) {
			return null;
		}
		$host = sanitize_file_name( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return '' !== $host ? trailingslashit( SPEEDYCACHE_CACHE_DIR ) . $host . '/all' : null;
	}

	/** Cached pages under a folder (index*.html files), counted up to $max. */
	private static function count_pages( $dir, $max ) {
		$n = 0;
		try {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() && 0 === strpos( $f->getFilename(), 'index' ) && '.html' === substr( $f->getFilename(), -5 ) ) {
					if ( ++$n >= $max ) {
						break;
					}
				}
			}
		} catch ( \Throwable $e ) {
			return $n;
		}
		return $n;
	}

	private static function status() {
		$o        = get_option( 'speedycache_options' );
		$o        = is_array( $o ) ? $o : [];
		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$settings[ $label ] = ! empty( $o[ $key ] );
		}
		$dir = self::pages_dir();
		return [
			'plugin_version'      => (string) SPEEDYCACHE_VERSION,
			'cache_enabled'       => $settings['cache'],
			'wp_cache_constant'   => defined( 'WP_CACHE' ) && WP_CACHE,
			'advanced_cache_file' => is_file( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'cached_pages'        => null !== $dir && is_dir( $dir ) ? self::count_pages( $dir, 5000 ) : 0,
			'settings'            => $settings,
		];
	}
}
