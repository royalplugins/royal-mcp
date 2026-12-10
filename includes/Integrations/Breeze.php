<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Breeze: cache status and clearing.
 *
 * Clearing goes through Breeze's own hooks: breeze_clear_all_cache for the
 * whole cache and purge_post_cache for one post, so Breeze's own follow-up
 * work (Varnish, Cloudflare, preload) runs as from its admin bar. Settings are
 * read through its own options reader; its API token and CDN details are never
 * returned.
 */
class Breeze {

	const PLUGIN = 'Breeze';

	/** Settings returned by breeze_get_cache_status. */
	const SETTINGS = [
		'cache'              => 'breeze-active',
		'mobile_cache'       => 'breeze-mobile-cache',
		'minify_html'        => 'breeze-minify-html',
		'minify_css'         => 'breeze-minify-css',
		'combine_css'        => 'breeze-group-css',
		'minify_js'          => 'breeze-minify-js',
		'combine_js'         => 'breeze-group-js',
		'defer_js'           => 'breeze-defer-js',
		'gzip'               => 'breeze-gzip-compression',
		'browser_cache'      => 'breeze-browser-cache',
		'lazy_load'          => 'breeze-lazy-load',
		'preload_links'      => 'breeze-preload-links',
		'cache_warmup'       => 'breeze-cache-warmup-enabled',
	];

	public static function is_available() {
		return defined( 'BREEZE_VERSION' ) && class_exists( 'Breeze_Admin', false );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'breeze_get_cache_status',
				'description' => 'Breeze status: plugin version, whether its page cache is on, the cache lifetime in minutes, and which options are on (mobile cache, HTML/CSS/JS minify and combine, defer JS, gzip, browser cache, lazy load, link preload, cache warm-up). The API token and CDN details are never returned. Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'breeze_clear_cache',
				'description' => 'Clear all of Breeze\'s caches through its own breeze_clear_all_cache action (the same as "Purge All Cache" in its admin bar): page cache, minified files, object cache, and Varnish and Cloudflare when Breeze is set up for them. Breeze does not report back, so the answer has status requested. Pages are cached again as visitors load them; site content is untouched; there is no undo. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'breeze_purge_url',
				'description' => 'Clear Breeze\'s cached copies for one post or page on this site through its own purge_post_cache action, which clears the post\'s address and the archive pages Breeze links to it (and Varnish and Cloudflare when set up). Breeze clears single pages by post only: an address that is not a post or page, and the home page, are refused (use breeze_clear_cache). url must be a full address on this site without a query string; addresses on other sites and admin pages are refused. Returns not_cleared with reason page_cache_off when Breeze\'s page cache is switched off; otherwise status requested, as Breeze does not report back. Site content is untouched. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'url' => [ 'type' => 'string', 'description' => 'Full address of a post or page on this site, e.g. https://example.com/about/.' ],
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
			throw new \Exception( 'Breeze is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'breeze_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'breeze_clear_cache':
				CachePlugins::check_args( $args, [] );
				list( $done, $detail ) = self::purge_everything();
				return CachePlugins::result( $done, [ 'scope' => 'all' ], $detail );
			case 'breeze_purge_url':
				CachePlugins::check_args( $args, [ 'url' ] );
				$url     = CachePlugins::check_url( $args['url'] ?? null );
				$post_id = CachePlugins::is_home( $url ) ? 0 : CachePlugins::post_for_url( $url );
				if ( ! $post_id ) {
					throw new Tool_Refusal( 'not_a_post', 'Breeze clears single pages by post or page, and this address is not one (or is the home page). Use breeze_clear_cache to clear everything.' );
				}
				list( $done, $detail ) = self::purge_page( $url, $post_id );
				$out = [ 'scope' => 'url', 'url' => $url, 'post_id' => $post_id ];
				if ( false === $done ) {
					$out['reason'] = 'page_cache_off';
					$out['note']   = $detail;
				}
				return CachePlugins::result( $done, $out, $detail );
			default:
				throw new \Exception( 'Unknown Breeze tool: ' . esc_html( $name ) );
		}
	}

	private static function option( $key ) {
		if ( class_exists( 'Breeze_Options_Reader', false ) && method_exists( 'Breeze_Options_Reader', 'get_option_value' ) ) {
			return \Breeze_Options_Reader::get_option_value( $key );
		}
		return null;
	}

	/** Whether Breeze's page cache is switched on. */
	public static function page_cache_on() {
		$v = self::option( 'breeze-active' );
		return ! empty( $v ) && 'off' !== $v;
	}

	/** Clear everything; [ null (not reported back), note ]. */
	public static function purge_everything() {
		if ( ! has_action( 'breeze_clear_all_cache' ) ) {
			throw new Tool_Refusal( 'plugin_not_ready', 'Breeze has not finished loading in this request. Try again.' );
		}
		CachePlugins::quietly( static function () {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Breeze
			do_action( 'breeze_clear_all_cache' );
		} );
		return [ null, 'Breeze took the request but does not report whether the caches were cleared.' ];
	}

	/** Clear one post's pages; [ false when the page cache is off, null otherwise; note ]. */
	public static function purge_page( $url, $post_id ) {
		unset( $url );
		if ( ! $post_id ) {
			throw new \Exception( 'Breeze clears single pages by post only, and this address is not a post.' );
		}
		if ( ! self::page_cache_on() || ! has_action( 'purge_post_cache' ) ) {
			return [ false, 'Breeze\'s page cache is switched off, so there was nothing to clear.' ];
		}
		CachePlugins::quietly( static function () use ( $post_id ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Breeze
			do_action( 'purge_post_cache', (int) $post_id );
		} );
		return [ null, 'Breeze took the request but does not report whether the page was cleared.' ];
	}

	private static function status() {
		$settings = [];
		foreach ( self::SETTINGS as $label => $key ) {
			$v                  = self::option( $key );
			$settings[ $label ] = ! empty( $v ) && 'off' !== $v;
		}
		$ttl = self::option( 'breeze-ttl' );
		return [
			'plugin_version'   => (string) BREEZE_VERSION,
			'cache_enabled'    => $settings['cache'],
			'lifetime_minutes' => is_numeric( $ttl ) ? (int) $ttl : null,
			'settings'         => $settings,
		];
	}
}
