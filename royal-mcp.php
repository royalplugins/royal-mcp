<?php
/**
 * Plugin Name: Royal MCP – Secure AI Connector for Claude, ChatGPT & any LLM via MCP
 * Plugin URI: https://royalplugins.com/support/royal-mcp/
 * Description: Integrate Model Context Protocol (MCP) servers with WordPress to enable LLM interactions with your site
 * Version: 2.0.10
 * Author: Royal Plugins
 * Author URI: https://www.royalplugins.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path: /languages
 * Text Domain: royal-mcp
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Pro ships every free feature and deactivates this plugin on activation.
// If Pro's class is already declared (Pro is loading first or Pro's
// vendored copy of this file has already run), bail cleanly and register
// an activation-time refusal so the user sees a clear error instead of a
// silently-inert plugin when they try to activate Free alongside Pro.
// When Pro is active this copy may load before Pro's (plugins load in name order): step aside, and
// Pro runs on its own copy, which Pro marks with ROYAL_MCP_LOADED_BY_PRO before loading it (two
// copies at once would register every tool twice).
$royal_mcp_pro_active = ! defined( 'ROYAL_MCP_LOADED_BY_PRO' ) && file_exists( WP_PLUGIN_DIR . '/royal-mcp-pro/royal-mcp-pro.php' ) && (
	in_array( 'royal-mcp-pro/royal-mcp-pro.php', (array) get_option( 'active_plugins', array() ), true )
	|| ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )['royal-mcp-pro/royal-mcp-pro.php'] ) )
);
if ( class_exists( 'Royal_MCP_Plugin', false ) || $royal_mcp_pro_active ) {
    register_activation_hook( __FILE__, function () {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( is_plugin_active( 'royal-mcp-pro/royal-mcp-pro.php' ) ) {
            wp_die(
                esc_html__( 'Royal MCP Pro is already active. It includes every Royal MCP feature — you don\'t need the free plugin alongside it. Deactivate Royal MCP Pro first if you want to use the free plugin instead.', 'royal-mcp' ),
                esc_html__( 'Royal MCP already active as part of Royal MCP Pro', 'royal-mcp' ),
                array( 'back_link' => true )
            );
        }
    } );
    return;
}

// Define plugin constants.
defined( 'ROYAL_MCP_VERSION' )          || define( 'ROYAL_MCP_VERSION', '2.0.10' );
defined( 'ROYAL_MCP_PLUGIN_DIR' )       || define( 'ROYAL_MCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
defined( 'ROYAL_MCP_PLUGIN_URL' )       || define( 'ROYAL_MCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'ROYAL_MCP_PLUGIN_FILE' )      || define( 'ROYAL_MCP_PLUGIN_FILE', __FILE__ );
defined( 'ROYAL_MCP_PLUGIN_BASENAME' )  || define( 'ROYAL_MCP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Autoloader
spl_autoload_register(function ($class) {
    $prefix = 'Royal_MCP\\';
    $base_dir = ROYAL_MCP_PLUGIN_DIR . 'includes/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// MUST wrap in class_exists gate — PHP hoists top-level declarations at parse time.
if ( ! class_exists( 'Royal_MCP_Plugin', false ) ) :

/**
 * Main plugin class
 */
