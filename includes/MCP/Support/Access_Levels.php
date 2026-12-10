<?php
/**
 * Access level per connection: Full, Read-only or Drafts only, for each
 * OAuth client, for the API key, and for calls that arrive through other
 * routes (other MCP servers via the Abilities API, browser agents). Site-wide
 * read-only and drafts-only modes still apply on top.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Access_Levels {

	const LEVELS = [ 'full', 'read-only', 'drafts-only' ];

	/** Per-client levels, keyed by OAuth client_id. Full is not stored. */
	const CLIENTS_OPTION = 'royal_mcp_client_access';

	/** The level a connection starts with when none is set for it. Full unless an administrator chose another. */
	const NEW_CLIENT_OPTION = 'royal_mcp_new_client_access';

	/**
	 * A level name in its stored form, or '' when it isn't one.
	 *
	 * @param mixed $level Level as typed or posted.
	 * @return string
	 */
	public static function normalize( $level ) {
		$level = str_replace( [ '_', ' ' ], '-', strtolower( trim( (string) $level ) ) );
		if ( 'readonly' === $level ) {
			$level = 'read-only';
		} elseif ( 'drafts' === $level || 'drafts-only-mode' === $level ) {
			$level = 'drafts-only';
		}
		return in_array( $level, self::LEVELS, true ) ? $level : '';
	}

	/** How a connection's refusal wording starts while Royally manages the site. */
	const ROYALLY_WHO = 'This site is managed by Royally';

	/**
	 * Refusal text for a write from a read-only connection, as Royal MCP Pro words it. $who names
	 * the connection ("The API key connection is"); wording that starts with ROYALLY_WHO means
	 * Royally manages the site, and ROYALLY_WHO . ', and ' followed by the connection's own
	 * wording means the connection is read-only on its own as well, so both reasons are named.
	 *
	 * @param string $who Connection wording.
	 * @return string
	 */
	public static function read_only_refusal( $who ) {
		$who  = (string) $who;
		$both = self::ROYALLY_WHO . ', and ';
		if ( 0 === strpos( $who, $both ) && strlen( $who ) > strlen( $both ) ) {
			return ucfirst( substr( $who, strlen( $both ) ) ) . ' limited to read-only access in Royal MCP Pro, and this site is managed by Royally, which limits connections to read-only: tools that change the site are switched off for it. To allow changes from this connection, an administrator has to change its access level in Royal MCP Pro and turn off Managed by Royally on the Royal MCP Pro → Safety → Royally page, or make the change through Royally.';
		}
		$how = 0 === strpos( $who, self::ROYALLY_WHO )
			? ' To allow changes from this connection, turn off Managed by Royally on the Royal MCP Pro → Safety → Royally page, or make the change through Royally.'
			: ' An administrator can change the access level of this connection in Royal MCP Pro.';
		return $who . ' limited to read-only access in Royal MCP Pro: tools that change the site are switched off for it.' . $how;
	}

	/** Display label for a level. */
	public static function label( $level ) {
		$labels = [
			'full'        => __( 'Full', 'royal-mcp' ),
			'read-only'   => __( 'Read-only', 'royal-mcp' ),
			'drafts-only' => __( 'Drafts only', 'royal-mcp' ),
		];
		return $labels[ $level ] ?? $labels['full'];
	}

	/**
	 * Stored per-client levels (only clients that are not Full).
	 *
	 * @return array<string, string>
	 */
	public static function clients() {
		$stored = get_option( self::CLIENTS_OPTION, [] );
		$out    = [];
		if ( is_array( $stored ) ) {
			foreach ( $stored as $client_id => $level ) {
				$level = self::normalize( $level );
				if ( '' !== $level && 'full' !== $level ) {
					$out[ (string) $client_id ] = $level;
				}
			}
		}
		return $out;
	}

	/** Stored per-client levels, Full ones included (an explicit Full beats an inherited level). */
	private static function stored() {
		$stored = get_option( self::CLIENTS_OPTION, [] );
		$out    = [];
		if ( is_array( $stored ) ) {
			foreach ( $stored as $client_id => $level ) {
				$level = self::normalize( $level );
				if ( '' !== $level ) {
					$out[ (string) $client_id ] = $level;
				}
			}
		}
		return $out;
	}

	/**
	 * Level for one OAuth client: its own, or, for a client with none set, the
	 * strictest level of a limited client with the same name and a shared
	 * redirect host, so registering again does not lift a limit.
	 */
	public static function for_client( $client_id ) {
		$client_id = (string) $client_id;
		$stored    = self::stored();
		if ( isset( $stored[ $client_id ] ) ) {
			return $stored[ $client_id ];
		}
		// A client with no level of its own never gets more than new connections start with.
		return self::stricter( self::starting_level(), self::inherited_level( $client_id, $stored ) );
	}

	/** The level new connections start with. */
	public static function starting_level() {
		$level = self::normalize( get_option( self::NEW_CLIENT_OPTION, 'full' ) );
		return '' === $level ? 'full' : $level;
	}

	/**
	 * Choose the level new connections start with. Connections registered so far
	 * that have no level of their own keep the access they have now: their
	 * current level is stored for each before the starting level changes.
	 *
	 * @param string $level Level.
	 * @return string The stored starting level.
	 * @throws \InvalidArgumentException On an unknown level.
	 */
	public static function set_starting_level( $level ) {
		$level = self::normalize( $level );
		if ( '' === $level ) {
			throw new \InvalidArgumentException( 'Level must be full, read-only or drafts-only.' );
		}
		global $wpdb;
		$table  = \Royal_MCP\OAuth\Token_Store::clients_table();
		$stored = get_option( self::CLIENTS_OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table, no caller input
		$ids = (array) $wpdb->get_col( "SELECT client_id FROM {$table}" );
		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( '' !== $id && ! isset( $stored[ $id ] ) ) {
				$stored[ $id ] = self::for_client( $id );
			}
		}
		update_option( self::CLIENTS_OPTION, $stored, false );
		update_option( self::NEW_CLIENT_OPTION, $level, false );
		return $level;
	}

	/** Whether a client's level comes from an earlier registration of the same client. */
	public static function is_inherited( $client_id ) {
		$stored = self::stored();
		return ! isset( $stored[ (string) $client_id ] ) && 'full' !== self::stricter( self::starting_level(), self::inherited_level( (string) $client_id, $stored ) );
	}

	private static function inherited_level( $client_id, array $stored ) {
		$limited = array_filter( $stored, static function ( $level ) { return 'full' !== $level; } );
		if ( [] === $limited || '' === $client_id ) {
			return 'full';
		}
		$me = self::identity( $client_id );
		if ( null === $me ) {
			return 'full';
		}
		$best = 'full';
		foreach ( $limited as $other_id => $level ) {
			if ( (string) $other_id === $client_id ) {
				continue;
			}
			$other = self::identity( (string) $other_id );
			if ( null !== $other && $other['name'] === $me['name'] && [] !== array_intersect( $other['hosts'], $me['hosts'] ) ) {
				$best = self::stricter( $best, $level );
			}
		}
		return $best;
	}

	/** A registered client's name and redirect hosts, or null. */
	private static function identity( $client_id ) {
		static $cache = [];
		if ( array_key_exists( $client_id, $cache ) ) {
			return $cache[ $client_id ];
		}
		$client = \Royal_MCP\OAuth\Token_Store::get_client( $client_id );
		if ( ! is_array( $client ) ) {
			return $cache[ $client_id ] = null;
		}
		$hosts = [];
		foreach ( (array) ( $client['redirect_uris'] ?? [] ) as $uri ) {
			$host = is_string( $uri ) ? strtolower( (string) wp_parse_url( $uri, PHP_URL_HOST ) ) : '';
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
		}
		$name = strtolower( trim( (string) ( $client['client_name'] ?? '' ) ) );
		return $cache[ $client_id ] = ( '' === $name || [] === $hosts ) ? null : [ 'name' => $name, 'hosts' => array_values( array_unique( $hosts ) ) ];
	}

	/** The stricter of two levels: read-only, then drafts-only, then full. */
	private static function stricter( $a, $b ) {
		$rank = [ 'full' => 0, 'drafts-only' => 1, 'read-only' => 2 ];
		return ( $rank[ $b ] ?? 0 ) > ( $rank[ $a ] ?? 0 ) ? $b : $a;
	}

	/**
	 * Set one client's level. Levels of clients that are no longer
	 * registered are dropped on the way.
	 *
	 * @param string $client_id Registered OAuth client.
	 * @param string $level     Level.
	 * @return string The stored level.
	 * @throws \InvalidArgumentException On an unknown level or client.
	 */
	public static function set_client( $client_id, $level ) {
		$client_id = (string) $client_id;
		$level     = self::normalize( $level );
		if ( '' === $level ) {
			throw new \InvalidArgumentException( 'Level must be full, read-only or drafts-only.' );
		}
		if ( '' === $client_id || ! \Royal_MCP\OAuth\Token_Store::get_client( $client_id ) ) {
			throw new \InvalidArgumentException( 'No registered OAuth client has that client_id.' );
		}
		// Full is stored too, so an owner's explicit Full is not replaced by an inherited level.
		$clients               = self::stored();
		$clients[ $client_id ] = $level;
		global $wpdb;
		foreach ( array_keys( $clients ) as $id ) {
			$wpdb->last_error = '';
			$found            = \Royal_MCP\OAuth\Token_Store::get_client( (string) $id );
			// Drop a level only when the lookup worked and found no client.
			if ( ! $found && '' === $wpdb->last_error ) {
				unset( $clients[ $id ] );
			}
		}
		update_option( self::CLIENTS_OPTION, $clients, false );
		return $level;
	}

	/** Level for connections that use the WordPress API key. */
	public static function for_api_key() {
		$settings = get_option( 'royal_mcp_settings', [] );
		$level    = is_array( $settings ) ? self::normalize( $settings['api_key_access'] ?? '' ) : '';
		return '' !== $level ? $level : 'full';
	}

	/** Level for calls through other MCP servers (Abilities API) and browser agents. */
	public static function for_other_routes() {
		$settings = get_option( 'royal_mcp_settings', [] );
		$level    = is_array( $settings ) ? self::normalize( $settings['other_routes_access'] ?? '' ) : '';
		return '' !== $level ? $level : 'full';
	}
}
