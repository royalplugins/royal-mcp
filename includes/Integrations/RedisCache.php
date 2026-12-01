<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redis Object Cache: status and flushing.
 *
 * Status comes from the plugin's own instance (redis_object_cache()); a flush
 * is WordPress's wp_cache_flush, which the plugin's object-cache.php drop-in
 * answers. Connection details (host, port, password, servers) are never
 * returned.
 */
class RedisCache {

	const PLUGIN = 'Redis Object Cache';

	/** Diagnostics fields safe to return; everything else (addresses, credentials) stays out. */
	const SAFE_DIAGNOSTICS = [ 'client', 'database', 'ping', 'timeout', 'read_timeout', 'retry_interval' ];

	public static function is_available() {
		return defined( 'WP_REDIS_VERSION' ) && function_exists( 'redis_object_cache' );
	}

	public static function get_tools() {
		return [
			[
				'name'        => 'redis_get_cache_status',
				'description' => 'Redis Object Cache status: plugin version, the plugin\'s own status line (Connected, Not connected, Not enabled, Disabled, Drop-in is outdated or invalid), whether Redis is connected, whether the object-cache.php drop-in is present, valid and current, the Redis server version, the client in use, the database number and the maximum time to live. Host, port, password and server lists are never returned. Read-only. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'redis_flush_cache',
				'description' => 'Flush the Redis object cache (the same as "Flush Cache" in Redis Object Cache\'s settings), through WordPress\'s wp_cache_flush answered by the plugin\'s drop-in. Refused when Redis is switched off by WP_REDIS_DISABLED, or when the plugin\'s drop-in is missing, outdated or not the plugin\'s own (then the object cache is not Redis). Returns flushed true or false as the drop-in reports it. Cached database results are rebuilt on the next requests, so expect slower pages for a moment; site content is untouched; there is no undo. On multisite the flush covers every site. Refused in read-only mode. Administrators only (network administrators on multisite).',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		CachePlugins::require_admin( self::PLUGIN );
		if ( ! self::is_available() ) {
			throw new \Exception( 'Redis Object Cache is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'redis_get_cache_status':
				CachePlugins::check_args( $args, [] );
				return self::status();
			case 'redis_flush_cache':
				CachePlugins::check_args( $args, [] );
				return self::flush();
			default:
				throw new \Exception( 'Unknown Redis Object Cache tool: ' . esc_html( $name ) );
		}
	}

	private static function plugin() {
		// The drop-in checks read plugin headers.
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin = redis_object_cache();
		if ( ! is_object( $plugin ) ) {
			throw new \Exception( 'Redis Object Cache did not load.' );
		}
		return $plugin;
	}

	private static function call( $plugin, $method ) {
		return method_exists( $plugin, $method ) ? $plugin->$method() : null;
	}

	private static function flush() {
		if ( defined( 'WP_REDIS_DISABLED' ) && WP_REDIS_DISABLED ) {
			throw new Tool_Refusal( 'redis_disabled', 'Redis is switched off on this site (WP_REDIS_DISABLED), so there is no Redis cache to flush.' );
		}
		$plugin = self::plugin();
		if ( ! self::call( $plugin, 'object_cache_dropin_exists' ) ) {
			throw new Tool_Refusal( 'dropin_missing', 'The Redis object cache is not enabled: the object-cache.php drop-in is missing. Enable it in Redis Object Cache\'s settings first.' );
		}
		if ( self::call( $plugin, 'object_cache_dropin_outdated' ) || ! self::call( $plugin, 'validate_object_cache_dropin' ) ) {
			throw new Tool_Refusal( 'dropin_invalid', 'The object-cache.php drop-in is outdated or belongs to another plugin, so the object cache is not Redis Object Cache\'s. Update or replace the drop-in in Redis Object Cache\'s settings first.' );
		}
		$ok = CachePlugins::quietly( static function () {
			return wp_cache_flush();
		} );
		$out = [ 'flushed' => (bool) $ok, 'status' => $ok ? 'flushed' : 'not_flushed' ];
		if ( ! $ok ) {
			$out['note'] = 'The drop-in reported that the cache was not flushed (Redis may be unreachable; see redis_get_cache_status).';
		}
		return $out;
	}

	private static function status() {
		$plugin = self::plugin();
		$diag   = self::call( $plugin, 'get_diagnostics' );
		$safe   = [];
		if ( is_array( $diag ) ) {
			foreach ( self::SAFE_DIAGNOSTICS as $key ) {
				if ( isset( $diag[ $key ] ) && is_scalar( $diag[ $key ] ) ) {
					$safe[ $key ] = is_string( $diag[ $key ] ) ? sanitize_text_field( $diag[ $key ] ) : $diag[ $key ];
				}
			}
		}
		$connected = self::call( $plugin, 'get_redis_status' );
		$version   = self::call( $plugin, 'get_redis_version' );
		$client    = self::call( $plugin, 'get_redis_client_name' );
		$maxttl    = self::call( $plugin, 'get_redis_maxttl' );
		return [
			'plugin_version'  => (string) WP_REDIS_VERSION,
			'status'          => sanitize_text_field( (string) self::call( $plugin, 'get_status' ) ),
			'connected'       => null === $connected ? null : (bool) $connected,
			'disabled'        => defined( 'WP_REDIS_DISABLED' ) && WP_REDIS_DISABLED,
			'dropin_present'  => (bool) self::call( $plugin, 'object_cache_dropin_exists' ),
			'dropin_valid'    => (bool) self::call( $plugin, 'validate_object_cache_dropin' ),
			'dropin_outdated' => (bool) self::call( $plugin, 'object_cache_dropin_outdated' ),
			'redis_version'   => is_scalar( $version ) && '' !== (string) $version ? sanitize_text_field( (string) $version ) : null,
			'client'          => is_scalar( $client ) && '' !== (string) $client ? sanitize_text_field( (string) $client ) : null,
			'max_ttl'         => is_numeric( $maxttl ) ? (int) $maxttl : null,
			'diagnostics'     => $safe ? $safe : new \stdClass(),
		];
	}
}