class Royal_MCP_Plugin {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);

        add_action('plugins_loaded', [$this, 'maybe_upgrade_db'], 5);
        add_action('plugins_loaded', [$this, 'init']);
        add_action('rest_api_init', [$this, 'register_mcp_endpoint']);

        // Force Cache-Control: no-store on every response in our namespace.
        add_filter('rest_post_dispatch', [$this, 'force_no_store_on_namespace'], 10, 3);

        // RFC 8288 Link header pointing at the agent-readiness discovery
        // documents. Emitted on every /mcp response (canonical REST route +
        // /mcp root alias + namespace-root alias) so any agent runtime that
        // hits the MCP endpoint discovers the server-card + agent-skills
        // + OAuth authorization-server without extra probing.
        add_filter('rest_post_dispatch', [$this, 'add_agent_readiness_link_headers'], 10, 3);

        // Re-force jsonrpc="2.0" pre-encode; some transformers float-cast it to "2".
        add_filter('rest_pre_echo_response', [$this, 'force_jsonrpc_version'], 999, 3);

        // OAuth 2.1 endpoints (served at domain root, not under /wp-json/).
        add_action('init', [$this, 'register_oauth_rewrites']);
        add_filter('query_vars', [$this, 'register_oauth_query_vars']);
        add_action('parse_request', [$this, 'handle_oauth_request']); // audit:https-at-edge -- TLS is the site's; plain HTTP stays usable for local testing and the settings page says AI clients need HTTPS
        // Discovery documents only Royal MCP serves are answered before WordPress
        // parses the request, so a handler that claims every /.well-known/oauth-*
        // path while the request is parsed cannot answer them in our place.
        add_filter('do_parse_request', [$this, 'answer_own_discovery_documents'], 10, 2);
        // The namespace token / register / revoke routes answer bad request bodies in
        // OAuth's error format, like the site-root addresses, not WordPress's REST one.
        add_filter('rest_request_before_callbacks', [$this, 'let_oauth_answer_invalid_json'], 10, 3);
        add_filter('application_password_is_api_request', [$this, 'leave_client_credentials_to_oauth']);

        // Rewrite-flush trigger. When ROYAL_MCP_VERSION advances (e.g. 1.5.0
        // → 1.5.1 adds the /mcp root alias), upgraders who never
        // deactivate/reactivate would otherwise never see the new rule land
        // in WP's cached rewrite_rules option. Runs on the first request of
        // any kind after an update (auto-updates may never see wp-admin);
        // after that it is one option read.
        add_action('init', [$this, 'maybe_flush_rewrites'], 99);

        // WebMCP bootstrap-shim JS — enqueued on the frontend only when the
        // Browser Agents toggle is ON and the visitor is logged in. Runs at
        // wp_enqueue_scripts priority 1 so it lands in <head> before any
        // Cloudflare-injected bridge script that expects to POST to /mcp.
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_webmcp_bootstrap'], 1);

        // Strip GET/HEAD rewrites for POST-only endpoints (/register, /token, /revoke) so browser visits fall through.
        add_filter('option_rewrite_rules', [__CLASS__, 'strip_oauth_get_only_rules']);
        // ...and answer 405 for those visits when nothing else on the site is at that address.
        // Priority 1: ahead of WordPress's own handling of a 404, which may redirect to a similar URL.
        add_action('template_redirect', [$this, 'answer_405_for_oauth_post_paths'], 1);

        // Scheduled token cleanup. Activation schedules it; a site that only
        // ever updated the plugin gets it scheduled on its next request.
        add_action('init', [$this, 'ensure_cleanup_scheduled'], 20);
        // A request that was already running when the plugin was deactivated can write back a
        // cron array it read earlier; drop our events from any cron write once we are inactive.
        add_filter('pre_update_option_cron', [__CLASS__, 'drop_own_events_when_inactive'], PHP_INT_MAX);
        // Clear once more after every other deactivation listener has run.
        add_action('deactivated_plugin', [__CLASS__, 'clear_own_events_on_deactivated'], PHP_INT_MAX);
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\OAuth\Token_Store::class, 'cleanup_expired']);
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\Admin\Settings_Page::class, 'prune_activity_log']);
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\MCP\Undo_Store::class, 'cleanup_expired']);
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\MCP\Support\Durable::class, 'purge_expired']);
        // A newsletter scheduled through Royal MCP is paused when MailPoet's recipient count at send time is clearly above the confirmed one.
        add_filter('mailpoet_sending_queue_subscribers_to_process', [\Royal_MCP\Integrations\MailPoet::class, 'guard_scheduled_send'], 10, 3);
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\MCP\Protocol_Counter::class, 'cleanup_expired']);

        // sessions cleanup rides on the same daily cron action.
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\MCP\Session_Store::class, 'cleanup_expired']);

        // Stale OAuth client GC (rows created but never authorized) rides on the
        // same daily cron. Older-than-TTL clients with zero tokens are pruned.
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\OAuth\Token_Store::class, 'gc_stale_clients']);

        // Auto-expire pending-approval clients that the admin never acted on.
        // Default 48h TTL, filterable via royal_mcp_pending_client_ttl_hours.
        add_action('royal_mcp_token_cleanup', [\Royal_MCP\OAuth\Token_Store::class, 'gc_expired_pending_clients']);

        // A new password signs the user out of every AI client they connected.
        add_action('after_password_reset', [\Royal_MCP\OAuth\Token_Store::class, 'revoke_on_password_reset'], 10, 1);
        add_action('deleted_user', [\Royal_MCP\OAuth\Token_Store::class, 'revoke_on_user_removed'], 10, 1);
        add_action('remove_user_from_blog', [\Royal_MCP\OAuth\Token_Store::class, 'revoke_on_removed_from_blog'], 10, 2);
        add_action('wp_set_password', [\Royal_MCP\OAuth\Token_Store::class, 'revoke_on_password_set'], 10, 3);
        // Authorization-header canary queued by the admin notice; runs from WP-Cron, never in a page load.
        add_action(\Royal_MCP\Admin\Authorization_Header_Notice::CRON_HOOK, [\Royal_MCP\Admin\Authorization_Header_Notice::class, 'run_scheduled_probe']);

        // Changing or clearing the static client id in Settings ends that client's sign-ins.
        add_action('update_option_royal_mcp_settings', [\Royal_MCP\OAuth\Token_Store::class, 'on_settings_updated'], 10, 2);

        // Add plugin action links (Settings, Docs)
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_action_links']);

        // PHP fatal errors recorded for wp_get_php_errors (setting under Settings > Advanced).
        \Royal_MCP\Integrations\Php_Errors::register();

        // Elementor MCP module coexistence notice — render callback checks detection.
        \Royal_MCP\Integrations\Elementor_Coexistence::register_hooks();

        // Preview_Link redirect handler for rmcp_preview token URLs.
        \Royal_MCP\MCP\Support\Preview_Link::register();

        // The 503 page for visitors while maintenance mode is on.
        \Royal_MCP\Integrations\MaintenanceMode::register();

        // The public IndexNow key address the launch tools point search engines to.
        \Royal_MCP\Integrations\IndexNow_Key::register();

        // Other plugins' WordPress abilities the owner turned on, offered as tools.
        \Royal_MCP\Abilities\Plugin_Abilities::register();

        // Weekly per-protocol / per-client / per-method request rollups.
        // Passive observer on rest_pre_dispatch; wp_options storage keyed by
        // ISO year-week, no custom table. Data feeds the Protocol Insights
        // admin submenu below (and the Pro dashboard when Pro is active).
        \Royal_MCP\MCP\Protocol_Counter::register();

        // Protocol Insights admin submenu — renders the counter rollups as
        // per-week cards + version/client distributions + method frequency +
        // 12-week trend chart. Read-only, no JS, no external network calls.
        \Royal_MCP\Admin\Protocol_Insights::register();


        // Royal Plugins Chrome Pack: header/footer/submenu on Royal MCP admin screens only.
        require_once ROYAL_MCP_PLUGIN_DIR . 'includes/chrome/class-royal-mcp-chrome.php';
        require_once ROYAL_MCP_PLUGIN_DIR . 'includes/chrome/class-royal-mcp-whats-new.php';
        \Royal_MCP\Chrome\Royal_MCP_Chrome::get_instance();
        \Royal_MCP\Chrome\Whats_New::instance();

        // WordPress Abilities API registration (WP 6.9+). Categories hook fires before
        // abilities hook; registering an ability against a non-registered category throws.
        $rmcp_abilities_raw     = get_option( 'royal_mcp_abilities_registration_enabled', null );
        $rmcp_abilities_enabled = ( null === $rmcp_abilities_raw || '' === $rmcp_abilities_raw ) ? true : (bool) $rmcp_abilities_raw;
        // With Royal MCP switched off, nothing is registered for other servers either.
        $rmcp_settings_now = get_option( 'royal_mcp_settings', [] );
        $rmcp_enabled      = is_array( $rmcp_settings_now ) && ! empty( $rmcp_settings_now['enabled'] );
        if ( function_exists( 'wp_register_ability_category' ) && $rmcp_abilities_enabled && $rmcp_enabled ) {
            add_action( 'wp_abilities_api_categories_init', array( \Royal_MCP\Abilities\Categories::class, 'register' ) );
            add_action( 'wp_abilities_api_init', array( \Royal_MCP\Abilities\Registrar::class, 'register' ) );

            // MCP Adapter: own named server, explicit ability list. Hooked
            // unconditionally: plugins that bundle the adapter (e.g. inside an
            // SEO or commerce plugin) can load it after this point, and the
            // hook only fires when an adapter is present. register() checks
            // the adapter classes itself.
            add_action( 'mcp_adapter_init', array( \Royal_MCP\Abilities\MCP_Adapter_Server::class, 'register' ) );
        }
    }

    /**
     * Emit RFC 8288 Link header pointing at the three agent-readiness
     * discovery documents from every /mcp endpoint response. Signals to
     * scanners + agent runtimes where to find the MCP server card,
     * agent-skills index, and OAuth authorization-server metadata without
     * requiring them to guess the well-known paths.
     */
    public function add_agent_readiness_link_headers( $response, $server, $request ) {
        if ( ! $response instanceof \WP_REST_Response ) {
            return $response;
        }
        $route = $request->get_route();
        if ( ! is_string( $route ) ) {
            return $response;
        }
        // Only /mcp endpoint routes get the Link header — the well-known
        // documents themselves don't need to self-reference.
        $mcp_routes = [ '/royal-mcp/v1/mcp', '/royal-mcp/v1', '/royal-mcp/v1/messages' ];
        if ( ! in_array( $route, $mcp_routes, true ) ) {
            return $response;
        }

        // Primary paths match what the Cloudflare-AgentReadiness/1.0 scanner
        // actually probes; older spec-draft aliases are also served but not
        // advertised in Link so agent runtimes converge on one URL per resource.
        $home  = rtrim( (string) home_url(), '/' );
        $links = [
            '<' . $home . '/.well-known/mcp/server-cards.json>; rel="mcp-server-card"',
            '<' . $home . '/.well-known/skills/index.json>; rel="agent-skills"',
            '<' . $home . '/.well-known/ai-catalog.json>; rel="ai-catalog"',
            '<' . $home . '/.well-known/oauth-authorization-server' . ( '' !== Royal_MCP\OAuth\Server::namespace_issuer() ? Royal_MCP\OAuth\Server::namespace_issuer_path() : '' ) . '>; rel="oauth-authorization-server"',
        ];
        $response->header( 'Link', implode( ', ', $links ) );

        return $response;
    }

    /** Force no-store cache headers on every response in the royal-mcp namespace,
     * except the public /discovery/* sub-routes which are intentionally cacheable
     * (agent-readiness scanners and downstream agent runtimes poll these documents
     * at scale — clobbering their Cache-Control forces uncached origin fetches for
     * every request). */
    public function force_no_store_on_namespace( $response, $server, $request ) {
        if ( ! $response instanceof \WP_REST_Response ) {
            return $response;
        }
        $route = $request->get_route();
        // Routes match without regard to case, so the check does too.
        $route = is_string( $route ) ? strtolower( '/' . trim( $route, '/' ) ) : '';
        if ( 0 !== strpos( $route, '/royal-mcp/' ) ) {
            return $response;
        }
        // Public discovery documents keep their own caching.
        if ( 0 === strpos( $route, '/royal-mcp/v1/discovery/' ) || 0 === strpos( $route, '/royal-mcp/v1/.well-known/' ) || '/royal-mcp/v1/mcp/server-card' === $route ) {
            return $response;
        }
        $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
        $response->header( 'Pragma', 'no-cache' );
        return $response;
    }

    /** Re-force jsonrpc="2.0" pre-encode on responses in the royal-mcp namespace. */
    public function force_jsonrpc_version( $result, $server, $request ) {
        $route = $request->get_route();
        if ( ! is_string( $route ) || 0 !== strpos( $route, '/royal-mcp/' ) ) {
            return $result;
        }
        if ( is_array( $result ) && isset( $result['jsonrpc'] ) ) {
            $result['jsonrpc'] = '2.0';
        }
        return $result;
    }

    /**
     * Add action links to plugins page
     */
    public function add_action_links($links) {
        $plugin_links = [
            '<a href="' . esc_url( admin_url('admin.php?page=royal-mcp-connections') ) . '">' . esc_html__('Settings', 'royal-mcp') . '</a>',
            '<a href="https://royalplugins.com/support/royal-mcp/" target="_blank" rel="noopener noreferrer">' . esc_html__('Docs', 'royal-mcp') . '</a>',
        ];
        return array_merge($plugin_links, $links);
    }

    public function activate() {
        // Refuse activation if Pro is separately active; skip the refusal
        // when Pro is bootstrapping Free via its vendored copy (that path
        // sets ROYAL_MCP_LOADED_BY_PRO before requiring this file). Backs
        // up the top-level bail block above with a check that fires even
        // when a race lets Free's file finish loading before Pro's bootstrap
        // declared the class.
        if ( ! defined( 'ROYAL_MCP_LOADED_BY_PRO' ) ) {
            if ( ! function_exists( 'is_plugin_active' ) ) {
                include_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if ( is_plugin_active( 'royal-mcp-pro/royal-mcp-pro.php' ) ) {
                wp_die(
                    esc_html__( 'Royal MCP Pro is already active. It includes every Royal MCP feature — you don\'t need the free plugin alongside it. Deactivate Royal MCP Pro first if you want to use the free plugin instead.', 'royal-mcp' ),
                    esc_html__( 'Royal MCP already active as part of Royal MCP Pro', 'royal-mcp' ),
                    array( 'back_link' => true )
                );
            }
        }

        // Create necessary database tables and options
        $this->create_tables();

        // Create OAuth tables. Force-load fallback: autoloader may not have fired yet on activation.
        if ( class_exists( '\Royal_MCP\OAuth\Token_Store' ) ) {
            \Royal_MCP\OAuth\Token_Store::create_tables();
        } else {
            $token_store_file = ROYAL_MCP_PLUGIN_DIR . 'includes/OAuth/Token_Store.php';
            if ( file_exists( $token_store_file ) ) {
                require_once $token_store_file;
                \Royal_MCP\OAuth\Token_Store::create_tables();
            }
        }

        // Create sessions table. Same force-load fallback as Token_Store.
        if ( class_exists( '\Royal_MCP\MCP\Session_Store' ) ) {
            \Royal_MCP\MCP\Session_Store::create_tables();
        } else {
            $session_store_file = ROYAL_MCP_PLUGIN_DIR . 'includes/MCP/Session_Store.php';
            if ( file_exists( $session_store_file ) ) {
                require_once $session_store_file;
                \Royal_MCP\MCP\Session_Store::create_tables();
            }
        }

        // Set default options. API key: lowercase hex avoids O/0 I/l/1
        // transcription ambiguity. Only the SHA-256 hash goes into the option
        // — the raw plaintext is handed to the activating admin ONCE via a
        // short-lived reveal transient they can read on the settings page.
        $royal_mcp_activation_plaintext = bin2hex( random_bytes( 16 ) );
        // A new install starts switched on; every AI client still has to sign in.
        // add_option() leaves an existing site's saved choice as it is.
        $royal_mcp_key_created = add_option( 'royal_mcp_settings', [ // audit:autoload-ok -- read on every request (auth path, chrome, discovery, admin bar)
            'enabled'         => true,
            'api_key'         => '',
            'api_key_hash'    => hash( 'sha256', $royal_mcp_activation_plaintext ),
            'api_key_user_id' => (int) get_current_user_id(),
        ] );
        $royal_mcp_activation_uid = (int) get_current_user_id();
        // The first key is recorded like every later rotation; a re-activation keeps the stored key.
        if ( $royal_mcp_key_created && class_exists( '\\Royal_MCP\\Admin\\Settings_Page' ) ) {
            \Royal_MCP\Admin\Settings_Page::log_api_key_event( 'settings:api_key_created', 'activation', $royal_mcp_activation_uid );
        }
        if ( $royal_mcp_key_created && $royal_mcp_activation_uid > 0 ) {
            // One-time key reveal, removed when the settings page shows it.
            \Royal_MCP\MCP\Support\Key_Reveal::keep( $royal_mcp_activation_uid, $royal_mcp_activation_plaintext );
        }

        // Register OAuth + /mcp alias rewrite rules before flushing.
        $this->register_oauth_rewrites();

        // Flush rewrite rules
        flush_rewrite_rules();

        // Mark rewrite-version current so maybe_flush_rewrites() no-ops on
        // the first admin_init after activation.
        update_option( 'royal_mcp_rewrite_version', ROYAL_MCP_VERSION );

        // Schedule daily token cleanup.
        if ( ! wp_next_scheduled( 'royal_mcp_token_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'royal_mcp_token_cleanup' );
        }

        // Mark schema as current so the runtime migration check is a no-op for fresh installs.
        self::store_page_view_options();
        update_option('royal_mcp_db_version', ROYAL_MCP_VERSION);
    }

    /**
     * Runtime schema check — heals installs where db_version lags the plugin version.
     *
     * INVARIANT: db_version only advances when every required migration ran AND
     * required_tables_exist() confirms the tables physically exist.
     *
     * Retry-loop guard: when a CREATE TABLE fails (e.g. host-side schema
     * incompatibility), remember the failure and skip re-running for
     * DAY_IN_SECONDS. Without this the same failing DDL would fire on every
     * request, flooding error logs. Guard state is a single option that
     * gets cleared as soon as a run succeeds, so admins who fix the
     * underlying issue see recovery on their next request.
     */
    public function maybe_upgrade_db() {
        // Run the API-key migration first, self-gated on the data shape so it
        // no-ops after the first successful pass. Kept outside the version
        // guard because the hash-at-rest change applies to any install whose
        // settings still hold a plaintext key, not just first-load post-upgrade.
        $this->maybe_migrate_api_key_settings();
        $this->maybe_remove_provider_settings();

        if (get_option('royal_mcp_db_version') === ROYAL_MCP_VERSION) {
            // The tables are looked for twice a day, not on every request.
            $checked_ago = time() - (int) get_option('royal_mcp_tables_checked_at', 0);
            if ($checked_ago >= 0 && $checked_ago < 12 * HOUR_IN_SECONDS) {
                return;
            }
            if ($this->required_tables_exist()) {
                update_option('royal_mcp_tables_checked_at', time(), true);
                return;
            }
        }

        $last_failed = (int) get_option('royal_mcp_db_upgrade_last_failed_at', 0);
        if ($last_failed > 0 && (time() - $last_failed) < DAY_IN_SECONDS) {
            return;
        }

        // The Activity Log table too: on a multisite network only the site the plugin was
        // network-activated from ran the activation, so every other site gets its tables here.
        $this->create_tables();

        $token_store_ok = false;
        if (class_exists('\Royal_MCP\OAuth\Token_Store')) {
            \Royal_MCP\OAuth\Token_Store::create_tables();
            $token_store_ok = true;
        } else {
            $f = ROYAL_MCP_PLUGIN_DIR . 'includes/OAuth/Token_Store.php';
            if (file_exists($f)) {
                require_once $f;
                \Royal_MCP\OAuth\Token_Store::create_tables();
                $token_store_ok = true;
            }
        }

        $session_store_ok = false;
        if (class_exists('\Royal_MCP\MCP\Session_Store')) {
            \Royal_MCP\MCP\Session_Store::create_tables();
            $session_store_ok = true;
        } else {
            $f = ROYAL_MCP_PLUGIN_DIR . 'includes/MCP/Session_Store.php';
            if (file_exists($f)) {
                require_once $f;
                \Royal_MCP\MCP\Session_Store::create_tables();
                $session_store_ok = true;
            }
        }

        if ($token_store_ok && $session_store_ok && $this->required_tables_exist()) {
            self::store_page_view_options();
            update_option('royal_mcp_db_version', ROYAL_MCP_VERSION);
            delete_option('royal_mcp_db_upgrade_last_failed_at');
            // Invalidate the discovery-document transients so any card-shape
            // additions in this release (new endpoint URLs, new capability
            // flags, changes to which fields are populated) appear on the
            // very next scanner probe instead of waiting up to 5 minutes for
            // the transient to expire naturally.
            if ( class_exists( '\Royal_MCP\Discovery\Server_Card' ) ) {
                delete_transient( \Royal_MCP\Discovery\Server_Card::CACHE_KEY );
            }
            if ( class_exists( '\Royal_MCP\Discovery\Agent_Skills_Index' ) ) {
                delete_transient( \Royal_MCP\Discovery\Agent_Skills_Index::CACHE_KEY );
            }
        } else {
            update_option('royal_mcp_db_upgrade_last_failed_at', time());
        }
    }

    /**
     * Migrate legacy API-key settings to the hash-at-rest shape. Idempotent —
     * gated on the data condition so it becomes a cheap no-op once the
     * settings option already has api_key_hash + api_key_user_id populated.
     */
    private function maybe_migrate_api_key_settings() {
        $settings = get_option( 'royal_mcp_settings', [] );
        if ( ! is_array( $settings ) ) {
            return;
        }
        $dirty = false;
        if ( ! empty( $settings['api_key'] ) && empty( $settings['api_key_hash'] ) ) {
            $settings['api_key_hash'] = hash( 'sha256', (string) $settings['api_key'] );
            $settings['api_key']      = '';
            $dirty                    = true;
        }
        if ( ! empty( $settings['api_key_hash'] )
             && empty( $settings['api_key_user_id'] ) ) {
            $admins = get_users( [
                'role'    => 'administrator',
                'number'  => 1,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'fields'  => 'ID',
            ] );
            if ( ! empty( $admins ) ) {
                $settings['api_key_user_id'] = (int) $admins[0];
                $dirty                       = true;
            }
        }
        if ( $dirty ) {
            update_option( 'royal_mcp_settings', $settings );
        }
    }

    /**
     * Drop the AI provider and outbound server entries from settings,
     * API keys included; nothing reads them. Gated on the data, so it is
     * a no-op once they are gone.
     */
    private function maybe_remove_provider_settings() {
        $settings = get_option( 'royal_mcp_settings', [] );
        if ( ! is_array( $settings ) || ( ! array_key_exists( 'platforms', $settings ) && ! array_key_exists( 'mcp_servers', $settings ) ) ) {
            return;
        }
        unset( $settings['platforms'], $settings['mcp_servers'] );
        update_option( 'royal_mcp_settings', $settings );
    }

    /** Verify core OAuth + session tables physically exist; backstop for maybe_upgrade_db(). */
    private function required_tables_exist() {
        global $wpdb;
        $required = [
            $wpdb->prefix . 'royal_mcp_logs',
            $wpdb->prefix . 'royal_mcp_oauth_clients',
            $wpdb->prefix . 'royal_mcp_sessions',
        ];
        foreach ($required as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema probe, no caching layer involved.
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== $table) {
                return false;
            }
        }
        return true;
    }

    /** Daily cleanup of expired tokens, sessions, undo snapshots and stale clients. */
    public function ensure_cleanup_scheduled() {
        // A request that started before a deactivation must not schedule the event again.
        if ( ! wp_next_scheduled( 'royal_mcp_token_cleanup' ) && self::still_active() ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'royal_mcp_token_cleanup' );
        }
    }

    /** Events this plugin schedules. */
    const OWN_CRON_HOOKS = [ 'royal_mcp_token_cleanup', 'royal_mcp_auth_header_probe' ];

    /**
     * Whether the plugin (or Royal MCP Pro, which runs this code and needs the same events) is
     * still active, read straight from the database rather than the options cache, which a
     * long-running request may hold from before a deactivation. True while the plugin is being
     * activated and when the read fails, so events are never dropped on doubt.
     */
    public static function still_active() {
        $basename = defined( 'ROYAL_MCP_PLUGIN_BASENAME' ) ? ROYAL_MCP_PLUGIN_BASENAME : '';
        if ( '' === $basename || did_action( 'activate_' . $basename ) ) {
            return true;
        }
        $owners = array_unique( [ $basename, 'royal-mcp-pro/royal-mcp-pro.php' ] );
        global $wpdb;
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'active_plugins' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must bypass the options cache
        if ( null === $raw ) {
            return true;
        }
        $active = maybe_unserialize( $raw );
        if ( is_array( $active ) && array_intersect( $owners, $active ) ) {
            return true;
        }
        if ( is_multisite() ) {
            $net = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d LIMIT 1", 'active_sitewide_plugins', (int) get_current_network_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must bypass the options cache
            $net = maybe_unserialize( (string) $net );
            if ( is_array( $net ) && array_intersect( $owners, array_keys( $net ) ) ) {
                return true;
            }
        }
        return ! is_array( $active );
    }

    /**
     * pre_update_option_cron: remove this plugin's events from the cron array being saved when
     * the plugin is no longer active.
     *
     * @param mixed $value New cron array.
     * @return mixed
     */
    public static function drop_own_events_when_inactive( $value ) {
        if ( ! is_array( $value ) ) {
            return $value;
        }
        $has_own = false;
        foreach ( $value as $events ) {
            if ( is_array( $events ) && array_intersect( self::OWN_CRON_HOOKS, array_keys( $events ) ) ) {
                $has_own = true;
                break;
            }
        }
        if ( ! $has_own || self::still_active() ) {
            return $value;
        }
        foreach ( $value as $ts => $events ) {
            if ( ! is_array( $events ) ) {
                continue;
            }
            foreach ( self::OWN_CRON_HOOKS as $hook ) {
                unset( $events[ $hook ] );
            }
            if ( $events ) {
                $value[ $ts ] = $events;
            } else {
                unset( $value[ $ts ] );
            }
        }
        return $value;
    }

    /**
     * deactivated_plugin (last): clear this plugin's events again. WordPress saves the new
     * active-plugins list only after this action, so the check here is whether Royal MCP Pro,
     * which needs the same events, stays active.
     *
     * @param string $plugin Deactivated plugin basename.
     */
    public static function clear_own_events_on_deactivated( $plugin ) {
        if ( ! defined( 'ROYAL_MCP_PLUGIN_BASENAME' ) || ROYAL_MCP_PLUGIN_BASENAME !== $plugin ) {
            return;
        }
        $pro = 'royal-mcp-pro/royal-mcp-pro.php';
        if ( $pro !== $plugin && ( in_array( $pro, (array) get_option( 'active_plugins', [] ), true ) || ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', [] ) )[ $pro ] ) ) ) ) {
            return;
        }
        foreach ( self::OWN_CRON_HOOKS as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
    }

    public function deactivate( $network_wide = false ) {
        // Network-wide: every other site's stored rules lose this plugin's rules
        // too. Those sites' rule lists are edited in place, since the rewrite
        // object in memory belongs to the current site.
        if ( $network_wide && is_multisite() ) {
            $current = get_current_blog_id();
            foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
                if ( (int) $site_id === $current ) {
                    continue;
                }
                switch_to_blog( (int) $site_id );
                wp_clear_scheduled_hook( 'royal_mcp_token_cleanup' );
                wp_clear_scheduled_hook( 'royal_mcp_auth_header_probe' );
                $site_rules = get_option( 'rewrite_rules' );
                if ( is_array( $site_rules ) ) {
                    $kept = self::without_own_rewrite_rules( $site_rules );
                    if ( $kept !== $site_rules ) {
                        update_option( 'rewrite_rules', $kept );
                    }
                }
                delete_option( 'royal_mcp_rewrite_version' );
                restore_current_blog();
            }
        }

        // Clear scheduled events.
        wp_clear_scheduled_hook( 'royal_mcp_token_cleanup' );
        wp_clear_scheduled_hook( 'royal_mcp_auth_header_probe' );

        // Rebuild the stored rewrite rules without this plugin's OAuth and /mcp
        // rules, so pages at those addresses are served again once it is off.
        remove_action( 'init', [ $this, 'register_oauth_rewrites' ] );
        add_filter( 'rewrite_rules_array', [ __CLASS__, 'without_own_rewrite_rules' ], PHP_INT_MAX );
        flush_rewrite_rules();
        remove_filter( 'rewrite_rules_array', [ __CLASS__, 'without_own_rewrite_rules' ], PHP_INT_MAX );
        delete_option( 'royal_mcp_rewrite_version' );
    }

    /**
     * A rewrite rule list with this plugin's rules taken out: the ones that
     * route to its OAuth handler or to its REST namespace.
     *
     * @param array $rules Regex => query.
     * @return array
     */
    public static function without_own_rewrite_rules( $rules ) {
        if ( ! is_array( $rules ) ) {
            return $rules;
        }
        foreach ( $rules as $regex => $query ) {
            $query = (string) $query;
            if ( false !== strpos( $query, 'royal_mcp_oauth=' ) || false !== strpos( $query, 'rest_route=/royal-mcp/v1/' ) ) {
                unset( $rules[ $regex ] );
            }
        }
        return $rules;
    }

    private function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $table_name = $wpdb->prefix . 'royal_mcp_logs';

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            mcp_server varchar(255) NOT NULL,
            action varchar(100) NOT NULL,
            request_data longtext,
            response_data longtext,
            status varchar(50) NOT NULL,
            PRIMARY KEY  (id),
            KEY timestamp (timestamp),
            KEY mcp_server (mcp_server)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /* ------------------------------------------------------------------
     *  OAuth 2.1 rewrite rules & request handling
     * ----------------------------------------------------------------*/

    /**
     * OAuth endpoint URL slugs, filterable via royal_mcp_oauth_rewrite_paths.
     *
     * Shape: [ action => slug ]. Action matches the royal_mcp_oauth query var.
     * metadata() reads from the same source so discovery matches what's served.
     */
    public static function get_oauth_rewrite_paths() {
        return apply_filters( 'royal_mcp_oauth_rewrite_paths', [
            'authorize' => 'authorize',
            'token'     => 'token',
            'register'  => 'register',
            'revoke'    => 'revoke',
        ] );
    }

    /** Path of the namespace issuer: the REST prefix and Royal MCP's namespace. */
    public static function namespace_issuer_path() {
        return '/' . trim( (string) rest_get_url_prefix(), '/' ) . '/royal-mcp/v1';
    }

    /**
     * Store the options every page view reads, so WordPress loads them with its other
     * autoloaded options. An option that exists keeps its value.
     */
    private static function store_page_view_options() {
        add_option( 'royal_mcp_abilities_registration_enabled', '', '', true );
        add_option( 'royal_mcp_maintenance', '', '', true );
    }

    /**
     * Register rewrite rules for OAuth endpoints at domain root.
     */
    public function register_oauth_rewrites() {
        // RFC 9728 §3.1 path-suffixed PRM. Registered before the bare rule —
        // WordPress evaluates rewrite rules in registration order.
        // Any suffix is captured and validated against OAuth\Server::mcp_resource_paths()
        // so every MCP alias (/mcp, /wp-json/royal-mcp/v1, /wp-json/royal-mcp/v1/mcp)
        // gets a PRM whose `resource` equals that exact URL. Unknown suffixes 404
        // instead of silently serving the site-root document.
        add_rewrite_rule( '\.well-known/oauth-protected-resource/(.+?)/?$', 'index.php?royal_mcp_oauth=protected_resource_endpoint&royal_mcp_resource_path=$matches[1]', 'top' );
        add_rewrite_rule( '\.well-known/oauth-protected-resource/?$', 'index.php?royal_mcp_oauth=protected_resource', 'top' );
        // RFC 8414 path-inserted documents for the namespace issuer.
        $issuer_path = preg_quote( ltrim( self::namespace_issuer_path(), '/' ), '#' );
        add_rewrite_rule( '\.well-known/oauth-authorization-server/' . $issuer_path . '/?$', 'index.php?royal_mcp_oauth=metadata_scoped', 'top' );
        add_rewrite_rule( '\.well-known/openid-configuration/' . $issuer_path . '/?$', 'index.php?royal_mcp_oauth=metadata_oidc_scoped', 'top' );
        add_rewrite_rule( '\.well-known/oauth-authorization-server/mcp/?$', 'index.php?royal_mcp_oauth=metadata_mcp', 'top' );
        add_rewrite_rule( '\.well-known/oauth-authorization-server/?$', 'index.php?royal_mcp_oauth=metadata', 'top' );
        // OIDC Discovery alias of the AS document — the SDK's fallback when the
        // RFC 8414 path is intercepted by the host, and the only discoverable
        // location on subdirectory installs. See OAuth\Server::build_openid_configuration().
        add_rewrite_rule( '\.well-known/openid-configuration/?$', 'index.php?royal_mcp_oauth=metadata_oidc', 'top' );
        add_rewrite_rule( '\.well-known/jwks\.json$', 'index.php?royal_mcp_oauth=jwks', 'top' );
        foreach ( self::get_oauth_rewrite_paths() as $action => $slug ) {
            $slug = ltrim( trim( (string) $slug ), '/' );
            if ( $slug === '' ) continue;
            add_rewrite_rule( $slug . '/?$', 'index.php?royal_mcp_oauth=' . $action, 'top' );
        }
        // The sign-in page for clients that read the namespace issuer's document: the same
        // consent page, and the response names the issuer of the document that sent them.
        $authorize_slug = self::namespace_authorize_slug();
        if ( '' !== $authorize_slug ) {
            add_rewrite_rule( $authorize_slug . '/?$', 'index.php?royal_mcp_oauth=authorize&royal_mcp_issuer=namespace', 'top' );
        }

        // Root-path /mcp alias — served through WordPress's built-in REST
        // bootstrap by rewriting to rest_route. The Cloudflare WebMCP bridge
        // default target is /mcp on the origin with no customer-configurable
        // override, so the alias is required for zero-config browser-agent
        // access. Rewrite (not redirect) preserves POST method + JSON body +
        // Authorization header through the same PHP request.
        add_rewrite_rule( '^mcp/?$', 'index.php?rest_route=/royal-mcp/v1/mcp', 'top' );

        // Agent-readiness discovery documents. Root .well-known paths dispatched
        // through the corresponding REST route so response shape + Content-Type
        // stay under WP_REST_Response control. These are what Cloudflare's
        // Agent Readiness scanner, Vercel is-agentic, and Chrome Lighthouse
        // 13.3+ Agentic Browsing audit look for at stable paths.
        //
        // Multiple aliases per document — the Cloudflare-AgentReadiness/1.0
        // scanner checks specific paths ({.well-known/mcp/server-cards.json,
        // .well-known/mcp.json, .well-known/skills/index.json}); older spec
        // drafts and other scanners use variations. Serving all known paths
        // from one REST handler is scanner-agnostic and future-proof.
        // Server card aliases:
        add_rewrite_rule( '\.well-known/mcp/server-cards\.json$',      'index.php?rest_route=/royal-mcp/v1/discovery/server-card', 'top' );
        add_rewrite_rule( '\.well-known/mcp/server-card\.json$',       'index.php?rest_route=/royal-mcp/v1/discovery/server-card', 'top' );
        add_rewrite_rule( '\.well-known/mcp\.json$',                   'index.php?rest_route=/royal-mcp/v1/discovery/server-card', 'top' );
        // Skills index aliases:
        add_rewrite_rule( '\.well-known/skills/index\.json$',          'index.php?rest_route=/royal-mcp/v1/discovery/agent-skills', 'top' );
        add_rewrite_rule( '\.well-known/agent-skills/index\.json$',    'index.php?rest_route=/royal-mcp/v1/discovery/agent-skills', 'top' );
        add_rewrite_rule( '\.well-known/agent-skills/([a-z0-9-]+)/(SKILL\.md|workflows/[a-z0-9-]+\.md)$', 'index.php?rest_route=/royal-mcp/v1/discovery/agent-skills/$matches[1]/$matches[2]', 'top' );
        // SEP-2127 server card at <mcp-url>/server-card, and the AI Catalog that links to it.
        add_rewrite_rule( '^mcp/server-card/?$',                       'index.php?rest_route=/royal-mcp/v1/discovery/mcp-server-card', 'top' );
        add_rewrite_rule( '\.well-known/ai-catalog\.json$',             'index.php?rest_route=/royal-mcp/v1/discovery/ai-catalog', 'top' );
    }

    /**
     * The OAuth endpoints that only accept POST. /authorize is not one of
     * them: it has to answer GET.
     */
    const OAUTH_POST_ONLY_ACTIONS = [ 'register', 'token', 'revoke' ];

    /**
     * Take the POST-only OAuth endpoints (/register, /token, /revoke) out of
     * the rewrite rules for GET and HEAD requests, so whatever else the site
     * has at the same address — most often a membership plugin's /register
     * page — is served to visitors by WordPress as usual. When nothing else
     * is there, answer_405_for_oauth_post_paths() answers instead of a 404.
     *
     * MUST hook option_rewrite_rules, NOT rewrite_rules_array — the latter
     * feeds update_option() during a flush and would persist the removal,
     * leaving the endpoints unreachable for POST as well.
     */
    public static function strip_oauth_get_only_rules( $rules ) {
        if ( ! is_array( $rules ) ) {
            return $rules;
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] )
            ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
            : 'GET';
        if ( $method !== 'GET' && $method !== 'HEAD' ) {
            return $rules;
        }
        $paths = self::get_oauth_rewrite_paths();
        foreach ( self::OAUTH_POST_ONLY_ACTIONS as $action ) {
            $slug = isset( $paths[ $action ] ) ? ltrim( trim( (string) $paths[ $action ] ), '/' ) : '';
            if ( $slug === '' ) continue;
            $rule_key = $slug . '/?$';
            if ( isset( $rules[ $rule_key ] )
                && false !== strpos( (string) $rules[ $rule_key ], 'royal_mcp_oauth=' . $action ) ) {
                unset( $rules[ $rule_key ] );
            }
        }
        return $rules;
    }

    /** Path of the namespace issuer's sign-in page (the authorize path plus /royal-mcp), or ''. */
    public static function namespace_authorize_slug() {
        $paths = self::get_oauth_rewrite_paths();
        $slug  = isset( $paths['authorize'] ) ? trim( trim( (string) $paths['authorize'] ), '/' ) : '';
        return '' === $slug ? '' : $slug . '/royal-mcp';
    }

    /** Whether the stored rewrite rules route the namespace issuer's sign-in page. */
    public static function has_namespace_authorize_rule() {
        $slug = self::namespace_authorize_slug();
        if ( '' === $slug ) {
            return false;
        }
        $rules = get_option( 'rewrite_rules' );
        return is_array( $rules ) && isset( $rules[ $slug . '/?$' ] )
            && false !== strpos( (string) $rules[ $slug . '/?$' ], 'royal_mcp_issuer=namespace' );
    }

    /**
     * Whether the rewrite rules WordPress has stored route an OAuth endpoint.
     * Reads the stored rules as they are, without the per-request removal
     * strip_oauth_get_only_rules() applies for GET and HEAD.
     *
     * @param string $action Endpoint action, e.g. 'token' or 'revoke'.
     * @return bool
     */
    public static function has_oauth_rewrite_rule( $action ) {
        $paths = self::get_oauth_rewrite_paths();
        $slug  = isset( $paths[ $action ] ) ? ltrim( trim( (string) $paths[ $action ] ), '/' ) : '';
        if ( '' === $slug ) {
            return false;
        }
        $strip    = [ __CLASS__, 'strip_oauth_get_only_rules' ];
        $stripped = remove_filter( 'option_rewrite_rules', $strip );
        $rules    = get_option( 'rewrite_rules' );
        if ( $stripped ) {
            add_filter( 'option_rewrite_rules', $strip );
        }
        // The rule has to be this plugin's own, not another plugin's at the same address.
        return is_array( $rules )
            && isset( $rules[ $slug . '/?$' ] )
            && false !== strpos( (string) $rules[ $slug . '/?$' ], 'royal_mcp_oauth=' . $action );
    }

    /**
     * The published page or post at a POST-only OAuth endpoint's address when
     * the current request is a POST that is not the OAuth request that
     * endpoint takes: client registration is a JSON document, a token request
     * carries grant_type, a revocation carries token. Null otherwise.
     *
     * @param string $action Endpoint action.
     * @return WP_Post|null
     */
    private function content_posted_to_instead_of_oauth( $action ) {
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
        if ( 'POST' !== $method ) {
            return null;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- only the presence of OAuth fields is looked at.
        $content_type = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) ) : '';
        $oauth_shaped = ( 'register' === $action && false !== strpos( $content_type, 'application/json' ) )
            || ( 'token' === $action && isset( $_POST['grant_type'] ) )
            || ( 'revoke' === $action && isset( $_POST['token'] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( $oauth_shaped ) {
            return null;
        }
        $paths = self::get_oauth_rewrite_paths();
        $slug  = isset( $paths[ $action ] ) ? trim( trim( (string) $paths[ $action ] ), '/' ) : '';
        if ( '' === $slug ) {
            return null;
        }
        $content = get_page_by_path( $slug, OBJECT, array_values( get_post_types( [ 'public' => true ] ) ) );
        return ( $content instanceof WP_Post && 'publish' === $content->post_status ) ? $content : null;
    }

    /**
     * Answer 405 with an Allow header for a GET or HEAD to a POST-only OAuth
     * endpoint, but only when the request would otherwise be a 404. A page,
     * post or another plugin's route at the same address has already been
     * found by WordPress at this point and is left alone.
     */
    public function answer_405_for_oauth_post_paths() {
        if ( ! is_404() ) {
            return;
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] )
            ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
            : 'GET';
        if ( 'GET' !== $method && 'HEAD' !== $method ) {
            return;
        }
        global $wp;
        $request = isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';
        if ( '' === $request ) {
            return;
        }
        $paths = self::get_oauth_rewrite_paths();
        foreach ( self::OAUTH_POST_ONLY_ACTIONS as $action ) {
            $slug = isset( $paths[ $action ] ) ? trim( trim( (string) $paths[ $action ] ), '/' ) : '';
            if ( '' === $slug || $slug !== $request ) {
                continue;
            }
            // An endpoint the site does not route for POST either stays a 404.
            if ( ! self::has_oauth_rewrite_rule( $action ) ) {
                return;
            }
            $wp->query_vars['royal_mcp_oauth']    = 'method_not_allowed';
            $wp->query_vars['royal_mcp_endpoint'] = $action;
            $this->handle_oauth_request( $wp );
            return;
        }
    }

    /**
     * Enqueue the WebMCP bootstrap-shim JS on the frontend when:
     *   1. The Browser Agents (WebMCP) master toggle is ON
     *   2. The current visitor is logged in (nonces are only meaningful for
     *      authenticated users; anonymous visitors have no session to
     *      authorize against anyway)
     *
     * The shim monkey-patches window.fetch to inject an X-WP-Nonce header
     * onto /mcp calls, giving the Cloudflare WebMCP bridge (which never
     * sends a nonce itself) the auth material Royal MCP requires on the
     * cookie-auth path.
     */
    public function maybe_enqueue_webmcp_bootstrap() {
        $settings = get_option( 'royal_mcp_settings', [] );
        if ( empty( $settings['webmcp_enabled'] ) ) {
            return;
        }
        if ( ! is_user_logged_in() ) {
            return;
        }

        wp_enqueue_script(
            'royal-mcp-webmcp-bootstrap',
            ROYAL_MCP_PLUGIN_URL . 'assets/js/webmcp-bootstrap.js',
            [],
            ROYAL_MCP_VERSION,
            false // in head, not footer — must run before the CF bridge script
        );
        wp_localize_script(
            'royal-mcp-webmcp-bootstrap',
            'royalMcpWebMcp',
            [
                // 'wp_rest' action is load-bearing — WordPress's own REST
                // cookie-auth (rest_cookie_check_errors) validates X-WP-Nonce
                // against this specific action before dispatching to any
                // REST handler. Any other action name would fail WP's check
                // with rest_cookie_invalid_nonce before Royal MCP sees the
                // request.
                'nonce' => wp_create_nonce( 'wp_rest' ),
            ]
        );
    }

    /**
     * Re-register OAuth + /mcp alias rewrites and flush WordPress's cached
     * rewrite_rules option when the stored rewrite-version lags the plugin
     * version. Runs on init (priority 99) on any request, after every rule is
     * registered; once the stored version is current it only compares two strings.
     */
    public function maybe_flush_rewrites() {
        if ( get_option( 'royal_mcp_rewrite_version' ) === ROYAL_MCP_VERSION ) {
            $this->maybe_restore_namespace_authorize_rule();
            return;
        }
        // Recorded first so requests arriving during the flush do not flush again.
        update_option( 'royal_mcp_rewrite_version', ROYAL_MCP_VERSION );
        $this->register_oauth_rewrites();
        flush_rewrite_rules( false );
    }

    /** Option holding the sign-in rule restore state: restores in a row, last restore, next allowed try. */
    const RULE_RESTORE_OPTION = 'royal_mcp_rule_restore';

    /**
     * Put the namespace issuer's sign-in rule back when the stored rewrite
     * rules were rebuilt without it. The wait between tries doubles each time
     * the rule has to be put back again (one hour, two, four, up to a day) and
     * starts over once the rule is found in place after a wait has ended.
     */
    private function maybe_restore_namespace_authorize_rule() {
        if ( '' === (string) get_option( 'permalink_structure' ) || '' === self::namespace_authorize_slug() ) {
            return;
        }
        if ( self::has_namespace_authorize_rule() ) {
            self::settle_rule_restore_state();
            return;
        }
        $state = self::rule_restore_state();
        $now   = time();
        if ( $state['count'] > 0 && $now < $state['next'] ) {
            return;
        }
        $count = $state['count'] + 1;
        // Autoloaded, so checking for it on every request costs no query.
        update_option( self::RULE_RESTORE_OPTION, [ 'count' => $count, 'last' => $now, 'next' => $now + self::rule_restore_delay( $count ) ], true );
        $this->register_oauth_rewrites();
        flush_rewrite_rules( false );
    }

    /**
     * Seconds to wait after the given restore in a row: one hour doubled per restore, capped.
     *
     * @param int $count Restores in a row, from 1.
     * @return int
     */
    public static function rule_restore_delay( $count ) {
        $max   = max( HOUR_IN_SECONDS, (int) apply_filters( 'royal_mcp_rule_restore_max_delay', DAY_IN_SECONDS ) );
        $count = max( 1, min( 30, (int) $count ) );
        return (int) min( $max, HOUR_IN_SECONDS * ( 2 ** ( $count - 1 ) ) );
    }

    /**
     * The sign-in rule restore state.
     *
     * @return array{count: int, last: int, next: int}
     */
    public static function rule_restore_state() {
        $s = get_option( self::RULE_RESTORE_OPTION, [] );
        $s = is_array( $s ) ? $s : [];
        return [ 'count' => max( 0, (int) ( $s['count'] ?? 0 ) ), 'last' => (int) ( $s['last'] ?? 0 ), 'next' => (int) ( $s['next'] ?? 0 ) ];
    }

    /** Clear the restore state once the rule is in place after the current wait has ended. */
    public static function settle_rule_restore_state() {
        $all = wp_load_alloptions();
        if ( ! isset( $all[ self::RULE_RESTORE_OPTION ] ) ) {
            return false;
        }
        $s = self::rule_restore_state();
        if ( $s['count'] > 0 && time() >= $s['next'] && self::has_namespace_authorize_rule() ) {
            delete_option( self::RULE_RESTORE_OPTION );
            return true;
        }
        return false;
    }

    /**
     * Send an authorization request that arrived at the namespace address on to the
     * sign-in page, with the request's own parameters and the namespace issuer's mark.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function redirect_namespaced_authorize( $request ) {
        $target = Royal_MCP\OAuth\Server::marked_authorize_url();
        $keep   = [];
        foreach ( (array) $request->get_query_params() as $name => $value ) {
            if ( ! is_string( $name ) || ! is_string( $value ) || in_array( $name, [ 'rest_route', 'royal_mcp_oauth', Royal_MCP\OAuth\Server::ISSUER_MARK_ARG ], true ) ) {
                continue;
            }
            $keep[ rawurlencode( $name ) ] = rawurlencode( $value );
        }
        $response = new WP_REST_Response( null, 302 );
        $response->header( 'Location', add_query_arg( $keep, $target ) );
        $response->header( 'Cache-Control', 'no-store' );
        $response->header( 'X-Frame-Options', 'DENY' );
        return $response;
    }

    /**
     * Register the query variable used by OAuth rewrite rules.
     */
    public function register_oauth_query_vars( $vars ) {
        $vars[] = 'royal_mcp_oauth';
        $vars[] = 'royal_mcp_endpoint';
        $vars[] = 'royal_mcp_resource_path';
        return $vars;
    }

    /**
     * Answer the discovery documents that exist only for Royal MCP: the
     * namespace issuer's RFC 8414 and OpenID documents, and the path-suffixed
     * protected-resource document of each MCP endpoint. The site-root
     * documents are left to the rewrite rules.
     *
     * @param bool $parse Whether WordPress should parse the request.
     * @param WP   $wp    Current WordPress environment.
     * @return bool
     */
    public function answer_own_discovery_documents( $parse, $wp ) {
        if ( ! $parse || ! $wp instanceof WP ) {
            return $parse;
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        if ( 'GET' !== $method && 'HEAD' !== $method ) {
            return $parse;
        }
        $path = isset( $_SERVER['REQUEST_URI'] )
            ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against fixed paths only
            : '';
        $path      = '/' . trim( $path, '/' );
        $home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
        if ( '' !== $home_path && 0 === strpos( $path . '/', $home_path . '/' ) ) {
            $path = '/' . trim( substr( $path, strlen( $home_path ) ), '/' );
        }

        // The same documents under the REST API (?rest_route= and the REST prefix) are
        // answered here too, before the REST API and every plugin's routes load.
        $rest_route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public discovery document, compared against fixed routes only
            ? (string) wp_unslash( $_GET['rest_route'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- compared against fixed routes only
            : '';
        $rest_prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
        if ( '' === $rest_route && 0 === strpos( $path . '/', $rest_prefix ) ) {
            $rest_route = substr( $path, strlen( $rest_prefix ) - 1 );
        }
        if ( '' !== $rest_route ) {
            $rest_route = '/' . trim( $rest_route, '/' );
            $own        = '/royal-mcp/v1/.well-known/';
            $doc        = 0 === stripos( $rest_route, $own ) ? substr( $rest_route, strlen( $own ) ) : '';
            $rest_action = '';
            $resource    = '';
            if ( 0 === strcasecmp( $doc, 'oauth-authorization-server' ) ) {
                $rest_action = 'metadata_scoped';
            } elseif ( 0 === strcasecmp( $doc, 'openid-configuration' ) ) {
                $rest_action = 'metadata_oidc_scoped';
            } elseif ( 0 === stripos( $doc, 'oauth-protected-resource/' ) ) {
                $resource = substr( $doc, strlen( 'oauth-protected-resource/' ) );
                // A resource that is not one of Royal MCP's endpoints is left to the REST API's own answer.
                $rest_action = null !== Royal_MCP\OAuth\Server::resolve_resource_path( $resource ) ? 'protected_resource_endpoint' : '';
            }
            if ( '' !== $rest_action ) {
                $wp->query_vars['royal_mcp_oauth'] = $rest_action;
                if ( '' !== $resource ) {
                    $wp->query_vars['royal_mcp_resource_path'] = $resource;
                }
                $this->handle_oauth_request( $wp );
            }
            return $parse;
        }

        if ( 0 !== strpos( $path, '/.well-known/' ) || '' === Royal_MCP\OAuth\Server::namespace_issuer() ) {
            return $parse;
        }

        $issuer_path = Royal_MCP\OAuth\Server::namespace_issuer_path();
        $prm         = '/.well-known/oauth-protected-resource/';
        $action      = '';
        if ( '/.well-known/oauth-authorization-server' . $issuer_path === $path ) {
            $action = 'metadata_scoped';
        } elseif ( '/.well-known/openid-configuration' . $issuer_path === $path ) {
            $action = 'metadata_oidc_scoped';
        } elseif ( 0 === strpos( $path, $prm )
            && null !== Royal_MCP\OAuth\Server::resolve_resource_path( substr( $path, strlen( $prm ) ) ) ) {
            $action = 'protected_resource_endpoint';
        }
        if ( '' === $action ) {
            return $parse;
        }
        $wp->query_vars['royal_mcp_oauth'] = $action;
        $this->handle_oauth_request( $wp );
        return $parse;
    }

    /**
     * Intercept requests that match OAuth rewrite rules and dispatch to OAuth\Server.
     */
    public function handle_oauth_request( $wp ) {
        if ( empty( $wp->query_vars['royal_mcp_oauth'] ) ) {
            return;
        }

        $action = sanitize_text_field( $wp->query_vars['royal_mcp_oauth'] );

        // A protected-resource document for a path that is not ours belongs to
        // another plugin (or nobody): leave the address to it and to WordPress.
        if ( 'protected_resource_endpoint' === $action
            && null === Royal_MCP\OAuth\Server::resolve_resource_path( Royal_MCP\OAuth\Server::request_uri_resource_suffix() )
            && null === Royal_MCP\OAuth\Server::resolve_resource_path( (string) ( $wp->query_vars['royal_mcp_resource_path'] ?? '' ) ) ) {
            unset( $wp->query_vars['royal_mcp_oauth'], $wp->query_vars['royal_mcp_resource_path'] );
            return;
        }

        // Another plugin's sign-in uses the bare site-root discovery documents and has its own
        // rule for this one: leave it to that plugin. Royal MCP's clients find its sign-in at its
        // own namespaced addresses (not in root issuer mode, where they need the root documents).
        if ( in_array( $action, [ 'metadata', 'metadata_oidc', 'protected_resource' ], true )
            && '' !== Royal_MCP\OAuth\Server::namespace_issuer()
            && class_exists( '\\Royal_MCP\\Integrations\\Coexistence_Check' )
            && '' !== Royal_MCP\Integrations\Coexistence_Check::root_documents_owner( false )
            && Royal_MCP\Integrations\Coexistence_Check::hand_root_document_to_owner( $wp ) ) {
            return;
        }

        // A form on a page published at one of these addresses posts back to
        // the same address. A POST that is not shaped like the OAuth request
        // the endpoint takes, when the site has content at that address, is
        // handed back to WordPress as that content.
        if ( in_array( $action, self::OAUTH_POST_ONLY_ACTIONS, true ) ) {
            $content = $this->content_posted_to_instead_of_oauth( $action );
            if ( $content instanceof WP_Post ) {
                $wp->query_vars = 'page' === $content->post_type
                    ? [ 'page_id' => (int) $content->ID ]
                    : [ 'p' => (int) $content->ID, 'post_type' => $content->post_type ];
                return;
            }
        }

        // Only handle OAuth if plugin is enabled (allow metadata always for discovery).
        if ( ! in_array( $action, [ 'metadata', 'metadata_mcp', 'metadata_oidc', 'metadata_scoped', 'metadata_oidc_scoped', 'jwks' ], true ) ) {
            $settings = get_option( 'royal_mcp_settings', [] );
            if ( empty( $settings['enabled'] ) ) {
                status_header( 503 );
                header( 'Content-Type: application/json' );
                echo wp_json_encode( [ 'error' => 'server_error', 'error_description' => 'AI access to this site is paused by its owner (Royal MCP, Safety). Nothing was done.' ] );
                exit;
            }
        }

        // Short-circuit self-check probes to avoid synthetic OAuth log entries.
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        if ( 'Royal MCP Self-Check' === $ua && in_array( $action, [ 'register', 'authorize', 'token' ], true ) ) {
            status_header( 204 );
            header( 'Cache-Control: no-store, no-cache, must-revalidate, private' );
            exit;
        }

        // Set by the namespace sign-in page's own rule, or by the exact mark the
        // namespace document puts on the shared sign-in address.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- compared with one fixed value, never stored or printed
        $issuer_arg = 'authorize' === $action && isset( $_GET[ Royal_MCP\OAuth\Server::ISSUER_MARK_ARG ] ) ? $_GET[ Royal_MCP\OAuth\Server::ISSUER_MARK_ARG ] : '';
        Royal_MCP\OAuth\Server::set_issuer_mark(
            false !== strpos( (string) $wp->matched_query, 'royal_mcp_issuer=namespace' ) || 'namespace' === $issuer_arg
        );
        $oauth_server = new Royal_MCP\OAuth\Server();
        $oauth_server->dispatch( $action, (array) $wp->query_vars );
        // dispatch() calls exit, but just in case:
        exit;
    }

    /**
     * An Authorization: Basic header at the namespace token and revocation endpoints carries an
     * OAuth client's id and secret, which the OAuth handler checks. The registration endpoint
     * takes no credentials at all. WordPress does not try the header as a user name and
     * application password on these three routes.
     *
     * @param bool $is_api_request Whether WordPress may check application passwords.
     * @return bool
     */
    public function leave_client_credentials_to_oauth( $is_api_request ) {
        $route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) && is_string( $GLOBALS['wp']->query_vars['rest_route'] ) ? $GLOBALS['wp']->query_vars['rest_route'] : '';
        return 1 === preg_match( '#^/royal-mcp/v1/oauth/(token|revoke|register)/?$#i', $route ) ? false : $is_api_request;
    }

    /**
     * Hand a malformed JSON body on the namespace OAuth routes to the OAuth
     * handler, which reads the raw body and replies with an OAuth error.
     *
     * @param mixed            $response Result so far (an error when the body failed to parse).
     * @param array            $handler  Route handler.
     * @param \WP_REST_Request $request  Request.
     * @return mixed
     */
    public function let_oauth_answer_invalid_json( $response, $handler, $request ) {
        if ( is_wp_error( $response ) && 'rest_invalid_json' === $response->get_error_code()
            && $request instanceof \WP_REST_Request
            && 1 === preg_match( '#^/royal-mcp/v1/oauth/(token|register|revoke)$#', (string) $request->get_route() ) ) {
            return null;
        }
        return $response;
    }

    /**
     * The namespace token, registration and revocation endpoints. The OAuth
     * handler writes its own response and ends the request.
     *
     * @param \WP_REST_Request $request Request.
     */
    public function handle_namespaced_oauth( $request ) {
        $action   = (string) $request->get_param( 'oauth_action' );
        $settings = get_option( 'royal_mcp_settings', [] );
        if ( empty( $settings['enabled'] ) ) {
            return new \WP_REST_Response( [ 'error' => 'server_error', 'error_description' => 'AI access to this site is paused by its owner (Royal MCP, Safety). Nothing was done.' ], 503 );
        }
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        if ( 'Royal MCP Self-Check' === $ua && in_array( $action, [ 'register', 'token' ], true ) ) {
            return new \WP_REST_Response( null, 204 );
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        if ( 'GET' === $method ) {
            $action = 'method_not_allowed';
        }
        Royal_MCP\OAuth\Server::$via_namespace = true;
        ( new Royal_MCP\OAuth\Server() )->dispatch( $action, [] );
        exit;
    }

    public function init() {
        // Endpoint tool-profile filter — trims tools/list by ?tools=<profile>.
        Royal_MCP\MCP\Tool_Profiles::register();

        // Pending clients admin bar count also renders on the front-end when
        // an admin is logged in and browsing the site, so instantiate outside
        // the is_admin() branch. The class's admin_menu / admin_post hooks
        // only fire in the admin context regardless.
        new Royal_MCP\Admin\Pending_Clients_Page();

        // Site Health tests. Registered outside the admin branch too: the
        // weekly Site Health check runs from cron and calls them directly.
        new Royal_MCP\Admin\Site_Health_Tests();

        // The sign-in path report depends on the rewrite rules: forget it when they change.
        foreach ( [ 'update_option_rewrite_rules', 'add_option_rewrite_rules', 'delete_option_rewrite_rules' ] as $rmcp_hook ) {
            add_action( $rmcp_hook, [ \Royal_MCP\Integrations\Coexistence_Check::class, 'clear' ] );
        }

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            \WP_CLI::add_command( 'royal-mcp', 'Royal_MCP\CLI\Commands' );
        }

        // Initialize components
        if (is_admin()) {
            new Royal_MCP\Admin\Settings_Page();
            new Royal_MCP\Admin\Connected_Clients_Page();
            new Royal_MCP\Admin\Changes_Page();
            new Royal_MCP\Admin\Pro_Notice();
            new Royal_MCP\Admin\Well_Known_Notice();
            new Royal_MCP\Admin\Pause_Access();
            new Royal_MCP\Admin\Authorization_Header_Notice();
            new Royal_MCP\Admin\Legacy_Key_Header_Notice();
            new Royal_MCP\Admin\Help_Page();
            \Royal_MCP\Admin\Dashboard_Page::register();
            \Royal_MCP\Admin\Other_Notices::register();
            \Royal_MCP\Admin\Connection_Doctor::register();
            \Royal_MCP\MCP\Support\Agent_Readiness::register();
            \Royal_MCP\MCP\Support\Site_Suggestions::register();
            \Royal_MCP\Admin\Skills_Page::register();
            \Royal_MCP\Admin\Menu_Layout::register();
            \Royal_MCP\Admin\Context_Page::register();
            \Royal_MCP\Admin\Plugin_Abilities_Page::register();
        }
    }

    public function register_mcp_endpoint() {
        // The server class is created when one of its routes runs or the tool list is built,
        // not on every REST request of the site.
        $server = static function () {
            static $instance = null;
            if ( null === $instance ) {
                $instance = new Royal_MCP\MCP\Server();
            }
            return $instance;
        };
        $route = static function ( $method ) use ( $server ) {
            return static function ( $request ) use ( $server, $method ) {
                return $server()->$method( $request );
            };
        };
        // The server adds its own, later callbacks to these filters when it is created.
        add_filter(
            'royal_mcp_tools',
            static function ( $tools ) use ( $server ) {
                $server();
                return $tools;
            },
            PHP_INT_MAX - 2
        );
        foreach ( [ 'rest_allowed_cors_headers', 'rest_exposed_cors_headers' ] as $cors_filter ) {
            add_filter(
                $cors_filter,
                static function ( $headers, $request = null ) use ( $server ) {
                    // Older WordPress passes no request here; the route is then read from the query.
                    $route_now = $request instanceof WP_REST_Request
                        ? (string) $request->get_route()
                        : (string) ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? $GLOBALS['wp']->query_vars['rest_route'] : '' );
                    if ( 0 === strpos( strtolower( $route_now ), '/royal-mcp/v1' ) ) {
                        $server();
                    }
                    return $headers;
                },
                9,
                2
            );
        }

        // Streamable HTTP endpoint. Auth enforced in Server::validate_auth() on every request.
        // @security-ignore WP-AUTH-001 — verified: auth on all code paths in Server.php
        register_rest_route('royal-mcp/v1', '/mcp', [
            'methods' => ['GET', 'POST', 'DELETE', 'OPTIONS'],
            'callback' => $route( 'handle_mcp' ),
            'permission_callback' => '__return_true', // @security-ignore — auth in validate_auth()
        ]);

        // Namespace-root alias — some clients POST to /wp-json/royal-mcp/v1.
        // @security-ignore WP-AUTH-001 — same handler as above
        register_rest_route('royal-mcp', '/v1', [
            'methods' => ['GET', 'POST', 'DELETE', 'OPTIONS'],
            'callback' => $route( 'handle_mcp' ),
            'permission_callback' => '__return_true', // @security-ignore — auth in validate_auth()
        ]);

        // LEGACY: SSE endpoint (deprecated, returns redirect info)
        // @security-ignore WP-AUTH-001 — deprecated, returns error message only
        register_rest_route('royal-mcp/v1', '/sse', [
            'methods' => 'GET',
            'callback' => $route( 'handle_sse' ),
            'permission_callback' => '__return_true', // @security-ignore — deprecated endpoint
        ]);

        // LEGACY: Messages endpoint (forwards to new handler with full auth)
        // @security-ignore WP-AUTH-001 — forwards to handle_mcp() which has validate_auth()
        register_rest_route('royal-mcp/v1', '/messages', [
            'methods' => 'POST',
            'callback' => $route( 'handle_message' ),
            'permission_callback' => '__return_true', // @security-ignore — auth in validate_auth()
        ]);

        // Agent-readiness discovery documents. Public — served at root
        // .well-known paths via rewrite rules (see register_oauth_rewrites),
        // dispatched through REST for a stable Content-Type + WP_REST_Response
        // response shape. No auth required: categories + counts only, no
        // tool names or schemas leak.
        register_rest_route('royal-mcp/v1', '/discovery/server-card', [
            'methods' => 'GET',
            'callback' => [ \Royal_MCP\Discovery\Server_Card::class, 'handle_request' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);
        register_rest_route('royal-mcp/v1', '/discovery/agent-skills', [
            'methods' => 'GET',
            'callback' => [ \Royal_MCP\Discovery\Agent_Skills_Index::class, 'handle_request' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);
        register_rest_route('royal-mcp/v1', '/discovery/agent-skills/(?P<skill>[a-z0-9-]+)/(?P<file>SKILL\.md|workflows/[a-z0-9-]+\.md)', [
            'methods' => 'GET',
            'callback' => [ \Royal_MCP\Discovery\Agent_Skills_Index::class, 'handle_file_request' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — openly published skill text
        ]);
        // SEP-2127 server card (identity + endpoint only), at the discovery
        // address and at <REST MCP endpoint>/server-card.
        foreach ( [ '/discovery/mcp-server-card', '/mcp/server-card' ] as $royal_mcp_card_route ) {
            register_rest_route('royal-mcp/v1', $royal_mcp_card_route, [
                'methods' => 'GET',
                'callback' => [ \Royal_MCP\Discovery\Server_Card::class, 'handle_card_request' ],
                'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
            ]);
        }
        register_rest_route('royal-mcp/v1', '/discovery/ai-catalog', [
            'methods' => 'GET',
            'callback' => [ \Royal_MCP\Discovery\Ai_Catalog::class, 'handle_request' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);

        // OAuth discovery endpoints dual-served under /wp-json/royal-mcp/v1/
        // as a fallback for managed hosts (SiteGround, WP Engine, some cPanel)
        // whose edge layer reserves the root /.well-known/* path prefix before
        // the request reaches PHP. Both paths return the identical payload
        // built by OAuth\Server, so a client that finds either one succeeds
        // without host cooperation.
        register_rest_route('royal-mcp/v1', '/.well-known/oauth-authorization-server', [
            'methods'             => 'GET',
            'callback'            => function () {
                return new \WP_REST_Response(
                    \Royal_MCP\OAuth\Server::build_authorization_server_metadata( true ),
                    200,
                    [ 'Cache-Control' => 'public, max-age=3600' ]
                );
            },
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);
        register_rest_route('royal-mcp/v1', '/.well-known/openid-configuration', [
            'methods'             => 'GET',
            'callback'            => function () {
                return new \WP_REST_Response(
                    \Royal_MCP\OAuth\Server::build_openid_configuration( true ),
                    200,
                    [ 'Cache-Control' => 'public, max-age=3600' ]
                );
            },
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);
        register_rest_route('royal-mcp/v1', '/.well-known/jwks.json', [
            'methods'             => 'GET',
            'callback'            => function () {
                return new \WP_REST_Response( [ 'keys' => [] ], 200, [ 'Cache-Control' => 'public, max-age=3600' ] );
            },
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);
        // Token, registration and revocation for the namespace issuer. Same
        // handlers as the site-root addresses, which keep answering.
        register_rest_route('royal-mcp/v1', '/oauth/(?P<oauth_action>token|register|revoke)', [
            'methods'             => [ 'GET', 'POST' ],
            'callback'            => [ $this, 'handle_namespaced_oauth' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — OAuth endpoints authenticate the client in the handler
        ]);
        // The namespace issuer's sign-in address for sites that do not route its own page:
        // it sends the browser to the sign-in page, which needs the browser's WordPress session.
        register_rest_route('royal-mcp/v1', '/oauth/authorize', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'redirect_namespaced_authorize' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — only redirects to this site's own sign-in page, which authenticates the user
        ]);
        register_rest_route('royal-mcp/v1', '/.well-known/oauth-protected-resource', [
            'methods'             => 'GET',
            'callback'            => function () {
                return new \WP_REST_Response(
                    \Royal_MCP\OAuth\Server::build_protected_resource_metadata(),
                    200,
                    [ 'Cache-Control' => 'public, max-age=3600' ]
                );
            },
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);

        // RFC 9728 §3.1 path-suffixed PRM served via the wp-json fallback.
        // Full URL: /wp-json/royal-mcp/v1/.well-known/oauth-protected-resource/wp-json/royal-mcp/v1/mcp
        // Returns the same PRM as the root path-suffixed handler with
        // resource=<canonical /wp-json/royal-mcp/v1/mcp URL>. Managed-host
        // coverage for strict RFC 8707 clients that can't reach the root
        // well-known prefix.
        register_rest_route('royal-mcp/v1', '/.well-known/oauth-protected-resource/(?P<resource_path>.+)', [
            'methods'             => 'GET',
            'callback'            => function ( $request ) {
                $rel = \Royal_MCP\OAuth\Server::resolve_resource_path( (string) $request['resource_path'] );
                if ( null === $rel ) {
                    return new \WP_REST_Response(
                        [ 'error' => 'not_found', 'error_description' => 'No protected resource metadata for that resource.' ],
                        404
                    );
                }
                return new \WP_REST_Response(
                    \Royal_MCP\OAuth\Server::build_protected_resource_metadata_for_endpoint(
                        \Royal_MCP\OAuth\Server::canonical_resource_url( $rel )
                    ),
                    200,
                    [ 'Cache-Control' => 'public, max-age=3600' ]
                );
            },
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — intentionally public discovery document
        ]);

        // Internal diagnostic route used by Authorization_Header_Notice to detect
        // when the web server strips the Authorization header before WordPress
        // sees it. Nonce-gated at the callback level (probe_id must match a
        // freshly-set single-use transient) so a bare request without the
        // matching probe_id returns 404 — no header-state leaks to unauthenticated
        // scanners.
        register_rest_route('royal-mcp/v1', '/diagnostics/header-echo', [
            'methods'             => 'POST',
            'callback'            => [ \Royal_MCP\Admin\Authorization_Header_Notice::class, 'handle_echo_request' ],
            'permission_callback' => '__return_true', // @security-ignore WP-AUTH-001 — nonce-gated at callback via probe_id transient consume
        ]);
    }
}

// Initialize the plugin
function royal_mcp_init() {
    return Royal_MCP_Plugin::get_instance();
}

// Start the plugin
royal_mcp_init();

endif; // ! class_exists( 'Royal_MCP_Plugin', false )
