<?php
/**
 * Connection status: why an OAuth connection ended, and how a live one stands.
 *
 * The site can only be sure of a few things about a connection. It is signed out
 * when its last sign-in ran out without renewal or was ended (by the owner, a
 * password change, a removed user, the client itself, or a refresh token used
 * twice). A live one may end soon when nothing renews it. A quiet one is a fact,
 * not a fault. The reason is recorded when tokens end, before the daily cleanup
 * deletes them; no token or hash is kept. Only tokens this site issued are looked
 * at, so an unknown token changes nothing.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\OAuth;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Connection_Status {

    /** Ended connections, keyed by client and user. Not autoloaded. */
    const OPTION = 'royal_mcp_connection_ends';

    /** Most ended connections kept; the oldest go first. */
    const MAX_ENTRIES = 50;

    /** A live connection whose sign-in ends within this many seconds "ends soon". */
    const ENDS_SOON = 5 * DAY_IN_SECONDS;

    /** A live connection with no token issued for this long is "quiet". */
    const QUIET_AFTER = 7 * DAY_IN_SECONDS;

    /** Ended connections listed for this long. */
    const SHOW_FOR = 30 * DAY_IN_SECONDS;

    /** Reasons that mean the client was signed out without anyone here choosing it. */
    const ALERT_REASONS = [ 'expired', 'reused', 'code_reused' ];

    /** Live connections of this request, from one query; see live_index(). */
    private static $live = null;

    /**
     * Record that a connection ended. The first reason after the last sign-in wins,
     * so the cleanup that later deletes revoked rows does not overwrite it.
     *
     * @param string $client_id Client.
     * @param int    $user_id   User the tokens acted as.
     * @param string $reason    expired, reused, code_reused, revoked, revoked_all, password, user_removed,
     *                          client_revoked, not_allowed, client_changed or needs_approval.
     * @return bool Whether a new end was recorded.
     */
    public static function record( $client_id, $user_id, $reason ) {
        $client_id = (string) $client_id;
        $user_id   = (int) $user_id;
        $reason    = sanitize_key( (string) $reason );
        if ( '' === $client_id || $user_id <= 0 || '' === $reason ) {
            return false;
        }
        $ends = self::all();
        $key  = self::key( $client_id, $user_id );
        $last = self::last_sign_in( $client_id, $user_id );
        if ( isset( $ends[ $key ] ) && ( null === $last || (int) $ends[ $key ]['at'] >= $last ) ) {
            return false;
        }
        $client = Token_Store::get_client( $client_id );
        $ends[ $key ] = [
            'client_id'   => $client_id,
            'client_name' => is_array( $client ) ? (string) ( $client['client_name'] ?? '' ) : '',
            'user_id'     => $user_id,
            'reason'      => $reason,
            'at'          => time(),
        ];
        uasort( $ends, static function ( $a, $b ) {
            return (int) $b['at'] <=> (int) $a['at'];
        } );
        $ends = array_slice( $ends, 0, self::MAX_ENTRIES, true );
        update_option( self::OPTION, $ends, false );
        self::$live = null;
        if ( in_array( $reason, self::ALERT_REASONS, true ) ) {
            /**
             * A connection was signed out without anyone on this site choosing it.
             *
             * @param array $entry client_id, client_name, user_id, reason, at.
             */
            do_action( 'royal_mcp_connection_ended', $ends[ $key ] );
        }
        return true;
    }

    /**
     * Record an end for every live connection of a user, before its tokens are revoked.
     *
     * @param int    $user_id User.
     * @param string $reason  Reason.
     */
    public static function record_for_user( $user_id, $reason ) {
        foreach ( self::live_pairs( 'user_id', (int) $user_id ) as $pair ) {
            self::record( $pair['client_id'], (int) $pair['user_id'], $reason );
        }
    }

    /**
     * Record an end for every live connection of a client, before its tokens are revoked.
     *
     * @param string $client_id Client.
     * @param string $reason    Reason.
     */
    public static function record_for_client( $client_id, $reason ) {
        foreach ( self::live_pairs( 'client_id', (string) $client_id ) as $pair ) {
            self::record( $pair['client_id'], (int) $pair['user_id'], $reason );
        }
    }

    /**
     * Record an end only when, after a partial revoke, the connection has nothing live left.
     *
     * @param string $client_id Client.
     * @param int    $user_id   User.
     * @param string $reason    Reason.
     */
    public static function record_if_ended( $client_id, $user_id, $reason ) {
        if ( ! Token_Store::connection_is_live( (string) $client_id, (int) $user_id ) ) {
            self::record( (string) $client_id, (int) $user_id, $reason );
        }
    }

    /** Record an end for every live connection, before all tokens are revoked. */
    public static function record_for_all( $reason ) {
        foreach ( self::live_pairs( '', null ) as $pair ) {
            self::record( $pair['client_id'], (int) $pair['user_id'], $reason );
        }
    }

    /**
     * A refresh token was refused. When it is one this site issued and its connection
     * has nothing live left, the sign-in ran out.
     *
     * @param string $hash sha256 of the presented refresh token.
     */
    public static function after_refresh_refused( $hash ) {
        global $wpdb;
        $table = Token_Store::tokens_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT client_id, user_id, revoked, expires_at FROM `{$table}` WHERE token_hash = %s AND token_type = 'refresh' LIMIT 1", (string) $hash ), ARRAY_A );
        if ( ! $row || 1 === (int) $row['revoked'] || (string) $row['expires_at'] > gmdate( 'Y-m-d H:i:s' ) ) {
            return;
        }
        if ( Token_Store::connection_is_live( (string) $row['client_id'], (int) $row['user_id'] ) ) {
            return;
        }
        self::record( (string) $row['client_id'], (int) $row['user_id'], 'expired' );
    }

    /**
     * Before the daily cleanup deletes expired rows: connections whose every token ran
     * out (none revoked by anyone) were signed out by time.
     */
    public static function before_cleanup() {
        global $wpdb;
        $table = Token_Store::tokens_table();
        $now   = gmdate( 'Y-m-d H:i:s' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT client_id, user_id FROM `{$table}` GROUP BY client_id, user_id
             HAVING SUM( token_type = 'refresh' ) > 0 AND SUM( revoked = 1 ) = 0 AND SUM( revoked IN ( 0, 2 ) AND expires_at > %s ) = 0
             LIMIT 500",
            $now
        ), ARRAY_A );
        foreach ( (array) $rows as $row ) {
            self::record( (string) $row['client_id'], (int) $row['user_id'], 'expired' );
        }
    }

    /**
     * Ended connections still worth showing: not live again, ended within SHOW_FOR.
     *
     * @return array[] Newest first.
     */
    public static function ended() {
        $live = self::live_index();
        $out  = [];
        foreach ( self::all() as $entry ) {
            if ( time() - (int) $entry['at'] > self::SHOW_FOR ) {
                continue;
            }
            if ( isset( $live['pairs'][ self::key( $entry['client_id'], $entry['user_id'] ) ] ) ) {
                continue;
            }
            // The same app registered again under a new client id and signed in: it is connected.
            $name = strtolower( trim( (string) $entry['client_name'] ) );
            if ( '' !== $name && isset( $live['names'][ $name . '|' . (int) $entry['user_id'] ] ) ) {
                continue;
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Status of a live connection from list_connections().
     *
     * @param array $row client_id, user_id, last_issued_age.
     * @return array{state:string, ends_at:int|null, quiet_since:int|null}
     */
    public static function live_status( array $row ) {
        $live    = self::live_index();
        $ends_at = $live['pairs'][ self::key( $row['client_id'], $row['user_id'] ) ] ?? null;
        $issued  = time() - max( 0, (int) ( $row['last_issued_age'] ?? 0 ) );
        if ( null !== $ends_at && $ends_at - time() <= self::ENDS_SOON ) {
            return [ 'state' => 'ends_soon', 'ends_at' => $ends_at, 'quiet_since' => $issued ];
        }
        if ( time() - $issued >= self::QUIET_AFTER ) {
            return [ 'state' => 'quiet', 'ends_at' => $ends_at, 'quiet_since' => $issued ];
        }
        return [ 'state' => 'connected', 'ends_at' => $ends_at, 'quiet_since' => null ];
    }

    /**
     * Plain words for why a connection ended, and whether it needs a new sign-in.
     *
     * @param string $reason Recorded reason.
     * @return string
     */
    public static function reason_text( $reason ) {
        switch ( (string) $reason ) {
            case 'expired':
                return __( 'Signed out: its sign-in ran out (30 days without being renewed).', 'royal-mcp' );
            case 'reused':
                return __( 'Signed out: a renewal code was used twice, so the sign-in was ended to be safe.', 'royal-mcp' );
            case 'revoked':
                return __( 'Access revoked on this site.', 'royal-mcp' );
            case 'revoked_all':
                return __( 'Signed out with "Revoke all".', 'royal-mcp' );
            case 'password':
                return __( 'Signed out because the user\'s password changed.', 'royal-mcp' );
            case 'user_removed':
                return __( 'The user was removed from this site.', 'royal-mcp' );
            case 'client_revoked':
                return __( 'The AI client signed itself out.', 'royal-mcp' );
            case 'code_reused':
                return __( 'Signed out: a sign-in code was used twice, so the sign-in was ended to be safe.', 'royal-mcp' );
            case 'not_allowed':
                return __( 'Signed out: the user may no longer connect AI clients.', 'royal-mcp' );
            case 'client_changed':
                return __( 'Signed out: the client ID in Connection settings was changed.', 'royal-mcp' );
            case 'needs_approval':
                return __( 'Signed out: the client changed its sign-in addresses and is waiting for approval.', 'royal-mcp' );
            case 'reset':
                return __( 'Signed out with "Reset OAuth state".', 'royal-mcp' );
        }
        return __( 'Signed out.', 'royal-mcp' );
    }

    /**
     * How to connect again from the client.
     *
     * @param string $client_name Client name as registered.
     * @return string
     */
    public static function reconnect_text( $client_name ) {
        $name = '' !== trim( (string) $client_name ) ? (string) $client_name : __( 'the AI client', 'royal-mcp' );
        /* translators: %s: client name, for example Claude */
        return sprintf( __( 'To reconnect: in %s, open its connector (MCP) settings, choose this site and sign in again with a WordPress account.', 'royal-mcp' ), $name );
    }

    /**
     * Counts for one line on the dashboard.
     *
     * @return array{signed_out:int, ends_soon:int}
     */
    public static function summary() {
        $signed_out = 0;
        foreach ( self::ended() as $entry ) {
            if ( in_array( (string) $entry['reason'], self::ALERT_REASONS, true ) ) {
                $signed_out++;
            }
        }
        $ends_soon = 0;
        foreach ( self::live_index()['pairs'] as $ends_at ) {
            if ( null !== $ends_at && $ends_at - time() <= self::ENDS_SOON ) {
                $ends_soon++;
            }
        }
        return [ 'signed_out' => $signed_out, 'ends_soon' => $ends_soon ];
    }

    /** @return array[] All recorded ends. */
    private static function all() {
        $ends = get_option( self::OPTION, [] );
        if ( ! is_array( $ends ) ) {
            return [];
        }
        return array_filter( $ends, static function ( $e ) {
            return is_array( $e ) && isset( $e['client_id'], $e['user_id'], $e['reason'], $e['at'] );
        } );
    }

    private static function key( $client_id, $user_id ) {
        return md5( (string) $client_id ) . ':' . (int) $user_id;
    }

    /** When the connection's newest token was issued, as a Unix time; null when it has none. */
    private static function last_sign_in( $client_id, $user_id ) {
        global $wpdb;
        $table = Token_Store::tokens_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
        $age = $wpdb->get_var( $wpdb->prepare( "SELECT MIN( TIMESTAMPDIFF( SECOND, created_at, NOW() ) ) FROM `{$table}` WHERE client_id = %s AND user_id = %d", (string) $client_id, (int) $user_id ) );
        return null === $age ? null : time() - max( 0, (int) $age );
    }

    /**
     * Every live connection in one query, kept for the rest of the request:
     * pairs maps client|user to when its renewable sign-in runs out (null when it has none),
     * names maps lower-case client name|user for live connections.
     *
     * @return array{pairs:array, names:array}
     */
    private static function live_index() {
        if ( null !== self::$live ) {
            return self::$live;
        }
        global $wpdb;
        $table   = Token_Store::tokens_table();
        $clients = Token_Store::clients_table();
        $now     = gmdate( 'Y-m-d H:i:s' );
        // A network site where the plugin never ran has no tables: no connections, and no error logged.
        $quiet = $wpdb->suppress_errors( true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from safe helpers
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT t.client_id, t.user_id, MAX( CASE WHEN t.token_type = 'refresh' AND t.revoked = 0 THEN t.expires_at END ) AS ends_at, MAX( c.client_name ) AS client_name
             FROM `{$table}` t LEFT JOIN `{$clients}` c ON c.client_id = t.client_id
             WHERE t.revoked IN ( 0, 2 ) AND t.expires_at > %s GROUP BY t.client_id, t.user_id LIMIT 1000",
            $now
        ), ARRAY_A );
        $wpdb->suppress_errors( $quiet );
        $live = [ 'pairs' => [], 'names' => [] ];
        foreach ( (array) $rows as $row ) {
            $live['pairs'][ self::key( $row['client_id'], $row['user_id'] ) ] = $row['ends_at'] ? (int) strtotime( $row['ends_at'] . ' UTC' ) : null;
            $name = strtolower( trim( (string) $row['client_name'] ) );
            if ( '' !== $name ) {
                $live['names'][ $name . '|' . (int) $row['user_id'] ] = true;
            }
        }
        self::$live = $live;
        return $live;
    }

    /** Forget this request's live connections (after tokens change, or in tests). */
    public static function reset_cache() {
        self::$live = null;
    }

    /** Live client and user pairs, all of them or for one user. */
    private static function live_pairs( $column, $value ) {
        global $wpdb;
        $table = Token_Store::tokens_table();
        $now   = gmdate( 'Y-m-d H:i:s' );
        if ( 'client_id' === $column ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT client_id, user_id FROM `{$table}` WHERE client_id = %s AND revoked IN ( 0, 2 ) AND expires_at > %s LIMIT 500", (string) $value, $now ), ARRAY_A );
        } elseif ( 'user_id' === $column ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT client_id, user_id FROM `{$table}` WHERE user_id = %d AND revoked IN ( 0, 2 ) AND expires_at > %s LIMIT 500", (int) $value, $now ), ARRAY_A );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from a safe helper
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT client_id, user_id FROM `{$table}` WHERE revoked IN ( 0, 2 ) AND expires_at > %s LIMIT 500", $now ), ARRAY_A );
        }
        return (array) $rows;
    }
}
