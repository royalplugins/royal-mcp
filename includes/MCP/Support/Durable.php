<?php
namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Short-lived values that must still be there on the next request: one-use
 * tokens, links, counters.
 *
 * WordPress keeps transients in the object cache whenever a site reports one,
 * and some sites report an object cache that keeps nothing between requests.
 * These values are therefore stored as rows of the options table, written and
 * read with direct queries so no cache layer is involved, each row carrying its
 * own expiry ("<unix time>:<value>"). Same calling shape as the transient
 * functions.
 */
class Durable {

	/** Options-row prefix. */
	const PREFIX = 'royal_mcp_keep_';

	/** Object-cache group of the persistence check. */
	const PROBE_GROUP = 'royal_mcp_probe';

	/** Options row of a key. */
	private static function name( $key ) {
		return self::PREFIX . md5( (string) $key );
	}

	/**
	 * The stored row of a key, straight from the database.
	 *
	 * @return array{0:int,1:mixed,2:string}|null [ expiry, value, raw column ] or null when there is none.
	 */
	private static function row( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must not be answered from a cache
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$cut = strpos( $raw, ':' );
		if ( false === $cut || ! ctype_digit( substr( $raw, 0, $cut ) ) ) {
			return null;
		}
		$box = maybe_unserialize( substr( $raw, $cut + 1 ) );
		if ( ! is_array( $box ) || ! array_key_exists( 'v', $box ) ) {
			return null;
		}
		return [ (int) substr( $raw, 0, $cut ), $box['v'], $raw ];
	}

	/**
	 * Store a value for a number of seconds. Replaces an earlier value in one step.
	 *
	 * @param string $key   Name (any length).
	 * @param mixed  $value Value; false cannot be stored (it means "not found").
	 * @param int    $ttl   Lifetime in seconds.
	 * @return bool
	 */
	public static function set( $key, $value, $ttl ) {
		global $wpdb;
		$raw = ( time() + max( 1, (int) $ttl ) ) . ':' . maybe_serialize( [ 'v' => $value ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one atomic write, no cache layer
		$ok = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )
			 ON DUPLICATE KEY UPDATE option_value = VALUES( option_value )",
			self::name( $key ),
			$raw
		) );
		// A value an earlier version kept as a transient under this name is replaced too.
		delete_transient( (string) $key );
		if ( 1 === wp_rand( 1, 100 ) ) {
			self::purge_expired( 500 );
		}
		return false !== $ok;
	}

	/**
	 * Read a stored value.
	 *
	 * @param string $key Name.
	 * @return mixed The value, or false when missing or expired.
	 */
	public static function get( $key ) {
		$name = self::name( $key );
		$row  = self::row( $name );
		if ( null !== $row ) {
			if ( $row[0] < time() ) {
				self::remove( $name, $row[2] );
				return false;
			}
			return $row[1];
		}
		// A value stored as a transient under the same name is still honored until it expires.
		return get_transient( (string) $key );
	}

	/**
	 * Read a stored value and remove it, so it can be used once. Of two requests
	 * arriving together only one gets the value.
	 *
	 * @param string $key Name.
	 * @return mixed The value, or false when missing, expired or already taken.
	 */
	public static function take( $key ) {
		$name = self::name( $key );
		$row  = self::row( $name );
		if ( null !== $row ) {
			// Only the request whose DELETE removed the row may use the value.
			if ( ! self::remove( $name, $row[2] ) || $row[0] < time() ) {
				return false;
			}
			return $row[1];
		}
		$old = get_transient( (string) $key );
		if ( false === $old ) {
			return false;
		}
		delete_transient( (string) $key );
		return $old;
	}

	/**
	 * Remove a stored value.
	 *
	 * @param string $key Name.
	 * @return bool Whether this request removed a stored value.
	 */
	public static function delete( $key ) {
		if ( self::remove( self::name( $key ) ) ) {
			delete_transient( (string) $key );
			return true;
		}
		if ( false === get_transient( (string) $key ) ) {
			return false;
		}
		return (bool) delete_transient( (string) $key );
	}

	/**
	 * Delete a row; with $raw, only while it still holds exactly that content.
	 *
	 * @return bool Whether this request deleted it.
	 */
	private static function remove( $name, $raw = null ) {
		global $wpdb;
		if ( null === $raw ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no cache layer
			return 0 < (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no cache layer
		return 0 < (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $raw ) );
	}

	/**
	 * Delete rows whose time has passed.
	 *
	 * @param int $limit Most rows deleted in one call.
	 * @return int Rows deleted.
	 */
	public static function purge_expired( $limit = 5000 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this class's own rows, filtered by their expiry
		return (int) $wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, ':', 1 ) AS UNSIGNED ) < %d LIMIT %d",
			$wpdb->esc_like( self::PREFIX ) . '%',
			time(),
			max( 1, (int) $limit )
		) );
	}

	/**
	 * Whether the site's object cache keeps values between requests.
	 *
	 * True only when this request finds a marker that an earlier request left in
	 * the cache. A site without an object cache, or with one that forgets
	 * everything when the request ends, answers false; counters then use the
	 * database.
	 *
	 * @return bool
	 */
	public static function cache_persists() {
		static $known = null;
		static $mine  = null;
		if ( null !== $known ) {
			return $known;
		}
		if ( ! function_exists( 'wp_using_ext_object_cache' ) || ! wp_using_ext_object_cache() ) {
			$known = false;
			return $known;
		}
		if ( null === $mine ) {
			$mine = bin2hex( random_bytes( 8 ) );
		}
		$seen  = wp_cache_get( 'marker', self::PROBE_GROUP );
		$known = is_array( $seen ) && isset( $seen['id'] ) && $mine !== $seen['id'];
		if ( $known ) {
			// A cache that still serves an old marker but no longer takes writes does not keep counters; force reads past this request's own copy.
			$probe = bin2hex( random_bytes( 8 ) );
			$known = wp_cache_set( 'write_' . $mine, $probe, self::PROBE_GROUP, 60 ) && wp_cache_get( 'write_' . $mine, self::PROBE_GROUP, true ) === $probe;
			wp_cache_delete( 'write_' . $mine, self::PROBE_GROUP );
		}
		if ( ! is_array( $seen ) || ( time() - (int) ( $seen['at'] ?? 0 ) ) > 300 ) {
			wp_cache_set(
				'marker',
				[
					'id' => $mine,
					'at' => time(),
				],
				self::PROBE_GROUP,
				DAY_IN_SECONDS
			);
		}
		return $known;
	}
}
