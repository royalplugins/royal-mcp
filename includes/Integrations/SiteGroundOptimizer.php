<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SiteGround Speed Optimizer: cache status and clearing.
 *
 * Clearing goes through the plugin's own public functions
 * (sg_cachepress_purge_everything, sg_cachepress_purge_cache), which clear its
 * file cache and, on SiteGround hosting, ask the server's dynamic cache to drop
 * the pages. Settings are read through its own Options class.
 */
class SiteGroundOptimizer {

	const PLUGIN = 'SiteGround Speed Optimizer';

	/** Settings returned by sgo_get_cache_status. */
	const SETTINGS = [
		'dynamic_cache'         => 'siteground_optimizer_enable_cache',
		'file_cache'            => 'siteground_optimizer_file_caching',
		'memcached'             => 'siteground_optimizer_enable_memcached',
		'autoflush'             => 'siteground_optimizer_autoflush_cache',
		'logged_in_cache'       => 'siteground_optimizer_logged_in_cache',
		'preheat_cache'         => 'siteground_optimizer_preheat_cache',
		'purge_rest_cache'      => 'siteground_optimizer_purge_rest_cache',
		'browser_caching'       => 'siteground_optimizer_enable_browser_caching',
		'gzip'                  => 'siteground_optimizer_enable_gzip_compression',
		'minify_html'           => 'siteground_optimizer_optimize_html',
		'minify_css'            => 'siteground_optimizer_optimize_css',
		'combine_css'           => 'siteground_optimizer_combine_css',
		'minify_js'             => 'siteground_optimizer_optimize_javascript',
		'combine_js'            => 'siteground_optimizer_combine_javascript',
		'lazyload_images'       => 'siteground_optimizer_lazyload_images',
	];

	public static function is_available() {
		return function_exists( 'sg_cachepress_purge_everything' ) && function_exists( 'sg_cachepress_purge_cache' )
			&& class_exists( '\\SiteGround_Optimizer\\Options\\Options' );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'sgo_get_cache_status',
				'description' => 'SiteGround Speed Optimizer status: plugin version, whether the site runs on SiteGround hosting (its dynamic cache and Memcached only work there), and which options are on (dynamic cache, file cache, Memcached, automatic purge, logged-in cache, cache preheat, REST cache purge, browser caching, gzip, HTML/CSS/JS minify and combine, lazy load). Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'sgo_clear_cache',
				'description' => 'Clear everything SiteGround Speed Optimizer\'s own "Purge cache" clears, through its sg_cachepress_purge_everything: the dynamic cache (on SiteGround hosting), Memcached, the file cache and its combined/minified asset files, as far as each is switched on. The plugin does not report back, so the answer has status requested and lists which caches are switched on. Pages are cached again as visitors load them; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'sgo_purge_url',
				'description' => 'Clear SiteGround Speed Optimizer\'s cached copy of one page on this site and the pages below it in the address (its own sg_cachepress_purge_cache). The home page address clears the whole cache, as the plugin itself does. url must be a full address on this site without a query string; addresses on other sites and admin pages are refused. Returns cleared true or false as the plugin reports it, or not_cleared with reason caching_off when neither the dynamic cache nor the file cache is switched on. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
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
			throw new \Exception( 'SiteGround Speed Optimizer is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'sgo_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'sgo_clear_cache':
				CachePlugins::check_args( $args, [] );
				list( $done, $detail ) = self::purge_everything();
				return CachePlugins::result( $done, [ 'scope' => 'all', 'caches_on' => self::caches_on() ], $detail );
			case 'sgo_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				$url = CachePlugins::check_url( $args['url'] ?? null );
				list( $done, $detail ) = self::purge_page( $url );
				$out = [ 'scope' => CachePlugins::is_home( $url ) ? 'all' : 'url', 'url' => $url ];
				if ( false === $done ) {
					$out['reason'] = self::caches_on() ? 'not_cleared_by_plugin' : 'caching_off';
					$out['note']   = $detail;
				}
				return CachePlugins::result( $done, $out );
			default:
				throw new \Exception( 'Unknown SiteGround Speed Optimizer tool: ' . esc_html( $name ) );
		}
	}

	private static function enabled( $key ) {
		return (bool) \SiteGround_Optimizer\Options\Options::is_enabled( $key );
	}

	/** The plugin's functions work through its loader; without it they would fail. */
	private static function require_loader() {
		global $siteground_optimizer_loader;
		if ( ! is_object( $siteground_optimizer_loader ) ) {
			throw new Tool_Refusal( 'plugin_not_ready', 'SiteGround Speed Optimizer has not finished loading in this request. Try again.' );
		}
	}

	/** Names of the page caches that are switched on. */
	private static function caches_on() {
		$out = [];
		foreach ( [ 'dynamic_cache', 'file_cache', 'memcached' ] as $label ) {
			if ( self::enabled( self::SETTINGS[ $label ] ) ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/** Whether the dynamic cache or the file cache is switched on. */
	public static function page_cache_on() {
		return self::enabled( self::SETTINGS['dynamic_cache'] ) || self::enabled( self::SETTINGS['file_cache'] );
	}

	/** Clear everything; [ null (not reported back), note ]. */
	public static function purge_everything() {
		self::require_loader();
		CachePlugins::quietly( static function () {
			sg_cachepress_purge_everything();
		} );
		return [ null, 'SiteGround Speed Optimizer took the request but does not report whether the caches were cleared.' ];
	}

	/** Clear one page (and those below it); [ done or null, note ]. */
	public static function purge_page( $url ) {
		self::require_loader();
		$ret = CachePlugins::quietly( static function () use ( $url ) {
			return sg_cachepress_purge_cache( (string) $url );
		} );
		if ( null === $ret ) {
			return [ false, 'Neither the dynamic cache nor the file cache is switched on, so there was nothing to clear.' ];
		}
		return [ (bool) $ret, $ret ? '' : 'SiteGround Speed Optimizer reported that the page was not cleared.' ];
	}

	private static function status() {
		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$settings[ $label ] = self::enabled( $key );
		}
		$on_sg = null;
		if ( is_callable( [ '\\SiteGround_Helper\\Helper_Service', 'is_siteground' ] ) ) {
			$on_sg = (bool) \SiteGround_Helper\Helper_Service::is_siteground();
		}
		return [
			'plugin_version'      => defined( 'SiteGround_Optimizer\\VERSION' ) ? (string) constant( 'SiteGround_Optimizer\\VERSION' ) : '',
			'siteground_hosting'  => $on_sg,
			'caches_on'           => self::caches_on(),
			'settings'            => $settings,
		];
	}
}
