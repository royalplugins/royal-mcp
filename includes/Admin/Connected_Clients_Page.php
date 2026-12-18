<?php
namespace Royal_MCP\Admin;

use Royal_MCP\OAuth\Token_Store;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin submenu listing the AI clients that are connected through OAuth
 * right now: one row per client and WordPress user holding a live token.
 *
 * Each row can be revoked on its own. Revoking ends that client's access for
 * that user and keeps the client's registration, so the user can connect it
 * again from the client. Connections that use the API key are not OAuth
 * clients and are not listed.
 */
class Connected_Clients_Page {

    const MENU_SLUG         = 'royal-mcp-connected-clients';
    const REVOKE_ACTION     = 'royal_mcp_revoke_connection';
    const REVOKE_NONCE      = 'royal_mcp_revoke_connection_nonce';
    const REVOKE_ALL_ACTION = 'royal_mcp_revoke_all_connections';
    const REVOKE_ALL_NONCE  = 'royal_mcp_revoke_all_connections_nonce';
    const ACCESS_ACTION     = 'royal_mcp_set_client_access';
    const ACCESS_NONCE      = 'royal_mcp_set_client_access_nonce';
    const APP_PW_ACTION     = 'royal_mcp_app_password_action';
    const APP_PW_NONCE      = 'royal_mcp_app_password_action_nonce';
    const SCRIPT_HANDLE     = 'royal-mcp-connected-clients';

