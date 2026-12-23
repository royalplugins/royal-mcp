<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Shared pieces of the cache plugin tools (WP Rocket, WP Fastest Cache,
 * SiteGround Speed Optimizer, Autoptimize, Redis Object Cache, Breeze):
 * access checks, the one-address check, quiet calls into the cache plugin,
 * and the per-page and whole-cache purges the cross-plugin page tools use.
 */
class CachePlugins {

	const MAX_URL_LENGTH = 2048;

	/** A cache is shared by every site of a network, so a network needs a network administrator. */
	public static function require_admin( $plugin ) {
		if ( ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', sprintf( 'You do not have permission to use %s tools: they need an administrator%s.', $plugin, is_multisite() ? ' of the network' : '' ) );
		}
	}

	public static function check_args( array $args, array $allowed ) {
		foreach ( array_keys( $args ) as $k ) {
			if ( ! in_array( (string) $k, $allowed, true ) ) {
				throw new Tool_Refusal( 'unknown_argument', sprintf( 'Unknown argument: %s.', esc_html( mb_substr( (string) $k, 0, 60 ) ) ) );
			}
		}
	}

	/** true, 1, "1", "true" are yes; anything else (or absent) is the default. */
	public static function flag( array $args, $key, $default = false ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return $default;
		}
		$v = is_string( $args[ $key ] ) ? strtolower( trim( $args[ $key ] ) ) : $args[ $key ];
		if ( in_array( $v, [ true, 1, '1', 'true' ], true ) ) {
			return true;
		}
		if ( in_array( $v, [ false, 0, '0', 'false' ], true ) ) {
			return false;
		}
		throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be true or false.', esc_html( $key ) ) );
	}

	/**
	 * One page address, checked: http(s), this site's host and port, under the
	 * site's path, not in wp-admin, no query string, fragment, credentials or dot
	 * segments. Returns the address rebuilt from its checked parts.
	 */
	public static function check_url( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url must be a full address on this site.' );
		}
		$value = trim( $value );
		if ( strlen( $value ) > self::MAX_URL_LENGTH ) {
			throw new Tool_Refusal( 'invalid_url', sprintf( 'url is longer than %d characters.', self::MAX_URL_LENGTH ) );
		}
		if ( preg_match( '/[\x00-\x20\x7f\\\\]/', $value ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url contains spaces, control characters or backslashes.' );
		}
		$p = wp_parse_url( $value );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) || ! in_array( strtolower( $p['scheme'] ), [ 'http', 'https' ], true ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url must be a full http or https address on this site.' );
		}
		if ( isset( $p['user'] ) || isset( $p['pass'] ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url must not contain a user name or password.' );
		}
		$home      = wp_parse_url( home_url( '/' ) );
		$home_host = strtolower( (string) ( $home['host'] ?? '' ) );
		$home_port = isset( $home['port'] ) ? (int) $home['port'] : null;
		$home_path = trailingslashit( (string) ( $home['path'] ?? '/' ) );
		$port      = isset( $p['port'] ) ? (int) $p['port'] : null;
		if ( strtolower( $p['host'] ) !== $home_host || $port !== $home_port ) {
			throw new Tool_Refusal( 'off_site_url', 'url is not an address on this site. Only this site\'s own pages can be cleared.' );
		}
		if ( isset( $p['query'] ) || isset( $p['fragment'] ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url has a query string or fragment. Cached pages are kept by path: leave out everything from ? or #.' );
		}
		$path    = isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/';
		$decoded = $path;
		for ( $n = 0; $n < 5; $n++ ) {
			$next = rawurldecode( $decoded );
			if ( $next === $decoded ) {
				break;
			}
			$decoded = $next;
		}
		if ( preg_match( '#(^|/)\.\.?(/|$)#', $decoded ) || preg_match( '/[\x00-\x1f\x7f\\\\]/', $decoded ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url has an invalid path.' );
		}
		if ( 0 !== strpos( trailingslashit( $path ), $home_path ) ) {
			throw new Tool_Refusal( 'off_site_url', 'url is outside this site\'s address.' );
		}
		$clean = strtolower( $p['scheme'] ) . '://' . $home_host . ( null !== $home_port ? ':' . $home_port : '' ) . $path;
		$admin = (string) wp_parse_url( admin_url( '/' ), PHP_URL_PATH );
		if ( '' !== $admin && 0 === strpos( trailingslashit( strtolower( $decoded ) ), strtolower( $admin ) ) ) {
			throw new Tool_Refusal( 'invalid_url', 'url is an admin page. Admin pages are never cached.' );
		}
		return $clean;
	}

	/** Whether the address is the site's home page. */
	public static function is_home( $url ) {
		return untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	}

	/** The post behind an address on this site, or 0. */
	public static function post_for_url( $url ) {
		$id = (int) url_to_postid( $url );
		return $id > 0 && get_post( $id ) ? $id : 0;
	}

	/**
	 * Run a call into a cache plugin with its printed output and output buffer
	 * changes undone, so nothing it prints reaches the tool's reply.
	 */
	public static function quietly( callable $fn ) {
		$level = ob_get_level();
		ob_start();
		try {
			return $fn();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			while ( ob_get_level() < $level ) {
				ob_start();
			}
		}
	}

	/** The common shape of a clear result. $done: true cleared, false not cleared, null asked for without confirmation. */
	public static function result( $done, array $extra, $unconfirmed_note = '' ) {
		if ( true === $done ) {
			return [ 'cleared' => true, 'status' => 'cleared' ] + $extra;
		}
		if ( false === $done ) {
			return [ 'cleared' => false, 'status' => 'not_cleared' ] + $extra;
		}
		$out = [ 'cleared' => null, 'status' => 'requested' ] + $extra;
		if ( '' !== $unconfirmed_note && ! isset( $out['note'] ) ) {
			$out['note'] = $unconfirmed_note;
		}
		return $out;
	}

	/**
	 * A plugin's version from its main file header, for plugins that define no
	 * version constant.
	 */
	public static function header_version( $file ) {
		if ( ! is_string( $file ) || ! is_readable( $file ) ) {
			return '';
		}
		$data = get_file_data( $file, [ 'Version' => 'Version' ] );
		return (string) ( $data['Version'] ?? '' );
	}

	// ------------------------------------------------------------------
	// Cross-plugin purges (page tools and maintenance mode)
	// ------------------------------------------------------------------

	/**
	 * Per-page purges for the page cache plugins covered here whose page cache
	 * is switched on, as layer => callable. Each callable returns
	 * [ purged, detail ] (purged null when the plugin took the request without
	 * confirming it) or throws.
	 */
	public static function url_layers( $url, $post_id ) {
		$url     = (string) $url;
		$post_id = (int) $post_id;
		$out     = [];
		if ( WPFastestCache::is_available() && WPFastestCache::page_cache_on() ) {
			$out['wp_fastest_cache'] = static function () use ( $url, $post_id ) {
				return WPFastestCache::purge_page( $url, $post_id );
			};
		}
		if ( SiteGroundOptimizer::is_available() && SiteGroundOptimizer::page_cache_on() ) {
			$out['siteground_optimizer'] = static function () use ( $url ) {
				return SiteGroundOptimizer::purge_page( $url );
			};
		}
		if ( Breeze::is_available() && Breeze::page_cache_on() ) {
			$out['breeze'] = static function () use ( $url, $post_id ) {
				return Breeze::purge_page( $url, $post_id );
			};
		}
		if ( SpeedyCache::is_available() && SpeedyCache::page_cache_on() ) {
			$out['speedycache'] = static function () use ( $url, $post_id ) {
				return SpeedyCache::purge_page( $url, $post_id );
			};
		}
		return $out;
	}

	/** Whole-cache purges for the page cache plugins covered here whose page cache is switched on, as layer => callable. */
	public static function full_purges() {
		$out = [];
		if ( WPFastestCache::is_available() && WPFastestCache::page_cache_on() ) {
			$out['wp_fastest_cache'] = static function () {
				return WPFastestCache::purge_everything( false );
			};
		}
		if ( SiteGroundOptimizer::is_available() && SiteGroundOptimizer::page_cache_on() ) {
			$out['siteground_optimizer'] = static function () {
				return SiteGroundOptimizer::purge_everything();
			};
		}
		if ( Breeze::is_available() && Breeze::page_cache_on() ) {
			$out['breeze'] = static function () {
				return Breeze::purge_everything();
			};
		}
		if ( SpeedyCache::is_available() && SpeedyCache::page_cache_on() ) {
			$out['speedycache'] = static function () {
				return SpeedyCache::purge_everything( false );
			};
		}
		return $out;
	}
}