    public function __construct() {
        // Priority 12 places this submenu after Pending Clients (priority 11).
        add_action( 'admin_menu', [ $this, 'add_menu' ], 12 );
        add_action( 'admin_post_' . self::REVOKE_ACTION, [ $this, 'handle_revoke' ] );
        add_action( 'admin_post_' . self::REVOKE_ALL_ACTION, [ $this, 'handle_revoke_all' ] );
        add_action( 'admin_post_' . self::ACCESS_ACTION, [ $this, 'handle_set_access' ] );
        add_action( 'admin_post_' . self::APP_PW_ACTION, [ $this, 'handle_app_password' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
    }

    /**
     * A confirmation step on the Revoke all button; nothing else on the page needs script.
     */
    public function enqueue( $hook_suffix ) {
        // The page sits under Free's menu or, when absorbed, under Pro's.
        $suffix = '_page_' . self::MENU_SLUG;
        if ( substr( (string) $hook_suffix, -strlen( $suffix ) ) !== $suffix ) {
            return;
        }
        wp_register_script( self::SCRIPT_HANDLE, false, [], ROYAL_MCP_VERSION, true );
        wp_enqueue_script( self::SCRIPT_HANDLE );
        $message = __( 'This disconnects every AI client signed in through OAuth, including any you are using right now. Each one must sign in again. Continue?', 'royal-mcp' );
        wp_add_inline_script(
            self::SCRIPT_HANDLE,
            'document.addEventListener("DOMContentLoaded",function(){var f=document.getElementById("royal-mcp-revoke-all-form");if(f){f.addEventListener("submit",function(e){if(!window.confirm(' . wp_json_encode( $message ) . ')){e.preventDefault();}});}});'
        );
    }

    public function add_menu() {
        add_submenu_page(
            'royal-mcp',
            __( 'Connected Clients', 'royal-mcp' ),
            __( 'Connected Clients', 'royal-mcp' ),
            Settings_Page::admin_capability(),
            self::MENU_SLUG,
            [ $this, 'render' ]
        );
    }

    public function render() {
        if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site OAuth tokens only (wp_royal_mcp_oauth_tokens is per-site-prefixed); sub-site admins can manage their own site's connections
            wp_die( esc_html__( 'You do not have permission to access this page.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
        $rows = Token_Store::list_connections();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only result flags set by this page's own redirect.
        $revoked     = isset( $_GET['revoked'] ) ? absint( wp_unslash( $_GET['revoked'] ) ) : null;
        $revoked_all = isset( $_GET['revoked_all'] ) ? absint( wp_unslash( $_GET['revoked_all'] ) ) : null;
        $blocked     = ! empty( $_GET['revoke_blocked'] );
        $access_saved = isset( $_GET['access_saved'] ) ? sanitize_text_field( wp_unslash( $_GET['access_saved'] ) ) : '';
        $app_pw_done  = isset( $_GET['app_password'] ) ? sanitize_key( wp_unslash( $_GET['app_password'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $format  = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Connected Clients', 'royal-mcp' ); ?></h1>
            <p><?php esc_html_e( 'AI clients that are signed in through OAuth and can use this site right now. Revoking a row ends that client\'s access for that user; the client stays registered, so the user can connect it again from the client. Connections that use the API key are not listed here: they have no sign-in to lose and stay connected until the key is changed.', 'royal-mcp' ); ?></p>

            <?php if ( '' !== $access_saved ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php
                    /* translators: %s: access level, for example Read-only */
                    echo esc_html( sprintf( __( 'Access level saved: %s. It applies to every user of that client.', 'royal-mcp' ), \Royal_MCP\MCP\Support\Access_Levels::label( \Royal_MCP\MCP\Support\Access_Levels::normalize( $access_saved ) ) ) );
                    ?>
                </p></div>
            <?php endif; ?>

            <?php if ( $blocked ) : ?>
                <div class="notice notice-error"><p><?php esc_html_e( 'Session revocation is disabled by a filter on this site.', 'royal-mcp' ); ?></p></div>
            <?php elseif ( null !== $revoked_all ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php
                    /* translators: %d: number of tokens revoked */
                    echo esc_html( sprintf( _n( 'Every connected client has been signed out (%d token revoked).', 'Every connected client has been signed out (%d tokens revoked).', $revoked_all, 'royal-mcp' ), $revoked_all ) );
                    ?>
                </p></div>
            <?php elseif ( null !== $revoked && $revoked > 0 ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php
                    /* translators: %d: number of tokens revoked */
                    echo esc_html( sprintf( _n( 'Access revoked (%d token).', 'Access revoked (%d tokens).', $revoked, 'royal-mcp' ), $revoked ) );
                    ?>
                </p></div>
            <?php elseif ( null !== $revoked ) : ?>
                <div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'That connection had no live tokens left to revoke.', 'royal-mcp' ); ?></p></div>
            <?php endif; ?>

            <?php if ( empty( $rows ) ) : ?>
                <p><strong><?php esc_html_e( 'No AI clients are connected through OAuth right now.', 'royal-mcp' ); ?></strong></p>
            <?php else : ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin:0 0 12px;padding:12px 16px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #d63638;box-shadow:0 1px 1px rgba(0,0,0,.04);">
                    <div style="min-width:0;">
                        <strong style="display:block;font-size:14px;margin-bottom:2px;"><?php esc_html_e( 'Sign out every connected client', 'royal-mcp' ); ?></strong>
                        <span style="color:#50575e;"><?php esc_html_e( 'Ends every connection listed below at once. Clients stay registered and can sign in again. Use it after changing the session length or when responding to an incident.', 'royal-mcp' ); ?></span>
                    </div>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="royal-mcp-revoke-all-form" style="margin:0;flex-shrink:0;">
                        <input type="hidden" name="action" value="<?php echo esc_attr( self::REVOKE_ALL_ACTION ); ?>">
                        <?php wp_nonce_field( self::REVOKE_ALL_NONCE ); ?>
                        <button type="submit" class="button button-primary" style="background:#d63638;border-color:#d63638;color:#fff;box-shadow:none;text-shadow:none;">
                            <?php
                            /* translators: %d: number of connections */
                            echo esc_html( sprintf( _n( 'Revoke all (%d connection)', 'Revoke all (%d connections)', count( $rows ), 'royal-mcp' ), count( $rows ) ) );
                            ?>
                        </button>
                    </form>
                </div>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Client', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Connected as', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Registered', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Last signed in or renewed', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Access', 'royal-mcp' ); ?></th>
                            <th><?php esc_html_e( 'Actions', 'royal-mcp' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $rows as $row ) :
                        $user = get_userdata( $row['user_id'] );
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( '' !== $row['client_name'] ? $row['client_name'] : __( 'Unknown client', 'royal-mcp' ) ); ?></strong><br>
                                <code style="font-size:11px;word-break:break-all;"><?php echo esc_html( $row['client_id'] ); ?></code>
                            </td>
                            <td>
                                <?php if ( $user ) : ?>
                                    <?php echo esc_html( $user->display_name ); ?><br>
                                    <code style="font-size:11px;"><?php echo esc_html( $user->user_login ); ?></code>
                                <?php else : ?>
                                    <?php
                                    /* translators: %d: WordPress user ID */
                                    echo esc_html( sprintf( __( 'Deleted user (ID %d)', 'royal-mcp' ), $row['user_id'] ) );
                                    ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( null === $row['registered_age'] ? __( 'Set in Royal MCP → Connections → Connection settings', 'royal-mcp' ) : self::describe_age( $row['registered_age'], $format ) ); ?></td>
                            <td><?php echo esc_html( self::describe_age( $row['last_issued_age'], $format ) ); ?></td>
                            <td><?php self::render_status( $row, $format ); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                    <input type="hidden" name="action" value="<?php echo esc_attr( self::ACCESS_ACTION ); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo esc_attr( $row['client_id'] ); ?>">
                                    <?php wp_nonce_field( self::ACCESS_NONCE ); ?>
                                    <select name="level" aria-label="<?php esc_attr_e( 'Access level for this client', 'royal-mcp' ); ?>">
                                        <?php foreach ( \Royal_MCP\MCP\Support\Access_Levels::LEVELS as $level ) : ?>
                                            <option value="<?php echo esc_attr( $level ); ?>" <?php selected( \Royal_MCP\MCP\Support\Access_Levels::for_client( $row['client_id'] ), $level ); ?>><?php echo esc_html( \Royal_MCP\MCP\Support\Access_Levels::label( $level ) ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="button"><?php esc_html_e( 'Save', 'royal-mcp' ); ?></button>
                                    <?php if ( \Royal_MCP\MCP\Support\Access_Levels::is_inherited( $row['client_id'] ) ) : ?>
                                        <span class="description"><?php esc_html_e( 'Same as an earlier registration of this client. Choose Full and Save to lift it.', 'royal-mcp' ); ?></span>
                                    <?php endif; ?>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                                    <input type="hidden" name="action" value="<?php echo esc_attr( self::REVOKE_ACTION ); ?>">
                                    <input type="hidden" name="client_id" value="<?php echo esc_attr( $row['client_id'] ); ?>">
                                    <input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $row['user_id'] ); ?>">
                                    <?php wp_nonce_field( self::REVOKE_NONCE ); ?>
                                    <button type="submit" class="button" style="color:#b32d2e;"><?php esc_html_e( 'Revoke access', 'royal-mcp' ); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php self::render_ended( $format ); ?>
            <?php $this->render_app_passwords( $format, $app_pw_done ); ?>
        </div>
        <?php
    }

    /**
     * Application Passwords that called Royal MCP tools through the WordPress
     * Abilities API or an MCP Adapter server.
     */
    private function render_app_passwords( $format, $done ) {
        $rows    = \Royal_MCP\MCP\Support\App_Password_Connections::list_connections();
        $notices = [
            'blocked'   => __( 'That Application Password is now blocked from Royal MCP. WordPress keeps it, so other plugins can still use it.', 'royal-mcp' ),
            'unblocked' => __( 'That Application Password can use Royal MCP again.', 'royal-mcp' ),
            'deleted'   => __( 'That Application Password was deleted in WordPress.', 'royal-mcp' ),
            'forgotten' => __( 'That Application Password was removed from this list.', 'royal-mcp' ),
            'failed'    => __( 'That action did not complete. The Application Password may already have been deleted.', 'royal-mcp' ),
        ];
        ?>
        <h2 style="margin-top:32px;"><?php esc_html_e( 'Application Passwords', 'royal-mcp' ); ?></h2>
        <p class="description" style="max-width:820px;">
            <?php esc_html_e( 'Applications that use Royal MCP tools through the WordPress Abilities API or another MCP server sign in with an Application Password. Block stops that password from using Royal MCP; WordPress keeps it. Delete removes the password from WordPress, so it stops working everywhere.', 'royal-mcp' ); ?>
        </p>
        <?php if ( isset( $notices[ $done ] ) ) : ?>
            <div class="notice <?php echo esc_attr( 'failed' === $done ? 'notice-error' : 'notice-success' ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $done ] ); ?></p></div>
        <?php endif; ?>
        <?php if ( ! $rows ) : ?>
            <p><?php esc_html_e( 'No Application Password has used Royal MCP tools yet.', 'royal-mcp' ); ?></p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th><?php esc_html_e( 'User', 'royal-mcp' ); ?></th>
                    <th><?php esc_html_e( 'Application Password', 'royal-mcp' ); ?></th>
                    <th><?php esc_html_e( 'First used', 'royal-mcp' ); ?></th>
                    <th><?php esc_html_e( 'Last used', 'royal-mcp' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'royal-mcp' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'royal-mcp' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <td><?php echo esc_html( '' !== $row['user_login'] ? $row['user_login'] : sprintf( /* translators: %d: user ID */ __( 'Deleted user #%d', 'royal-mcp' ), $row['user_id'] ) ); ?></td>
                        <td><?php echo esc_html( $row['exists'] ? ( '' !== $row['name'] ? $row['name'] : __( '(no name)', 'royal-mcp' ) ) : __( 'Deleted in WordPress', 'royal-mcp' ) ); ?></td>
                        <td><?php echo $row['first_seen'] ? esc_html( wp_date( $format, $row['first_seen'] ) ) : '&mdash;'; ?></td>
                        <td><?php echo $row['last_seen'] ? esc_html( wp_date( $format, $row['last_seen'] ) ) : '&mdash;'; ?></td>
                        <td><?php echo esc_html( $row['blocked'] ? __( 'Blocked', 'royal-mcp' ) : __( 'Allowed', 'royal-mcp' ) ); ?></td>
                        <td>
                            <?php
                            $actions = [ $row['blocked'] ? 'unblock' : 'block' ];
                            if ( $row['exists'] ) {
                                $actions[] = 'delete';
                            } else {
                                $actions[] = 'forget';
                            }
                            $labels = [
                                'block'   => __( 'Block', 'royal-mcp' ),
                                'unblock' => __( 'Allow again', 'royal-mcp' ),
                                'delete'  => __( 'Delete', 'royal-mcp' ),
                                'forget'  => __( 'Remove from list', 'royal-mcp' ),
                            ];
                            foreach ( $actions as $act ) :
                                ?>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;margin:0 6px 0 0;"<?php echo 'delete' === $act ? ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( __( 'Delete this Application Password in WordPress? Every application using it stops working.', 'royal-mcp' ) ) ) . ');"' : ''; ?>>
                                    <input type="hidden" name="action" value="<?php echo esc_attr( self::APP_PW_ACTION ); ?>">
                                    <input type="hidden" name="do" value="<?php echo esc_attr( $act ); ?>">
                                    <input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $row['user_id'] ); ?>">
                                    <input type="hidden" name="uuid" value="<?php echo esc_attr( $row['uuid'] ); ?>">
                                    <?php wp_nonce_field( self::APP_PW_NONCE ); ?>
                                    <button type="submit" class="button"<?php echo in_array( $act, [ 'block', 'delete' ], true ) ? ' style="color:#b32d2e;"' : ''; ?>><?php echo esc_html( $labels[ $act ] ); ?></button>
                                </form>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php
    }

    /** Block, allow again, delete in WordPress, or drop from the list. */
    public function handle_app_password() {
        if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); the lists are per-site options; deleting also needs edit_user on the owner, checked below
            wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::APP_PW_NONCE );
        $do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
        $uuid    = isset( $_POST['uuid'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) ) : '';
        $page    = admin_url( 'admin.php?page=' . self::MENU_SLUG );
        $apc     = '\Royal_MCP\MCP\Support\App_Password_Connections';
        if ( $user_id < 1 || ! $apc::valid_uuid( $uuid ) || ! in_array( $do, [ 'block', 'unblock', 'delete', 'forget' ], true ) ) {
            wp_die( esc_html__( 'A valid action, user and Application Password are required.', 'royal-mcp' ), '', [ 'response' => 400 ] );
        }
        $result = 'failed';
        if ( 'block' === $do ) {
            $result = $apc::block( $user_id, $uuid ) ? 'blocked' : 'failed';
        } elseif ( 'unblock' === $do ) {
            $result = $apc::unblock( $user_id, $uuid ) ? 'unblocked' : 'failed';
        } elseif ( 'delete' === $do ) {
            if ( ! current_user_can( 'edit_user', $user_id ) ) {
                wp_die( esc_html__( 'You do not have permission to manage this user\'s Application Passwords.', 'royal-mcp' ), '', [ 'response' => 403 ] );
            }
            $deleted = $apc::delete_in_wordpress( $user_id, $uuid );
            $result  = is_wp_error( $deleted ) ? 'failed' : 'deleted';
        } else {
            $apc::forget( $user_id, $uuid );
            $result = 'forgotten';
        }

        global $wpdb;
        $current_user = wp_get_current_user();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
        $wpdb->insert(
            $wpdb->prefix . 'royal_mcp_logs',
            [
                'mcp_server'    => 'MCP Server',
                'action'        => 'app_password:' . $do,
                'request_data'  => wp_json_encode( [
                    'user_id'        => (int) $current_user->ID,
                    'user_login'     => $current_user->user_login,
                    'target_user_id' => $user_id,
                    'uuid'           => $uuid,
                ] ),
                'response_data' => wp_json_encode( [ 'result' => $result ] ),
                'status'        => 'failed' === $result ? 'error' : 'success',
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );
        wp_safe_redirect( add_query_arg( 'app_password', $result, $page ) );
        exit;
    }

    /**
     * A point in the past given as seconds ago: the date in the site's time
     * zone and format, followed by how long ago that was.
     */
    /** Status of one live connection: connected, ends soon, or quiet since a date. */
    private static function render_status( array $row, $format ) {
        $status = \Royal_MCP\OAuth\Connection_Status::live_status( $row );
        if ( 'ends_soon' === $status['state'] ) {
            echo '<span style="color:#996800;font-weight:600;">' . esc_html(
                /* translators: %s: date and time */
                sprintf( __( 'Ends %s unless used', 'royal-mcp' ), wp_date( $format, (int) $status['ends_at'] ) )
            ) . '</span>';
            return;
        }
        if ( 'quiet' === $status['state'] ) {
            echo esc_html(
                /* translators: %s: date */
                sprintf( __( 'Quiet since %s', 'royal-mcp' ), wp_date( (string) get_option( 'date_format' ), (int) $status['quiet_since'] ) )
            );
            return;
        }
        esc_html_e( 'Connected', 'royal-mcp' );
    }

    /** Connections that ended in the last 30 days and have not signed in again. */
    private static function render_ended( $format ) {
        $ended = \Royal_MCP\OAuth\Connection_Status::ended();
        if ( ! $ended ) {
            return;
        }
        ?>
        <h2 style="margin-top:28px;"><?php esc_html_e( 'Signed out recently', 'royal-mcp' ); ?></h2>
        <p><?php esc_html_e( 'Connections that ended in the last 30 days and have not signed in again. The site only lists what it knows for certain: a client that is blocked before it reaches WordPress is never seen here.', 'royal-mcp' ); ?></p>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr>
                <th><?php esc_html_e( 'Client', 'royal-mcp' ); ?></th>
                <th><?php esc_html_e( 'Connected as', 'royal-mcp' ); ?></th>
                <th><?php esc_html_e( 'Ended', 'royal-mcp' ); ?></th>
                <th><?php esc_html_e( 'Why', 'royal-mcp' ); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ( $ended as $entry ) :
                $user = get_userdata( (int) $entry['user_id'] );
                $name = (string) $entry['client_name'];
                ?>
                <tr>
                    <td><strong><?php echo esc_html( '' !== $name ? $name : __( 'Unknown client', 'royal-mcp' ) ); ?></strong></td>
                    <td><?php echo esc_html( $user ? $user->display_name : sprintf( /* translators: %d: WordPress user ID */ __( 'Deleted user (ID %d)', 'royal-mcp' ), (int) $entry['user_id'] ) ); ?></td>
                    <td><?php echo esc_html( wp_date( $format, (int) $entry['at'] ) ); ?></td>
                    <td>
                        <?php echo esc_html( \Royal_MCP\OAuth\Connection_Status::reason_text( $entry['reason'] ) ); ?>
                        <?php if ( 'user_removed' !== $entry['reason'] ) : ?>
                            <br><span class="description"><?php echo esc_html( \Royal_MCP\OAuth\Connection_Status::reconnect_text( $name ) ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private static function describe_age( $seconds_ago, $format ) {
        $when = time() - max( 0, (int) $seconds_ago );
        /* translators: 1: date and time, 2: time difference such as "5 mins" */
        return sprintf( __( '%1$s (%2$s ago)', 'royal-mcp' ), wp_date( $format, $when ), human_time_diff( $when, time() ) );
    }

    public function handle_revoke() {
        if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site OAuth tokens only (wp_royal_mcp_oauth_tokens is per-site-prefixed); sub-site admins can manage their own site's connections
            wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::REVOKE_NONCE );

        $client_id = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
        $user_id   = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
        if ( '' === $client_id || $user_id < 1 ) {
            wp_die( esc_html__( 'client_id and user_id required.', 'royal-mcp' ), '', [ 'response' => 400 ] );
        }

        $page = admin_url( 'admin.php?page=' . self::MENU_SLUG );

        // The same switch that lets a site turn off "Revoke all".
        if ( ! apply_filters( 'royal_mcp_revoke_all_sessions_allowed', true, get_current_user_id() ) ) {
            wp_safe_redirect( add_query_arg( 'revoke_blocked', '1', $page ) );
            exit;
        }

        if ( Token_Store::connection_is_live( $client_id, $user_id ) ) {
            \Royal_MCP\OAuth\Connection_Status::record( $client_id, $user_id, 'revoked' );
        }
        $revoked = Token_Store::revoke_connection( $client_id, $user_id );

        global $wpdb;
        $current_user = wp_get_current_user();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
        $wpdb->insert(
            $wpdb->prefix . 'royal_mcp_logs',
            [
                'mcp_server'    => 'OAuth Server',
                'action'        => 'oauth:revoke_connection',
                'request_data'  => wp_json_encode( [
                    'user_id'        => (int) $current_user->ID,
                    'user_login'     => $current_user->user_login,
                    'client_id'      => $client_id,
                    'target_user_id' => $user_id,
                ] ),
                'response_data' => wp_json_encode( [ 'revoked_count' => $revoked ] ),
                'status'        => 'success',
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );

        wp_safe_redirect( add_query_arg( 'revoked', (string) $revoked, $page ) );
        exit;
    }

    /**
     * Set one OAuth client's access level (Full, Read-only, Drafts only).
     * It applies to every user of that client and survives a revoke, since
     * the client stays registered.
     */
    public function handle_set_access() {
        if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site option royal_mcp_client_access only
            wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::ACCESS_NONCE );

        $client_id = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
        $level     = isset( $_POST['level'] ) ? sanitize_text_field( wp_unslash( $_POST['level'] ) ) : '';
        $prior     = \Royal_MCP\MCP\Support\Access_Levels::for_client( $client_id );
        try {
            $saved = \Royal_MCP\MCP\Support\Access_Levels::set_client( $client_id, $level );
        } catch ( \InvalidArgumentException $e ) {
            wp_die( esc_html( $e->getMessage() ), '', [ 'response' => 400 ] );
        }

        global $wpdb;
        $current_user = wp_get_current_user();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
        $wpdb->insert(
            $wpdb->prefix . 'royal_mcp_logs',
            [
                'mcp_server'    => 'OAuth Server',
                'action'        => 'oauth:set_client_access',
                'request_data'  => wp_json_encode( [
                    'user_id'    => (int) $current_user->ID,
                    'user_login' => $current_user->user_login,
                    'client_id'  => $client_id,
                ] ),
                'response_data' => wp_json_encode( [ 'previous' => $prior, 'next' => $saved ] ),
                'status'        => 'success',
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );

        wp_safe_redirect( add_query_arg( 'access_saved', $saved, admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
        exit;
    }

    /**
     * Sign out every OAuth client at once. Registrations and settings stay;
     * only issued tokens are revoked, so each client can sign in again.
     */
    public function handle_revoke_all() {
        if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site OAuth tokens only (wp_royal_mcp_oauth_tokens is per-site-prefixed)
            wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
        // Only the form's POST may do this; a followed link must not.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with a fixed method name
        if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
            wp_die( esc_html__( 'Use the Revoke all button under Royal MCP → Connections → Connected Clients.', 'royal-mcp' ), '', [ 'response' => 405 ] );
        }
        check_admin_referer( self::REVOKE_ALL_NONCE );

        $page = admin_url( 'admin.php?page=' . self::MENU_SLUG );

        if ( ! apply_filters( 'royal_mcp_revoke_all_sessions_allowed', true, get_current_user_id() ) ) {
            wp_safe_redirect( add_query_arg( 'revoke_blocked', '1', $page ) );
            exit;
        }

        \Royal_MCP\OAuth\Connection_Status::record_for_all( 'revoked_all' );
        $revoked = Token_Store::revoke_all_tokens();

        global $wpdb;
        $current_user = wp_get_current_user();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
        $wpdb->insert(
            $wpdb->prefix . 'royal_mcp_logs',
            [
                'mcp_server'    => 'OAuth Server',
                'action'        => 'oauth:revoke_all_sessions',
                'request_data'  => wp_json_encode( [
                    'user_id'    => (int) $current_user->ID,
                    'user_login' => $current_user->user_login,
                ] ),
                'response_data' => wp_json_encode( [ 'revoked_count' => $revoked ] ),
                'status'        => 'success',
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );

        wp_safe_redirect( add_query_arg( 'revoked_all', (string) $revoked, $page ) );
        exit;
    }
}
