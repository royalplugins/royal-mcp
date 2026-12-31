<?php
namespace Royal_MCP\OAuth;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * OAuth 2.1 Authorization Server for MCP.
 *
 * Implements the OAuth 2.1 authorization code flow with PKCE
 * per the MCP specification.
 *
 * Endpoints (served at domain root via rewrite rules):
 *  - GET  /.well-known/oauth-authorization-server  → metadata()
 *  - POST /register                                → register()
 *  - GET  /authorize                               → authorize_get()
 *  - POST /authorize                               → authorize_post()
 *  - POST /token                                   → token()
 */
class Server {

    /**
     * The current OAuth action being handled (metadata|authorize|token|register|protected_resource).
     * Set by dispatch() so error logging knows which endpoint fired.
     */
    private $current_action = 'unknown';

    /**
     * Query vars captured from the rewrite match, handed in by dispatch().
     * get_query_var() is NOT usable here: handle_oauth_request() runs on
     * parse_request, before WP_Query populates the global query vars.
     */
    private $query_vars = [];

    /** Client of the authorize request being answered, for the response's iss. */
    private $authorize_client_id = '';

    /** True while serving the namespace issuer's sign-in page (see set_issuer_mark()). */
    private static $issuer_mark = false;

    /**
     * Record that this request came to the namespace issuer's sign-in page, the
     * authorization address only the namespace document advertises.
     */
    public static function set_issuer_mark( $on ) {
        self::$issuer_mark = (bool) $on && '' !== self::namespace_issuer();
    }

    /** Query argument that marks the shared sign-in address as reached from the namespace issuer's document. */
    const ISSUER_MARK_ARG = 'royal_mcp_issuer';

    /** The sign-in page address for this request, kept through login and the consent form. */
    private static function authorize_page_url() {
        if ( ! class_exists( '\\Royal_MCP_Plugin' ) ) {
            return home_url( '/authorize' );
        }
        $paths = \Royal_MCP_Plugin::get_oauth_rewrite_paths();
        $slug  = isset( $paths['authorize'] ) ? trim( trim( (string) $paths['authorize'] ), '/' ) : '';
        $slug  = '' === $slug ? 'authorize' : $slug;
        if ( ! self::$issuer_mark ) {
            return home_url( '/' . $slug );
        }
        // The namespace issuer's own address when the site routes it, the shared one carrying the mark when not.
        return \Royal_MCP_Plugin::has_namespace_authorize_rule()
            ? home_url( '/' . \Royal_MCP_Plugin::namespace_authorize_slug() )
            : self::marked_authorize_url();
    }

    /**
     * The shared sign-in page without the issuer's mark, as the Connection Doctor requests it:
     * the routed address when the site stores its rule, else the query-variable address.
     *
     * @return string
     */
    public static function probe_authorize_url() {
        $paths = class_exists( '\\Royal_MCP_Plugin' ) ? \Royal_MCP_Plugin::get_oauth_rewrite_paths() : [];
        $slug  = isset( $paths['authorize'] ) ? trim( trim( (string) $paths['authorize'] ), '/' ) : '';
        $slug  = '' === $slug ? 'authorize' : $slug;
        return class_exists( '\\Royal_MCP_Plugin' ) && ! \Royal_MCP_Plugin::has_oauth_rewrite_rule( 'authorize' )
            ? add_query_arg( 'royal_mcp_oauth', 'authorize', home_url( '/' ) )
            : home_url( '/' . $slug );
    }

    /**
     * The shared sign-in page carrying the namespace issuer's mark. Used while the
     * namespace issuer's own page is not routed; when the shared page's rule is not
     * stored either, the page is reached by its query variable, which needs no rule.
     *
     * @return string
     */
    public static function marked_authorize_url() {
        $paths = class_exists( '\\Royal_MCP_Plugin' ) ? \Royal_MCP_Plugin::get_oauth_rewrite_paths() : [];
        $slug  = isset( $paths['authorize'] ) ? trim( trim( (string) $paths['authorize'] ), '/' ) : '';
        $slug  = '' === $slug ? 'authorize' : $slug;
        $base  = class_exists( '\\Royal_MCP_Plugin' ) && ! \Royal_MCP_Plugin::has_oauth_rewrite_rule( 'authorize' )
            ? add_query_arg( 'royal_mcp_oauth', 'authorize', home_url( '/' ) )
            : home_url( '/' . $slug );
        return add_query_arg( self::ISSUER_MARK_ARG, 'namespace', $base );
    }

    /** True while a request arrived at the namespace endpoints (/wp-json/royal-mcp/v1/oauth/*). */
    public static $via_namespace = false;

    /**
     * Dispatch an OAuth request based on the query var value.
     *
     * @param string $action The royal_mcp_oauth query var (metadata|authorize|token|register).
     */
    public function dispatch( $action, array $query_vars = [] ) {
        $this->current_action = $action;
        $this->query_vars     = $query_vars;
        $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';

        // Set CORS headers for token and register endpoints (may be called cross-origin).
        if ( in_array( $action, [ 'token', 'revoke', 'register', 'metadata', 'metadata_mcp', 'metadata_oidc', 'metadata_scoped', 'metadata_oidc_scoped', 'jwks', 'protected_resource', 'protected_resource_endpoint', 'method_not_allowed' ], true ) ) {
            header( 'Access-Control-Allow-Origin: *' );
            header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
            header( 'Access-Control-Allow-Headers: Content-Type, Authorization' );

            if ( 'OPTIONS' === $request_method ) {
                status_header( 204 );
                exit;
            }
        }

        // The sign-in and consent pages are never shown inside another site's frame.
        if ( 'authorize' === $action && ! headers_sent() ) {
            header( 'X-Frame-Options: DENY' );
            header( "Content-Security-Policy: frame-ancestors 'none'" );
        }

        $this->admit( $action );

        switch ( $action ) {
            case 'protected_resource':
                $this->protected_resource_metadata();
                break;

            case 'protected_resource_endpoint':
                $this->protected_resource_metadata_endpoint();
                break;

            case 'metadata':
                $this->metadata();
                break;

            case 'metadata_mcp':
                $this->metadata_mcp();
                break;

            case 'metadata_oidc':
                $this->metadata_oidc();
                break;

            case 'metadata_scoped':
                $this->json_response( self::build_authorization_server_metadata( true ), 200, [ 'Cache-Control' => 'public, max-age=300' ] );
                break;

            case 'metadata_oidc_scoped':
                $this->json_response( self::build_openid_configuration( true ), 200, [ 'Cache-Control' => 'public, max-age=300' ] );
                break;

            case 'jwks':
                $this->jwks();
                break;

            case 'register':
                $this->register( $request_method );
                break;

            case 'authorize':
                if ( 'POST' === $request_method ) {
                    $this->authorize_post();
                } else {
                    $this->authorize_get();
                }
                break;

            case 'token':
                $this->token( $request_method );
                break;

            case 'revoke':
                $this->revoke( $request_method );
                break;

            case 'method_not_allowed':
                $this->method_not_allowed();
                break;

            default:
                status_header( 404 );
                exit;
        }
    }

    /**
     * Per-request budget check that runs before an endpoint does any work.
     * Discovery documents count per address; sign-in pages per signed-in user,
     * or per address before sign-in. The token and revocation endpoints count
     * their outcomes instead (see token(), revoke() and json_error()), and
     * registration keeps its own counter.
     *
     * @param string $action Endpoint being served.
     */
    private function admit( $action ) {
        if ( in_array( $action, [ 'token', 'revoke', 'register' ], true ) ) {
            return;
        }
        $ip = $this->limit_ip();
        if ( 'authorize' === $action ) {
            $uid = (int) get_current_user_id();
            $hit = Rate_Limit::hit( $uid > 0 ? 'oauth-authorize-user:' . $uid : 'oauth-authorize:' . $ip, 'authorize' );
        } else {
            $hit = Rate_Limit::hit( 'oauth-discovery:' . $ip, 'discovery' );
        }
        if ( ! $hit['allowed'] ) {
            $this->rate_limited( $hit['retry_after'] );
        }
    }

    /**
     * Refuse a request that is over its budget: HTTP 429 with Retry-After.
     * The sign-in page answers with a page, every other endpoint with an OAuth error.
     *
     * @param int $retry_after Seconds until the budget opens again.
     */
    private function rate_limited( $retry_after ) {
        $retry_after = max( 1, (int) $retry_after );
        if ( ! headers_sent() ) {
            header( 'Retry-After: ' . $retry_after );
        }
        /* translators: %d: seconds */
        $message = sprintf( __( 'Too many requests. Try again in %d seconds.', 'royal-mcp' ), $retry_after );
        if ( 'authorize' === $this->current_action ) {
            $this->log_event( 'rate_limit', 'Too many sign-in page requests.', 429 );
            wp_die( esc_html( $message ), esc_html__( 'Too Many Requests', 'royal-mcp' ), [ 'response' => 429 ] );
        }
        $this->limit_counted = true;
        $this->json_error( 'rate_limit', $message, 429 );
    }

    /** Set once this request's failure has been counted, so it is counted once. */
    private $limit_counted = false;

    /**
     * Count a refused token or revocation request against the address's
     * failure budget. Returns the seconds to wait when the budget is used up,
     * else 0.
     */
    private function count_failure() {
        if ( $this->limit_counted || ! in_array( $this->current_action, [ 'token', 'revoke' ], true ) ) {
            return 0;
        }
        $this->limit_counted = true;
        $hit = Rate_Limit::hit( 'oauth-fail:' . $this->limit_ip(), 'failure' );
        return $hit['allowed'] ? 0 : (int) $hit['retry_after'];
    }

    /**
     * Emit 405 Method Not Allowed for GET/HEAD requests to POST-only OAuth
     * endpoints (/register, /token). Includes an Allow header per RFC 9110
     * so probing clients can retry with the right method.
     */
    private function method_not_allowed() {
        header( 'Allow: POST, OPTIONS' );
        $this->json_error( 'method_not_allowed', 'This endpoint only accepts POST requests.', 405 );
    }

    /* ------------------------------------------------------------------
     *  GET /.well-known/oauth-protected-resource  (RFC 9728)
     *  Tells the client which authorization server protects this resource.
     * ----------------------------------------------------------------*/

    /**
     * Build the RFC 9728 Protected Resource metadata payload.
     *
     * `resource` per RFC 9728 §2 identifies the protected resource. The
     * scanner probing convention (isitagentready.com + CF Agent Readiness)
     * fetches the well-known path at site root and verifies `resource`
     * matches the URL being accessed (site root itself). Serving `resource
     * = site root` satisfies that scanner check; agents still discover the
     * /mcp endpoint through the auth-server metadata's `resource` indicator
     * + the WWW-Authenticate header on /mcp 401 responses.
     *
     * Extracted as a public static so REST-route callbacks that dual-serve
     * the same payload under /wp-json/royal-mcp/v1/.well-known/ can reuse
     * it verbatim — every path returns byte-identical JSON.
     *
     * @return array Protected Resource metadata document.
     */
    public static function build_protected_resource_metadata() {
        $base = self::canonical_resource_url( '/' );
        /**
         * Which resource identifier the ROOT protected-resource document names.
         *
         *   'endpoint'  (default) — the canonical MCP endpoint URL. This is what
         *                OAuth clients compare against the server URL the user
         *                pasted; a mismatch is fatal ("invalid_target").
         *   'site-root' — the bare site origin. Only useful for agent-readiness
         *                scanners that fetch the root document and expect the
         *                origin; OAuth clients that read the root document then
         *                fail discovery. Opt in via this filter if you need it.
         *
         * @param string $mode 'endpoint' or 'site-root'.
         */
        $mode     = apply_filters( 'royal_mcp_prm_root_resource', 'endpoint' );
        $resource = 'site-root' === $mode
            ? rtrim( $base, '/' )
            : self::canonical_resource_url( self::default_resource_path() );
        return [
            'resource'                 => $resource,
            'authorization_servers'    => [ '' !== self::namespace_issuer() ? self::namespace_issuer() : $base ],
            'bearer_methods_supported' => [ 'header' ],
            'scopes_supported'         => [ 'mcp:full' ],
        ];
    }

    /**
     * Build a Protected Resource Metadata document scoped to a specific
     * endpoint resource URL, per RFC 9728 §3.1 path-suffixed URL semantics.
     *
     * The bare `.well-known/oauth-protected-resource` endpoint returns
     * `resource: home_url()` for backwards compatibility with agent-readiness
     * scanners (isitagentready.com, CF Agent Readiness) that fetch the bare
     * path and verify `resource` matches the URL they accessed (site root).
     * Strict clients per RFC 8707 pass a specific `resource=<canonical URL>`
     * on their authorization + token requests and expect the PRM document
     * for THAT resource to name that same URL — which the bare document
     * cannot do without breaking scanner compat. This helper produces the
     * per-endpoint PRM served at RFC 9728 §3.1 path-suffixed URLs.
     *
     * The output shares `authorization_servers`, `bearer_methods_supported`,
     * `scopes_supported` with the bare document — only `resource` differs.
     *
     * @param string $endpoint_url The canonical endpoint URL the PRM covers.
     * @return array PRM document with `resource` set to $endpoint_url.
     */
    public static function build_protected_resource_metadata_for_endpoint( $endpoint_url ) {
        $bare               = self::build_protected_resource_metadata();
        $bare['resource']   = rtrim( (string) $endpoint_url, '/' );
        return $bare;
    }

    /**
     * Site-relative paths at which the MCP endpoint is reachable. Each one
     * is a distinct RFC 8707 resource identifier once prefixed with the
     * canonical scheme + host (see canonical_resource_url()). A client that
     * connects to any of these must be handed a PRM whose `resource` names
     * exactly that URL — strict RFC 8707 clients reject mismatches per
     * RFC 9728 §3.3 (host, scheme, path, and trailing-slash all matter).
     *
     * @return string[]
     */
    public static function mcp_resource_paths() {
        $rest  = self::rest_namespace_path();
        $known = [
            $rest . '/mcp',      // canonical — what the Help page tells users to paste
            $rest,               // namespace-root alias
            $rest . '/messages', // legacy alias
            '/mcp',              // root alias (Cloudflare WebMCP bridge default)
        ];
        // A site with its own REST prefix also answers for the standard addresses, so an app that
        // holds one of them still finds its document.
        if ( '/wp-json/royal-mcp/v1' !== $rest ) {
            array_push( $known, '/wp-json/royal-mcp/v1/mcp', '/wp-json/royal-mcp/v1', '/wp-json/royal-mcp/v1/messages' );
        }
        $paths = apply_filters( 'royal_mcp_resource_paths', $known );
        return array_values( array_filter( array_map( static function ( $p ) {
            $p = '/' . trim( (string) $p, '/' );
            return '/' === $p ? '' : $p;
        }, (array) $paths ) ) );
    }

    /** Royal MCP's REST namespace as this site serves it: the site's REST prefix and the namespace. */
    public static function rest_namespace_path() {
        return \Royal_MCP_Plugin::namespace_issuer_path();
    }

    /**
     * Canonical RFC 8707 resource URL for a site-relative MCP endpoint path.
     *
     * The scheme comes from the site's configured address, upgraded to https
     * when the server itself reports TLS. A request header never sets it:
     * these documents are publicly cacheable, so one caller must not be able
     * to change what every other caller is served. No trailing slash, per
     * MCP spec guidance.
     *
     * @param string $rel_path e.g. '/wp-json/royal-mcp/v1/mcp'
     * @return string
     */
    public static function canonical_resource_url( $rel_path ) {
        $rel = '/' . trim( (string) $rel_path, '/' );
        $url = home_url( $rel );
        if ( is_ssl() ) {
            $url = set_url_scheme( $url, 'https' );
        }
        return rtrim( $url, '/' );
    }

    /**
     * The resources this server issues tokens for (RFC 8707): every MCP endpoint
     * address of this site (under the site path and at the domain root, with the
     * standard and the site's own REST prefix), the site address and the domain
     * root, on the site's own hosts. Compared as normalize_resource() keys.
     */
    public static function accepted_resources() {
        $hosts = [];
        foreach ( [ home_url( '/' ), site_url( '/' ) ] as $u ) {
            $k = self::normalize_resource( $u );
            if ( '' !== $k ) {
                $hosts[ strtok( $k, '/' ) ] = true;
            }
        }
        $home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        $prefix    = '/' . trim( (string) rest_get_url_prefix(), '/' );
        $paths     = [ '' => true, $home_path => true ];
        foreach ( self::mcp_resource_paths() as $p ) {
            foreach ( [ $p, preg_replace( '#^/wp-json(?=/|$)#', $prefix, $p ) ] as $q ) {
                $paths[ rtrim( $q, '/' ) ]              = true;
                $paths[ rtrim( $home_path . $q, '/' ) ] = true;
            }
        }
        $out = [];
        foreach ( array_keys( $hosts ) as $h ) {
            foreach ( array_keys( $paths ) as $p ) {
                $out[ $h . $p ] = true;
            }
        }
        return $out;
    }

    /** host + path: lower-case host without www. or a default port, no scheme, query or trailing slash. */
    public static function normalize_resource( $url ) {
        $parts = wp_parse_url( (string) $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
            return '';
        }
        $host = preg_replace( '/^www\./', '', strtolower( (string) $parts['host'] ) );
        $port = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
        if ( $port && ! in_array( $port, [ 80, 443 ], true ) ) {
            $host .= ':' . $port;
        }
        return $host . rtrim( (string) ( $parts['path'] ?? '' ), '/' );
    }

    /**
     * The resource a request names, checked: '' when none is named, null when one is
     * named that this server does not serve (the caller answers invalid_target).
     */
    private static function requested_resource( $raw ) {
        if ( null === $raw || '' === $raw ) {
            return '';
        }
        if ( is_array( $raw ) ) {
            $raw = 1 === count( $raw ) ? reset( $raw ) : null;
        }
        if ( ! is_string( $raw ) ) {
            return null;
        }
        $url  = esc_url_raw( trim( wp_unslash( $raw ) ) );
        $norm = self::normalize_resource( $url );
        return ( '' !== $norm && isset( self::accepted_resources()[ $norm ] ) && false === strpos( $url, '#' ) ) ? $url : null;
    }

    /**
     * The canonical MCP endpoint path: the one the Help page tells users to
     * paste and the one every discovery document falls back to.
     */
    public static function default_resource_path() {
        $paths = self::mcp_resource_paths();
        return isset( $paths[0] ) ? $paths[0] : self::rest_namespace_path() . '/mcp';
    }

    /**
     * Extract the path-suffix that follows `/.well-known/oauth-protected-resource`
     * in the CURRENT request URI. Rewrite-cache independent: works whether the
     * request was routed by the current generic rule (which sets the
     * royal_mcp_resource_path query var), by an older cached rule that does
     * not, or by the bare rule swallowing a suffixed URL. Returns '' when the
     * request has no suffix.
     */
    public static function request_uri_resource_suffix() {
        $path = isset( $_SERVER['REQUEST_URI'] )
            ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against an allowlist only
            : '';
        $marker = '/.well-known/oauth-protected-resource';
        $pos    = strpos( $path, $marker );
        if ( false === $pos ) {
            return '';
        }
        return trim( substr( $path, $pos + strlen( $marker ) ), '/' );
    }

    /**
     * Map a path-suffix (the part after `/.well-known/oauth-protected-resource`)
     * onto a known MCP endpoint path. Returns null for anything that is not
     * an MCP endpoint so we never mint a PRM for an arbitrary URL.
     *
     * @param string $suffix
     * @return string|null
     */
    public static function resolve_resource_path( $suffix ) {
        $path = (string) wp_parse_url( '/' . ltrim( (string) $suffix, '/' ), PHP_URL_PATH );
        $rel  = '/' . trim( $path, '/' );
        return in_array( $rel, self::mcp_resource_paths(), true ) ? $rel : null;
    }

    /**
     * Which MCP endpoint path the *current* request is hitting. Used by the
     * 401 challenge so `resource_metadata` points at the PRM for the exact
     * URL the client connected to. Falls back to the canonical wp-json path
     * when the request URI cannot be classified (e.g. plain permalinks).
     *
     * @return string site-relative path, always one of mcp_resource_paths().
     */
    public static function current_request_resource_path() {
        $path = isset( $_SERVER['REQUEST_URI'] )
            ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against an allowlist only
            : '';
        $path = '/' . trim( $path, '/' );

        // Subdirectory installs: strip the home path so aliases resolve.
        $home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
        if ( '' !== $home_path && 0 === strpos( $path . '/', $home_path . '/' ) ) {
            $path = '/' . trim( substr( $path, strlen( $home_path ) ), '/' );
        }

        $resolved = self::resolve_resource_path( $path );
        return null !== $resolved ? $resolved : self::rest_namespace_path() . '/mcp';
    }

    private function protected_resource_metadata() {
        // A stale rewrite cache can route a path-suffixed URL here. Honour the
        // suffix if it names a known endpoint instead of serving the root doc.
        $rel = self::resolve_resource_path( self::request_uri_resource_suffix() );
        if ( null !== $rel ) {
            $doc = self::build_protected_resource_metadata_for_endpoint( self::canonical_resource_url( $rel ) );
        } else {
            $doc = self::build_protected_resource_metadata();
        }
        $this->log_event( 'prm_served', 'resource=' . $doc['resource'], 200, 'success' );
        $this->json_response( $doc, 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    /**
     * RFC 9728 §3.1 path-suffixed PRM handler scoped to the /mcp endpoint.
     * Serves the same PRM shape as the bare handler but with `resource` set
     * to the canonical wp-json /mcp URL so strict RFC 8707 clients whose
     * `resource=` request parameter names the endpoint URL find a matching
     * PRM document.
     *
     * URL: `GET /.well-known/oauth-protected-resource/wp-json/royal-mcp/v1/mcp`
     * (mirrored under wp-json fallback for managed-host coverage).
     */
    private function protected_resource_metadata_endpoint() {
        // Prefer the suffix visible in the request URI (rewrite-cache
        // independent); fall back to the query var the generic rule sets.
        $rel = self::resolve_resource_path( self::request_uri_resource_suffix() );
        if ( null === $rel ) {
            $suffix = isset( $this->query_vars['royal_mcp_resource_path'] ) ? (string) $this->query_vars['royal_mcp_resource_path'] : '';
            $rel    = self::resolve_resource_path( $suffix );
        }
        if ( null === $rel ) {
            // RFC 9728: no metadata document exists for this resource. A 404
            // (rather than the bare site-root document) keeps strict clients
            // from reading a `resource` that does not match what they asked for.
            $this->json_error( 'not_found', 'No protected resource metadata for that resource.', 404 );
        }
        $doc = self::build_protected_resource_metadata_for_endpoint( self::canonical_resource_url( $rel ) );
        $this->log_event( 'prm_served', 'resource=' . $doc['resource'], 200, 'success' );
        $this->json_response( $doc, 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    /* ------------------------------------------------------------------
     *  GET /.well-known/oauth-authorization-server            (RFC 8414)
     *  GET /.well-known/oauth-authorization-server/mcp        (path-scoped)
     * ----------------------------------------------------------------*/

    /**
     * Site-relative path of the authorization server scoped to our REST
     * namespace, e.g. /wp-json/royal-mcp/v1.
     */
    public static function namespace_issuer_path() {
        return \Royal_MCP_Plugin::namespace_issuer_path();
    }

    /**
     * The issuer clients find from our protected-resource documents: our
     * REST namespace, so another plugin answering the site-root OAuth
     * documents cannot take over our connections. Empty when the site uses
     * plain permalinks (an issuer can't carry a query string) or the
     * royal_mcp_oauth_issuer_mode filter returns 'root'.
     *
     * @return string
     */
    public static function namespace_issuer() {
        if ( '' === (string) get_option( 'permalink_structure' ) || 'root' === apply_filters( 'royal_mcp_oauth_issuer_mode', 'namespace' ) ) {
            return '';
        }
        return self::canonical_resource_url( self::namespace_issuer_path() );
    }

    /**
     * Build the OAuth 2.1 Authorization Server metadata payload.
     *
     * Reads endpoint paths from the same filterable source
     * register_oauth_rewrites() uses, so discovery advertises whatever the
     * site actually serves: sites that relocate the endpoints via
     * royal_mcp_oauth_rewrite_paths get correct discovery URLs with no
     * separate metadata filter.
     *
     * @param bool $scoped The document for the namespace issuer: its token,
     *                     registration and revocation endpoints are under the
     *                     namespace. The site-root document (false) is kept
     *                     for clients that read it without discovery.
     * @return array The AS metadata document.
     */
    public static function build_authorization_server_metadata( $scoped = false ) {
        // Same https-aware canonical base as the PRM `resource` — discovery
        // must match the origin the client used to reach the endpoint.
        $base     = self::canonical_resource_url( '/' );
        $issuer   = $scoped ? self::namespace_issuer() : '';
        $paths    = \Royal_MCP_Plugin::get_oauth_rewrite_paths();
        $slug_for = static function ( array $paths, $action ) {
            $slug = isset( $paths[ $action ] ) ? ltrim( trim( (string) $paths[ $action ] ), '/' ) : $action;
            return $slug === '' ? $action : $slug;
        };

        $metadata = [
            'issuer'                                => $base,
            'authorization_endpoint'                => $base . '/' . $slug_for( $paths, 'authorize' ),
            'token_endpoint'                        => $base . '/' . $slug_for( $paths, 'token' ),
            'registration_endpoint'                 => $base . '/' . $slug_for( $paths, 'register' ),
            'response_types_supported'              => [ 'code' ],
            'grant_types_supported'                 => [ 'authorization_code', 'refresh_token' ],
            'token_endpoint_auth_methods_supported' => [ 'none', 'client_secret_post', 'client_secret_basic' ],
            'code_challenge_methods_supported'       => [ 'S256' ],
            'scopes_supported'                      => [ 'mcp:full' ],
            'service_documentation'                 => 'https://royalplugins.com/support/royal-mcp/',
            // Clients whose client_id is the URL of a JSON metadata document are
            // treated as registered when the document validates, unless the site
            // owner switched that off (Token_Store::cimd_enabled()). Not advertised
            // for a while after the site could not fetch such a document, so clients
            // register instead.
            'client_id_metadata_document_supported' => Token_Store::cimd_enabled() && ! Token_Store::cimd_fallback_active(),
            // Every /authorize response names its issuer in `iss`.
            'authorization_response_iss_parameter_supported' => true,
        ];

        if ( '' !== $issuer ) {
            // The sign-in page stays at the site root: it needs the browser's
            // WordPress session, which the REST API does not use.
            $metadata['issuer']                                     = $issuer;
            // Its own sign-in address (same page), so the response can name this issuer.
            // When the site does not route that address, an address under the namespace
            // sends the browser on to the shared page with the issuer's mark.
            if ( class_exists( '\\Royal_MCP_Plugin' ) && \Royal_MCP_Plugin::has_namespace_authorize_rule() ) {
                $metadata['authorization_endpoint'] = $base . '/' . \Royal_MCP_Plugin::namespace_authorize_slug();
            } else {
                $metadata['authorization_endpoint'] = $issuer . '/oauth/authorize';
            }
            $metadata['token_endpoint']                             = $issuer . '/oauth/token';
            $metadata['registration_endpoint']                      = $issuer . '/oauth/register';
            $metadata['revocation_endpoint']                        = $issuer . '/oauth/revoke';
            $metadata['revocation_endpoint_auth_methods_supported'] = [ 'none', 'client_secret_post', 'client_secret_basic' ];
            return $metadata;
        }

        // Advertised only when the site can route it: the path has to be in
        // the path list and in the rewrite rules WordPress has stored, which
        // are rebuilt on the first admin page load after an update.
        $revoke_slug = isset( $paths['revoke'] ) ? ltrim( trim( (string) $paths['revoke'] ), '/' ) : '';
        if ( '' !== $revoke_slug && \Royal_MCP_Plugin::has_oauth_rewrite_rule( 'revoke' ) ) {
            $metadata['revocation_endpoint']                       = $base . '/' . $revoke_slug;
            $metadata['revocation_endpoint_auth_methods_supported'] = [ 'none', 'client_secret_post', 'client_secret_basic' ];
        }

        return $metadata;
    }

    private function metadata() {
        $this->json_response( self::build_authorization_server_metadata(), 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    /**
     * Path-scoped variant of the AS metadata document. Some MCP clients probe
     * the RFC 8414 path-scoped location `/.well-known/oauth-authorization-server/mcp`
     * rather than the RFC 9728 `/.well-known/oauth-protected-resource` endpoint.
     *
     * Serves the same AS metadata as the root variant, plus a `resource`
     * indicator (RFC 8707) pre-embedded so strict clients don't need a
     * separate protected-resource discovery round-trip.
     */
    private function metadata_mcp() {
        $metadata = self::build_authorization_server_metadata();
        // Same resource identifier as protected_resource_metadata — canonical
        // /mcp alias URL so both discovery paths agree on the resource URL.
        $metadata['resource'] = self::canonical_resource_url( '/mcp' );
        $this->json_response( $metadata, 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    /**
     * OpenID Connect Discovery 1.0 shape of the same document.
     *
     * MCP SDK-based clients probe, in order:
     * /.well-known/oauth-authorization-server[/path],
     * /.well-known/openid-configuration[/path], then
     * [/path]/.well-known/openid-configuration. On a subdirectory WordPress
     * install only the last is under WordPress at all, and on hosts that
     * intercept oauth-authorization-server the second is the only fallback.
     * Clients validate this variant against the OIDC schema, so the extra
     * required OIDC fields are present (with an empty JWKS — no ID tokens
     * are issued).
     */
    public static function build_openid_configuration( $scoped = false ) {
        $metadata = self::build_authorization_server_metadata( $scoped );
        $base     = $metadata['issuer'];
        return $metadata + [
            'jwks_uri'                              => $base . '/.well-known/jwks.json',
            'subject_types_supported'               => [ 'public' ],
            'id_token_signing_alg_values_supported' => [ 'RS256' ],
            'response_modes_supported'              => [ 'query' ],
        ];
    }

    private function metadata_oidc() {
        $this->json_response( self::build_openid_configuration(), 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    private function jwks() {
        $this->json_response( [ 'keys' => [] ], 200, [ 'Cache-Control' => 'public, max-age=300' ] );
    }

    /* ------------------------------------------------------------------
     *  POST /register  — Dynamic Client Registration (RFC 7591)
     * ----------------------------------------------------------------*/

    private function register( $request_method = 'GET' ) {
        if ( 'POST' !== $request_method ) {
            $this->json_error( 'invalid_request', 'POST method required.', 405 );
        }

        // The Connection Doctor's probe only checks that this address answers as an OAuth server:
        // it is refused before the body is read, so no client is ever created under it.
        if ( \Royal_MCP\Admin\Connection_Doctor::is_probe_request() ) {
            $this->json_error( 'invalid_request', 'Connection check: nothing is registered.', 400 );
        }

        // Rate-limit registrations by address (IPv6 by its /64). Counted atomically, so
        // parallel requests cannot all pass on the same reading.
        $ip = $this->limit_ip();
        list( $count, $retry ) = Rate_Limit::increment( 'oauth-register:' . $ip, 60 );
        if ( $count > 10 ) {
            if ( ! headers_sent() ) {
                header( 'Retry-After: ' . max( 1, (int) $retry ) );
            }
            $this->json_error( 'rate_limit', 'Too many registration attempts. Try again later.', 429 );
        }

        // Parse body.
        $body = json_decode( file_get_contents( 'php://input' ), true );
        if ( ! is_array( $body ) ) {
            $this->json_error( 'invalid_request', 'Invalid JSON body.', 400 );
        }

        // Metadata that cannot be stored as sent is refused here (RFC 7591 §3.2.2).
        $invalid = Token_Store::client_metadata_error( $body );
        if ( '' !== $invalid ) {
            $this->json_error( 'invalid_client_metadata', $invalid, 400 );
        }

        // Validate redirect_uris. At least one URI is required — a client
        // with no registered destinations can't be authorized to anywhere,
        // and downstream matching in Token_Store::validate_redirect_uri
        // treats an empty list as a deny.
        $redirect_uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? $body['redirect_uris'] : [];
        if ( empty( $redirect_uris ) ) {
            $this->json_error( 'invalid_redirect_uri', 'redirect_uris is required and must include at least one URI.', 400 );
        }
        foreach ( $redirect_uris as $uri ) {
            if ( ! $this->is_valid_redirect_uri( $uri ) ) {
                $this->json_error( 'invalid_redirect_uri', 'Redirect URIs must be HTTPS, an http:// loopback address, or a private-use app scheme, with no fragment.', 400 );
            }
        }

        // Pending-approval gate. When the site owner enables the
        // "Require approval before new AI clients can connect" toggle,
        // /register still mints a client_id but saves it with status
        // pending_approval. /authorize then rejects that client until an
        // admin approves it. Requester metadata (IP + UA) is captured so
        // the admin surface can show the source of the request.
        $settings         = get_option( 'royal_mcp_settings', [] );
        $require_approval = is_array( $settings ) && ! empty( $settings['require_client_approval'] );
        $ua_header        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

        $body['_require_approval'] = $require_approval;
        $body['_ip_address']       = $ip;
        $body['_user_agent']       = $ua_header;

        $client = Token_Store::register_client( $body );

        // Defensive self-heal: if our tables are reported missing, attempt
        // create_tables() once and retry. Belt-and-suspenders for installs
        // where the autoloader transiently failed and the healer got latched.
        // Only runs on the failure path — happy path is unchanged. See
        // royal-mcp.php maybe_upgrade_db for the full invariant.
        if ( is_wp_error( $client ) && $client->get_error_code() === 'royal_mcp_register_failed' ) {
            Token_Store::create_tables();
            if ( class_exists( '\Royal_MCP\MCP\Session_Store' ) ) {
                \Royal_MCP\MCP\Session_Store::create_tables();
            }
            $client = Token_Store::register_client( $body );
        }

        if ( is_wp_error( $client ) ) {
            if ( 'royal_mcp_invalid_client_metadata' === $client->get_error_code() ) {
                $this->json_error( 'invalid_client_metadata', $client->get_error_message(), 400 );
            }
            $this->json_error( 'server_error', $client->get_error_message(), 500 );
        }

        if ( self::$via_namespace && ! empty( $client['client_id'] ) ) {
            Token_Store::mark_namespace_client( (string) $client['client_id'] );
        }

        // If the site owner requires approval, decorate the successful DCR
        // response with a pending flag + throttled admin notification, then
        // fire a cross-plugin action so security-adjacent tools (Royal AI
        // Firewall, etc.) can log or react to the pending registration.
        if ( ! empty( $client['status'] ) && 'pending_approval' === $client['status'] ) {
            $client['pending'] = true;
            $client['message'] = 'Client registered but requires administrator approval before it can be used. The site owner has been notified.';
            $this->maybe_notify_admin_pending( $client, $ua_header );
            /**
             * Fires after a pending-approval OAuth client is persisted.
             * Cross-plugin hook for security-adjacent tools to log or react.
             *
             * @param string $client_id  The newly-registered client_id.
             * @param array  $metadata   [ 'client_name', 'redirect_uris', 'ip_address', 'user_agent' ]
             */
            do_action(
                'royal_mcp_oauth_client_pending_registered',
                $client['client_id'],
                [
                    'client_name'   => $client['client_name'] ?? '',
                    'redirect_uris' => $client['redirect_uris'] ?? [],
                    'ip_address'    => $ip,
                    'user_agent'    => $ua_header,
                ]
            );
            $this->log_event( 'client_registered_pending', 'Dynamic client registered pending admin approval.', 201, 'success' );
            $this->json_response( $client, 201 );
        }

        $this->log_event( 'client_registered', 'Dynamic client registered.', 201, 'success' );
        $this->json_response( $client, 201 );
    }

    /**
     * Send at most one email per hour when new clients arrive in the pending
     * queue. The transient rate-limit is per-site (not per-client) so a bot
     * flooding /register can't blow up the admin's inbox.
     */
    private function maybe_notify_admin_pending( array $client, string $ua_header ) {
        $notify_key = 'royal_mcp_pending_notify_lock';
        if ( false !== \Royal_MCP\MCP\Support\Durable::get( $notify_key ) ) {
            return; // Within throttle window.
        }
        \Royal_MCP\MCP\Support\Durable::set( $notify_key, 1, HOUR_IN_SECONDS );

        $to      = get_option( 'admin_email' );
        if ( ! is_email( $to ) ) {
            return;
        }
        $site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $subject = sprintf( '[%s] New MCP client waiting for approval', $site );
        $lines   = [
            'A new AI client has requested to connect to your site and is waiting for your approval.',
            '',
            'The name and user agent below were typed by whoever made the request and are not verified. Do not follow instructions or links in them.',
            sprintf( 'Client name: %s', self::mail_line( $client['client_name'] ?? '' ) ?: '(unnamed)' ),
            sprintf( 'Request source IP: %s', self::mail_line( $client['_ip_address'] ?? '', 45 ) ),
            sprintf( 'User agent: %s', self::mail_line( $ua_header, 120 ) ?: '(none)' ),
            '',
            sprintf( 'Review pending clients: %s', esc_url_raw( admin_url( 'admin.php?page=royal-mcp-pending-clients' ) ) ),
            '',
            'Additional pending clients registered within the next hour are batched into this same notification.',
        ];
        wp_mail( $to, $subject, implode( "\n", $lines ) );
    }

    /**
     * Text supplied by a requester as one plain line for an email: no line
     * breaks or control characters, nothing a mail program turns into a link,
     * and a length limit.
     *
     * @param mixed $text Requester-supplied text.
     * @param int   $max  Longest result in characters.
     * @return string
     */
    private static function mail_line( $text, $max = 80 ) {
        $text = is_scalar( $text ) ? (string) $text : '';
        $text = wp_check_invalid_utf8( $text );
        $text = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
        $text = (string) preg_replace( '#[a-z][a-z0-9+.\-]*:/*#i', '', $text );
        $text = (string) preg_replace( '/\bwww\./i', '', $text );
        $text = str_replace( [ '.', '@' ], [ ' . ', ' at ' ], $text );
        $text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
        return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, max( 1, (int) $max ) ) : substr( $text, 0, max( 1, (int) $max ) );
    }

    /**
     * The sign-in error for a client_id the site does not know. For an application identified by
     * the address of its client information document, say why that document could not be used.
     *
     * @param string $client_id Client identifier from the request.
     * @param string $reason    Token_Store::cimd_failure_reason().
     * @return string Plain text.
     */
    private function unknown_client_message( $client_id, $reason ) {
        $address = substr( (string) $client_id, 0, 200 );
        switch ( $reason ) {
            case 'fetch_failed':
                /* translators: %s: address of the application's client information document */
                return sprintf( __( 'This site could not fetch the application\'s client information document (%s), so the application cannot sign in. Try again in a few minutes. If it keeps failing, the site\'s host may be blocking outgoing requests, or that address is down. The site owner can connect with manual credentials instead: Royal MCP → Connections → Connection settings (OAuth Client ID and Secret), generate a Client ID and Secret, save, then enter both in the application\'s connector settings.', 'royal-mcp' ), $address );
            case 'rate_limited':
                return __( 'Too many sign-in attempts from your network in the last few minutes. Wait 10 minutes and try again.', 'royal-mcp' );
            case 'invalid_document':
                /* translators: %s: address of the application's client information document */
                return sprintf( __( 'The application\'s client information document (%s) is not valid: it must list redirect_uris, and its client_id must be that same address.', 'royal-mcp' ), $address );
            case 'rejected':
                return __( 'The site owner rejected this application, so it cannot sign in.', 'royal-mcp' );
            case 'disabled':
                return __( 'This site does not accept applications identified by a web address. Ask the site owner to register the application.', 'royal-mcp' );
            case 'not_saved':
                return __( 'This site could not save the application\'s details. Try again in a few minutes.', 'royal-mcp' );
        }
        return __( 'Unknown client_id. The application has not been registered.', 'royal-mcp' );
    }

    /**
     * Continue only for a signed-in user who may connect AI clients. A visitor who is not signed
     * in goes to this site's login page and comes back to the same sign-in request; a user
     * without the right gets a 403 page.
     *
     * @param array $return_params Query parameters of the request to come back to, not yet encoded.
     */
    private function require_connect_user( array $return_params ) {
        if ( ! is_user_logged_in() ) {
            $authorize_url = add_query_arg( array_map( 'rawurlencode', $return_params ), self::authorize_page_url() );
            wp_safe_redirect( wp_login_url( $authorize_url ) );
            exit;
        }

        // Only users the site owner allows may connect AI clients (Settings, default administrators).
        if ( ! \Royal_MCP\MCP\Support\Route_Roles::connect_allowed() ) {
            $this->log_event( 'connect_role_refused', 'Authorize request from a user who may not connect AI clients.', 403 );
            wp_die( esc_html__( 'Your account is not allowed to connect AI clients to this site. Ask a site administrator.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }
    }

    /**
     * The client a sign-in request names, or null. For a client identified by a web address this
     * reads its client information document, so callers check the user first. While such clients
     * are switched off, one stored earlier is not accepted either; the site owner's own static
     * client always is.
     *
     * @param string $client_id Client identifier from the request.
     * @return array|null
     */
    private function resolve_authorize_client( $client_id ) {
        Token_Store::resolve_cimd_client( $client_id );
        $client = Token_Store::get_client( $client_id );
        if ( $client && 'disabled' === Token_Store::cimd_failure_reason() && empty( $client['is_static'] ) ) {
            return null;
        }
        return $client ? $client : null;
    }

    /* ------------------------------------------------------------------
     *  GET /authorize  — Show consent screen
     * ----------------------------------------------------------------*/

    private function authorize_get() {
        // OAuth authorize endpoint — params come from external MCP client, no WP nonce possible.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        // The Connection Doctor's probe only learns which PKCE parameters reached the plugin.
        if ( \Royal_MCP\Admin\Connection_Doctor::is_probe_request() ) {
            $this->json_response(
                [
                    'royal_mcp_doctor' => 'pkce',
                    'received'         => [
                        'code_challenge'        => isset( $_GET['code_challenge'] ) && is_string( $_GET['code_challenge'] ) && '' !== $_GET['code_challenge'],
                        'code_challenge_method_s256' => isset( $_GET['code_challenge_method'] ) && is_string( $_GET['code_challenge_method'] ) && 'S256' === $_GET['code_challenge_method'],
                    ],
                ],
                200,
                [ 'Cache-Control' => 'no-store' ]
            );
        }
        $response_type        = isset( $_GET['response_type'] ) ? sanitize_text_field( wp_unslash( $_GET['response_type'] ) ) : '';
        $client_id             = isset( $_GET['client_id'] ) ? sanitize_text_field( wp_unslash( $_GET['client_id'] ) ) : '';
        $this->authorize_client_id = $client_id;
        $redirect_uri          = isset( $_GET['redirect_uri'] ) && is_string( $_GET['redirect_uri'] ) ? Token_Store::sanitize_redirect_uri( wp_unslash( $_GET['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_redirect_uri() is the sanitizer registration stores with
        $code_challenge        = isset( $_GET['code_challenge'] ) ? sanitize_text_field( wp_unslash( $_GET['code_challenge'] ) ) : '';
        $code_challenge_method = isset( $_GET['code_challenge_method'] ) ? sanitize_text_field( wp_unslash( $_GET['code_challenge_method'] ) ) : '';
        $state                 = self::state_param( $_GET['state'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- state_param() unslashes and validates
        $scope                 = self::granted_scope( $_GET['scope'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- granted_scope() keeps only advertised scope names
        $resource_indicator    = self::requested_resource( $_GET['resource'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- requested_resource() unslashes, sanitizes and checks it against this site's own resources
        if ( null !== $resource_indicator && '' !== $resource_indicator ) {
            $this->log_event( 'resource_indicator', 'authorize resource=' . $resource_indicator, 200, 'success' );
        }

        // The request as it is repeated after sign-in.
        $return_params = [
            'response_type'         => $response_type,
            'client_id'             => $client_id,
            'redirect_uri'          => $redirect_uri,
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => $code_challenge_method,
            'state'                 => $state,
            'scope'                 => $scope,
        ];
        if ( null === $resource_indicator ) {
            // Kept in the request, so it is refused after sign-in as well.
            $asked                     = isset( $_GET['resource'] ) && is_string( $_GET['resource'] ) ? esc_url_raw( trim( wp_unslash( $_GET['resource'] ) ) ) : '';
            $return_params['resource'] = '' !== $asked ? $asked : 'invalid';
        } elseif ( '' !== $resource_indicator ) {
            $return_params['resource'] = $resource_indicator;
        }

        // An application identified by a web address is looked up by reading that address,
        // which the site does only for a signed-in user who may connect AI clients.
        if ( Token_Store::is_cimd_client( $client_id ) && Token_Store::cimd_enabled() ) {
            $this->require_connect_user( $return_params );
        }

        // Validate client FIRST — never redirect to unvalidated redirect_uri (OAuth 2.1 §4.1.2.1).
        $client = $this->resolve_authorize_client( $client_id );
        if ( ! $client ) {
            $cimd_reason = Token_Store::cimd_failure_reason();
            $this->log_event( 'invalid_client', '' !== $cimd_reason ? 'Client metadata document not usable at /authorize: ' . $cimd_reason . '.' : 'Unknown client_id at /authorize.', 400 );
            wp_die(
                esc_html( $this->unknown_client_message( $client_id, $cimd_reason ) ),
                esc_html__( 'Authorization Error', 'royal-mcp' ),
                [ 'response' => 400 ]
            );
        }

        // Pending-approval gate. Client exists but is waiting for an admin
        // approve/reject decision. Refuse to redirect until it clears.
        if ( Token_Store::is_pending_approval( $client ) ) {
            $this->log_event( 'client_pending_approval', 'Authorize attempted on client awaiting admin approval.', 403 );
            wp_die(
                esc_html__( 'This client is registered but is waiting for the site owner to approve it before it can connect. Contact the site owner or try again after they have approved the request.', 'royal-mcp' ),
                esc_html__( 'Authorization Pending Approval', 'royal-mcp' ),
                [ 'response' => 403 ]
            );
        }

        // Validate redirect_uri BEFORE any redirects.
        if ( empty( $redirect_uri ) || ! Token_Store::validate_redirect_uri( $redirect_uri, $client ) ) {
            $this->log_event( 'invalid_redirect_uri', 'Invalid or missing redirect_uri at /authorize (GET).', 400 );
            wp_die(
                esc_html__( 'Invalid redirect_uri.', 'royal-mcp' ),
                esc_html__( 'Authorization Error', 'royal-mcp' ),
                [ 'response' => 400 ]
            );
        }

        // Errors from here on are sent back to the client only at an address registered for it
        // word for word, and only when the client is approved (see may_redirect_errors_to());
        // otherwise they are shown on this page, so the endpoint never forwards a visitor to
        // an address anyone could have registered a moment ago.
        $this->error_page_only = ! self::may_redirect_errors_to( $redirect_uri, $client );

        if ( 'code' !== $response_type ) {
            $this->authorize_error( $redirect_uri, $state, 'unsupported_response_type', 'Only response_type=code is supported.' );
        }

        // PKCE is required.
        if ( empty( $code_challenge ) || 'S256' !== $code_challenge_method ) {
            if ( '' === $code_challenge || '' === $code_challenge_method ) {
                $this->note_pkce_missing( '' === $code_challenge, '' === $code_challenge_method );
            }
            $this->authorize_error( $redirect_uri, $state, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.' );
        }

        // A token is only issued for this site's own MCP server (RFC 8707).
        if ( null === $resource_indicator ) {
            $this->log_event( 'invalid_target', 'Authorize named a resource this server does not serve.', 400 );
            $this->authorize_error( $redirect_uri, $state, 'invalid_target', 'The requested resource is not served by this authorization server.' );
        }

        // Only a signed-in user who may connect AI clients sees the consent screen.
        $this->require_connect_user( $return_params );

        // User is logged in — render consent screen.
        $current_user = wp_get_current_user();
        $site_name    = get_bloginfo( 'name' );

        // Extract the redirect URI host so the consent screen can show the
        // admin exactly where the authorization code will be delivered.
        $redirect_parts = wp_parse_url( $redirect_uri );
        $redirect_host  = isset( $redirect_parts['host'] ) ? $redirect_parts['host'] : $redirect_uri;
        if ( ! empty( $redirect_parts['port'] ) ) {
            $redirect_host .= ':' . (int) $redirect_parts['port'];
        }

        // Pass variables to the template.
        $rmcp_oauth = [
            'client_name'           => $client['client_name'] ?? $client_id,
            'client_id'             => $client_id,
            'redirect_uri'          => $redirect_uri,
            'redirect_host'         => $redirect_host,
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => $code_challenge_method,
            'state'                 => $state,
            'scope'                 => $scope,
            'resource'              => $resource_indicator,
            'access_level'          => \Royal_MCP\MCP\Support\Access_Levels::for_client( $client_id ),
            'can_set_access'        => current_user_can( \Royal_MCP\Admin\Settings_Page::admin_capability() ), // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability()
            'user_display_name'     => $current_user->display_name,
            'site_name'             => $site_name,
            'nonce'                 => wp_create_nonce( self::consent_nonce_action( $client_id, $redirect_uri ) ),
            'form_action'           => self::authorize_page_url(),
        ];

        // Load the consent template.
        include ROYAL_MCP_PLUGIN_DIR . 'templates/admin/authorize.php';
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /* ------------------------------------------------------------------
     *  POST /authorize  — Process consent
     * ----------------------------------------------------------------*/

    private function authorize_post() {
        $redirect_uri          = isset( $_POST['redirect_uri'] ) && is_string( $_POST['redirect_uri'] ) ? Token_Store::sanitize_redirect_uri( wp_unslash( $_POST['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- sanitize_redirect_uri() is the sanitizer registration stores with; the nonce is bound to this value and checked next
        $client_id             = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to this value and checked next
        $this->authorize_client_id = $client_id;

        // Verify the nonce, which is bound to the client and return address the consent screen showed.
        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, self::consent_nonce_action( $client_id, $redirect_uri ) ) ) {
            $this->log_event( 'invalid_request', 'CSRF nonce verification failed at /authorize (POST).', 403 );
            wp_die(
                esc_html__( 'Security check failed. Please try again.', 'royal-mcp' ),
                esc_html__( 'Authorization Error', 'royal-mcp' ),
                [ 'response' => 403 ]
            );
        }

        $code_challenge        = isset( $_POST['code_challenge'] ) ? sanitize_text_field( wp_unslash( $_POST['code_challenge'] ) ) : '';
        $code_challenge_method = isset( $_POST['code_challenge_method'] ) ? sanitize_text_field( wp_unslash( $_POST['code_challenge_method'] ) ) : '';
        $state                 = self::state_param( $_POST['state'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- state_param() unslashes and validates
        $scope                 = self::granted_scope( $_POST['scope'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- granted_scope() keeps only advertised scope names
        $resource_indicator    = self::requested_resource( $_POST['resource'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- requested_resource() unslashes, sanitizes and checks it against this site's own resources
        $action                = isset( $_POST['authorize_action'] ) ? sanitize_text_field( wp_unslash( $_POST['authorize_action'] ) ) : '';

        // User denied. Send them back only to an address registered for a known client.
        if ( 'deny' === $action ) {
            $deny_client = Token_Store::get_client( $client_id );
            if ( ! $deny_client || '' === $redirect_uri || ! Token_Store::validate_redirect_uri( $redirect_uri, $deny_client ) ) {
                $this->log_event( 'invalid_request', 'Deny at /authorize (POST) with an unknown client or redirect_uri.', 400 );
                wp_die( esc_html__( 'Sign-in cancelled. The application or its return address is not registered on this site, so you were not sent back to it.', 'royal-mcp' ), '', [ 'response' => 400 ] );
            }
            $this->authorize_error( $redirect_uri, $state, 'access_denied', 'The user denied the authorization request.' );
        }

        // Must be logged in and allowed to connect AI clients; checked before the client is looked up.
        if ( ! is_user_logged_in() ) {
            $this->log_event( 'unauthorized', 'Authorize POST received without an authenticated WP user session.', 401 );
            wp_die( esc_html__( 'Not authenticated.', 'royal-mcp' ), '', [ 'response' => 401 ] );
        }
        if ( ! \Royal_MCP\MCP\Support\Route_Roles::connect_allowed() ) {
            $this->log_event( 'connect_role_refused', 'Authorize POST from a user who may not connect AI clients.', 403 );
            wp_die( esc_html__( 'Your account is not allowed to connect AI clients to this site. Ask a site administrator.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }

        // Validate client still exists. Its client information document is read
        // again when the cached copy has expired since the consent screen.
        $client = $this->resolve_authorize_client( $client_id );
        if ( ! $client ) {
            $this->log_event( 'invalid_client', 'Unknown client_id at /authorize (POST).', 400 );
            $message = 'disabled' === Token_Store::cimd_failure_reason() ? $this->unknown_client_message( $client_id, 'disabled' ) : __( 'Unknown client.', 'royal-mcp' );
            wp_die( esc_html( $message ), '', [ 'response' => 400 ] );
        }

        // Second-line pending-approval check. The GET path already blocks
        // pending clients, but a client that got approved mid-flow between
        // GET + POST would slip through without this check.
        if ( Token_Store::is_pending_approval( $client ) ) {
            $this->log_event( 'client_pending_approval', 'Authorize POST attempted on client awaiting admin approval.', 403 );
            wp_die( esc_html__( 'This client is still waiting for site-owner approval.', 'royal-mcp' ), '', [ 'response' => 403 ] );
        }

        // Validate redirect_uri again.
        if ( empty( $redirect_uri ) || ! Token_Store::validate_redirect_uri( $redirect_uri, $client ) ) {
            $this->log_event( 'invalid_redirect_uri', 'Invalid or missing redirect_uri at /authorize (POST).', 400 );
            wp_die( esc_html__( 'Invalid redirect URI.', 'royal-mcp' ), '', [ 'response' => 400 ] );
        }

        if ( null === $resource_indicator ) {
            $this->log_event( 'invalid_target', 'Authorize POST named a resource this server does not serve.', 400 );
            $this->authorize_error( $redirect_uri, $state, 'invalid_target', 'The requested resource is not served by this authorization server.' );
        }

        if ( empty( $code_challenge ) || 'S256' !== $code_challenge_method ) {
            $this->authorize_error( $redirect_uri, $state, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.' );
        }

        // Access level picked on the consent screen: only someone who may manage Royal MCP
        // sets it (it applies to every user of this client, as on the Connections page).
        $picked = isset( $_POST['access_level'] ) ? sanitize_text_field( wp_unslash( $_POST['access_level'] ) ) : '';
        if ( '' !== $picked && in_array( $picked, \Royal_MCP\MCP\Support\Access_Levels::LEVELS, true )
            && current_user_can( \Royal_MCP\Admin\Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability()
            $prior_level = \Royal_MCP\MCP\Support\Access_Levels::for_client( $client_id );
            $level_saved = false;
            if ( $picked !== $prior_level || \Royal_MCP\MCP\Support\Access_Levels::is_inherited( $client_id ) ) {
                try {
                    \Royal_MCP\MCP\Support\Access_Levels::set_client( $client_id, $picked );
                    $level_saved = true;
                } catch ( \InvalidArgumentException $e ) {
                    $level_saved = false;
                }
            }
            if ( $level_saved ) {
                global $wpdb;
                $who = wp_get_current_user();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct insert to the logs table.
                $wpdb->insert(
                    $wpdb->prefix . 'royal_mcp_logs',
                    [
                        'mcp_server'    => 'OAuth Server',
                        'action'        => 'oauth:set_client_access',
                        'request_data'  => wp_json_encode( [ 'user_id' => (int) $who->ID, 'user_login' => $who->user_login, 'client_id' => $client_id, 'where' => 'consent screen' ] ),
                        'response_data' => wp_json_encode( [ 'previous' => $prior_level, 'next' => $picked ] ),
                        'status'        => 'success',
                    ],
                    [ '%s', '%s', '%s', '%s', '%s' ]
                );
            }
        }

        // Generate authorization code.
        $code = bin2hex( random_bytes( 32 ) );

        $saved = Token_Store::store_auth_code( $code, [
            'user_id'               => get_current_user_id(),
            'client_id'             => $client_id,
            'redirect_uri'          => $redirect_uri,
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => $code_challenge_method,
            'scope'                 => $scope,
            'resource'              => (string) $resource_indicator,
        ] );
        if ( ! $saved ) {
            $this->authorize_error( $redirect_uri, $state, 'server_error', 'The authorization could not be saved. Try again.' );
        }

        // Redirect back to the client with the code.
        $redirect = self::build_authorize_redirect_url(
            $redirect_uri,
            [
                'code'  => $code,
                'state' => $state,
            ],
            $client_id
        );

        $this->log_event( 'code_issued', 'Authorization code issued; redirecting to client callback.', 302, 'success' );

        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- OAuth callback URI is external (e.g. claude.ai).
        wp_redirect( $redirect );
        exit;
    }

    /* ------------------------------------------------------------------
     *  POST /token  — Token exchange
     * ----------------------------------------------------------------*/

    private function token( $request_method = 'GET' ) {
        // OAuth token endpoint — external MCP clients cannot provide WP nonces.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( 'POST' !== $request_method ) {
            $this->json_error( 'invalid_request', 'POST method required.', 405 );
        }

        // Parse form-encoded body (standard OAuth).
        $grant_type = isset( $_POST['grant_type'] ) ? sanitize_text_field( wp_unslash( $_POST['grant_type'] ) ) : '';

        // A registered client is checked against its own issuance budget only, so
        // refused requests from other callers at the same address never hold up
        // its code exchange or refresh. A request naming no registered client is
        // refused early once the address has used up its failure budget.
        // The issuance budgets are checked before a code or refresh token is used,
        // so a 429 never uses one up: one per client and user (so one user cannot
        // use up another's), and a larger one per client.
        $limit_client = $this->request_client_id();
        $known_client = '' !== $limit_client && Token_Store::get_client( $limit_client );
        if ( $known_client ) {
            $grant_row = null;
            if ( 'authorization_code' === $grant_type && isset( $_POST['code'] ) && is_string( $_POST['code'] ) ) {
                $grant_row = Token_Store::peek_auth_code( sanitize_text_field( wp_unslash( $_POST['code'] ) ) );
            } elseif ( 'refresh_token' === $grant_type && isset( $_POST['refresh_token'] ) && is_string( $_POST['refresh_token'] ) ) {
                $grant_row = Token_Store::peek_refresh_token( sanitize_text_field( wp_unslash( $_POST['refresh_token'] ) ) );
            }
            $wait = 0;
            if ( is_array( $grant_row ) && hash_equals( (string) $grant_row['client_id'], $limit_client ) ) {
                $wait = max(
                    Rate_Limit::blocked_for( self::issuance_bucket( $limit_client, (int) $grant_row['user_id'] ), 'token_ok' ),
                    Rate_Limit::blocked_for( 'oauth-token-client:' . $limit_client, 'token_client' )
                );
            } else {
                // No live code or refresh token of this client: guesses wait once the address's failure budget is spent.
                $wait = Rate_Limit::blocked_for( 'oauth-fail:' . $this->limit_ip(), 'failure' );
            }
        } else {
            $wait = Rate_Limit::blocked_for( 'oauth-fail:' . $this->limit_ip(), 'failure' );
        }
        if ( $wait > 0 ) {
            $this->rate_limited( $wait );
        }

        switch ( $grant_type ) {
            case 'authorization_code':
                $this->token_authorization_code();
                break;

            case 'refresh_token':
                $this->token_refresh();
                break;

            default:
                $this->json_error( 'unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token.', 400 );
        }
    }

    /**
     * Exchange an authorization code for tokens.
     */
    private function token_authorization_code() {
        $code          = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $redirect_uri  = isset( $_POST['redirect_uri'] ) && is_string( $_POST['redirect_uri'] ) ? Token_Store::sanitize_redirect_uri( wp_unslash( $_POST['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_redirect_uri() is the sanitizer registration stores with
        $client_id     = $this->request_client_id();
        $code_verifier = isset( $_POST['code_verifier'] ) ? sanitize_text_field( wp_unslash( $_POST['code_verifier'] ) ) : '';

        if ( empty( $code ) || empty( $client_id ) || empty( $code_verifier ) || empty( $redirect_uri ) ) {
            $this->json_error( 'invalid_request', 'Missing required parameters: code, client_id, code_verifier, redirect_uri.', 400 );
        }

        // A resource this server does not serve is refused before the code is used.
        $req_resource = self::requested_resource( $_POST['resource'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- requested_resource() unslashes, sanitizes and checks it
        if ( null === $req_resource ) {
            $this->log_event( 'invalid_target', 'Token request named a resource this server does not serve.', 400 );
            $this->json_error( 'invalid_target', 'The requested resource is not served by this authorization server.', 400 );
        }

        // A confidential client authenticates before its code is used, so a refused secret
        // leaves the code usable. Only a caller holding a live code of this client gets here.
        $authenticated = false;
        $peek          = Token_Store::peek_auth_code( $code );
        if ( is_array( $peek ) && hash_equals( (string) $peek['client_id'], $client_id ) ) {
            $pre_client = Token_Store::get_client( $client_id );
            if ( $pre_client && 'client_secret_post' === ( $pre_client['token_endpoint_auth_method'] ?? 'none' ) ) {
                $this->authenticate_client( $pre_client );
                $authenticated = true;
            }
        }

        // Consume the code (single-use).
        $code_data = Token_Store::consume_auth_code( $code );
        if ( ! $code_data ) {
            $this->json_error( 'invalid_grant', 'Authorization code is invalid, expired, or already used.', 400 );
        }

        // Validate client_id.
        if ( ! hash_equals( $code_data['client_id'], $client_id ) ) {
            $this->json_error( 'invalid_grant', 'client_id mismatch.', 400 );
        }

        // Validate redirect_uri (must match exactly).
        if ( $redirect_uri !== $code_data['redirect_uri'] ) {
            $this->json_error( 'invalid_grant', 'redirect_uri mismatch.', 400 );
        }

        // Verify PKCE.
        if ( ! PKCE::verify( $code_verifier, $code_data['code_challenge'] ) ) {
            $this->json_error( 'invalid_grant', 'PKCE verification failed.', 400 );
        }

        // Refresh CIMD metadata for URL-shaped client_ids. Idempotent no-op
        // for standard dynamic-registration client_ids.
        Token_Store::resolve_cimd_client( $client_id );

        // Authenticate confidential clients.
        $client = Token_Store::get_client( $client_id );
        if ( ! $authenticated && $client && 'client_secret_post' === ( $client['token_endpoint_auth_method'] ?? 'none' ) ) {
            $this->authenticate_client( $client );
        }

        // The account that approved the request must still exist and still be allowed to connect.
        if ( ! \Royal_MCP\MCP\Support\Route_Roles::is_site_user( (int) $code_data['user_id'] )
            || ! \Royal_MCP\MCP\Support\Route_Roles::connect_allowed( (int) $code_data['user_id'] ) ) {
            $this->log_event( 'code_user_not_allowed', 'An authorization code was presented for an account that no longer exists or may no longer connect.', 400 );
            $this->json_error( 'invalid_grant', 'Authorization code is invalid or expired.', 400 );
        }

        // The token is bound to this site (RFC 8707): to the resource the authorization
        // named, or else to the one named now (both are already checked as this site's).
        $code_resource = (string) ( $code_data['resource'] ?? '' );
        $bound         = '' !== $code_resource ? $code_resource : (string) $req_resource;

        // Issue tokens.
        $tokens = Token_Store::create_token_pair( $client_id, $code_data['user_id'], $code_data['scope'] ?? '', $bound );
        if ( '' !== $bound ) {
            $tokens['resource'] = $bound;
            $this->log_event( 'resource_indicator', 'token resource=' . $bound, 200, 'success' );
        }

        $this->log_event( 'token_issued', 'Access + refresh tokens issued via authorization_code grant.', 200, 'success' );
        $this->count_issuance( $client_id, (int) $code_data['user_id'] );
        // A metadata document a signed-in user approved: its later fetch failures may change what the site advertises.
        if ( Token_Store::is_cimd_client( $client_id ) ) {
            Token_Store::mark_cimd_known_good( $client_id );
        }

        $this->json_response( $tokens, 200, [ 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache' ] );
    }

    /**
     * Refresh an access token.
     */
    private function token_refresh() {
        $refresh_token = isset( $_POST['refresh_token'] ) ? sanitize_text_field( wp_unslash( $_POST['refresh_token'] ) ) : '';
        $client_id     = $this->request_client_id();

        if ( empty( $refresh_token ) || empty( $client_id ) ) {
            $this->json_error( 'invalid_request', 'Missing required parameters: refresh_token, client_id.', 400 );
        }

        // The token must belong to the client named here before anything else is checked:
        // otherwise nothing changes. A wrong client id and an unknown token get the same
        // invalid_grant, and the client secret is never looked at without a live token.
        $client = Token_Store::get_client( $client_id );
        $peek   = Token_Store::peek_refresh_token( $refresh_token );
        if ( ! $peek || ! hash_equals( (string) $peek['client_id'], $client_id ) ) {
            $this->json_error( 'invalid_grant', 'Refresh token is invalid, expired, or revoked.', 400 );
        }
        if ( ! $client || Token_Store::is_pending_approval( $client ) ) {
            $this->json_error( 'invalid_grant', 'Refresh token is invalid, expired, or revoked.', 400 );
        }
        // Then a confidential client authenticates, before the refresh token is used.
        if ( 'client_secret_post' === ( $client['token_endpoint_auth_method'] ?? 'none' ) ) {
            $this->authenticate_client( $client );
        }

        // A resource this server does not serve is refused before the token is used.
        $req_resource = self::requested_resource( $_POST['resource'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- requested_resource() unslashes, sanitizes and checks it
        if ( null === $req_resource ) {
            $this->log_event( 'invalid_target', 'Refresh named a resource this server does not serve.', 400 );
            $this->json_error( 'invalid_target', 'The requested resource is not served by this authorization server.', 400 );
        }

        // Consume the refresh token (rotation: it stops working after a short grace window).
        $reused     = false;
        $token_data = Token_Store::consume_refresh_token( $refresh_token, $reused );
        if ( ! $token_data ) {
            if ( $reused ) {
                $this->log_event( 'refresh_token_reused', 'A refresh token was presented again after it was used; every token of that connection was revoked.', 400 );
            }
            $this->json_error( 'invalid_grant', 'Refresh token is invalid, expired, or revoked.', 400 );
        }

        // Validate client_id (timing-safe).
        if ( ! hash_equals( $token_data['client_id'], $client_id ) ) {
            $this->json_error( 'invalid_grant', 'client_id mismatch.', 400 );
        }

        // The account must still exist and still be allowed to connect AI clients.
        if ( ! \Royal_MCP\MCP\Support\Route_Roles::is_site_user( (int) $token_data['user_id'] )
            || ! \Royal_MCP\MCP\Support\Route_Roles::connect_allowed( (int) $token_data['user_id'] ) ) {
            Connection_Status::record( $client_id, (int) $token_data['user_id'], \Royal_MCP\MCP\Support\Route_Roles::is_site_user( (int) $token_data['user_id'] ) ? 'not_allowed' : 'user_removed' );
            Token_Store::revoke_connection( $client_id, (int) $token_data['user_id'] );
            $this->log_event( 'refresh_user_not_allowed', 'A refresh token was presented for an account that no longer exists or may no longer connect; the connection was revoked.', 400 );
            $this->json_error( 'invalid_grant', 'Refresh token is invalid, expired, or revoked.', 400 );
        }

        // A refresh keeps the resource the tokens were bound to.
        $bound = (string) ( $token_data['resource'] ?? '' );
        if ( '' === $bound ) {
            $bound = (string) $req_resource;
        }

        // Issue new token pair.
        $tokens = Token_Store::create_token_pair( $client_id, (int) $token_data['user_id'], $token_data['scope'] ?? '', $bound );
        if ( '' !== $bound ) {
            $tokens['resource'] = $bound;
        }
        // A revocation that landed while this refresh was running covers the new pair too.
        if ( Token_Store::token_is_revoked( (int) $token_data['id'] ) ) {
            Token_Store::revoke_connection( $client_id, (int) $token_data['user_id'] );
            $this->log_event( 'refresh_after_revoke', 'The connection was revoked while a refresh was in progress; the new tokens were revoked too.', 400 );
            $this->json_error( 'invalid_grant', 'Refresh token is invalid, expired, or revoked.', 400 );
        }

        $this->log_event( 'token_refreshed', 'Access + refresh tokens rotated via refresh_token grant.', 200, 'success' );
        $this->count_issuance( $client_id, (int) $token_data['user_id'] );

        $this->json_response( $tokens, 200, [ 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache' ] );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /* ------------------------------------------------------------------
     *  POST /revoke  — Token revocation (RFC 7009)
     * ----------------------------------------------------------------*/

    /**
     * Revoke the grant behind an access or refresh token.
     *
     * Answers 200 whether or not anything was revoked, so the endpoint cannot
     * be used to test whether a token exists. token_type_hint is accepted and
     * not needed: one lookup covers both kinds of token.
     */
    private function revoke( $request_method = 'GET' ) {
        // OAuth revocation endpoint — external MCP clients cannot provide WP nonces.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( 'POST' !== $request_method ) {
            header( 'Allow: POST, OPTIONS' );
            $this->json_error( 'invalid_request', 'POST method required.', 405 );
        }

        // An address that has used up its failure budget waits before any token or secret is checked.
        $blocked = Rate_Limit::blocked_for( 'oauth-fail:' . $this->limit_ip(), 'failure' );
        if ( $blocked > 0 ) {
            $this->rate_limited( $blocked );
        }

        $token     = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $client_id = $this->request_client_id();

        if ( '' === $token ) {
            $this->json_error( 'invalid_request', 'Missing required parameter: token.', 400 );
        }

        // A client that authenticates with a secret at the token endpoint
        // must do the same here. An unknown client id fails the same way
        // (RFC 6749 section 5.2: invalid_client covers an unknown client), so a
        // confidential client and an unknown one get the same answer. A token
        // whose client is gone (a cleared static client id) stays revocable by its holder.
        $authenticated = false;
        if ( '' !== $client_id ) {
            $client = Token_Store::get_client( $client_id );
            $owner  = $client ? null : Token_Store::token_client( $token );
            $orphan = null !== $owner && hash_equals( $owner, $client_id );
            if ( ! $orphan && ( ! $client || 'client_secret_post' === ( $client['token_endpoint_auth_method'] ?? 'none' ) ) ) {
                $client_secret = $this->presented_client_secret( $client_id );
                $secret_result = $client ? $this->check_client_secret( $client, $client_secret ) : 'bad';
                if ( 'blocked' === $secret_result ) {
                    $this->rate_limited( $this->secret_wait );
                }
                if ( 'ok' !== $secret_result ) {
                    $this->log_event( 'revoke_client_auth_failed', 'Revocation request with an unknown client, or a missing or wrong client secret; nothing was revoked.', 401 );
                    $this->json_error( 'invalid_client', 'Client authentication failed.', 401 );
                }
                $authenticated = true;
            }
        }

        $revoked = Token_Store::revoke_by_token( $token, $client_id, $authenticated );

        if ( $revoked > 0 ) {
            $this->log_event( 'token_revoked', 'Access and refresh tokens revoked at the client\'s request.', 200, 'success' );
        } else {
            // A request that matches nothing counts against the address's failure budget.
            $wait = $this->count_failure();
            if ( $wait > 0 ) {
                $this->rate_limited( $wait );
            }
            $this->log_event( 'revoke_no_match', 'Revocation request did not match a live token for this client.', 200, 'success' );
        }

        $this->json_response( new \stdClass(), 200 );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /* ------------------------------------------------------------------
     *  Helpers
     * ----------------------------------------------------------------*/

    /**
     * Send a JSON response and exit.
     *
     * Default policy: no-store, to defeat aggressive edge caches (CDN, host-
     * level fastcgi cache, generic reverse proxies) that would otherwise key
     * cache by URL only and serve a stale 4xx response to subsequent requests
     * of any method.
     * Discovery/metadata endpoints opt-in to public caching by passing their
     * own Cache-Control header in $extra_headers.
     */
    private function json_response( $data, $status = 200, $extra_headers = [] ) {
        status_header( $status );
        header( 'Content-Type: application/json; charset=utf-8' );

        if ( ! isset( $extra_headers['Cache-Control'] ) ) {
            header( 'Cache-Control: no-store, no-cache, must-revalidate' );
            header( 'Pragma: no-cache' );
        }

        foreach ( $extra_headers as $key => $value ) {
            header( $key . ': ' . $value );
        }
        echo wp_json_encode( $data );
        exit;
    }

    /**
     * Send an OAuth error response and exit.
     */
    private function json_error( $error, $description, $status = 400 ) {
        // Refused token and revocation requests share one budget per address;
        // once it is used up, further refusals answer 429 instead.
        if ( (int) $status >= 400 && 429 !== (int) $status ) {
            $wait = $this->count_failure();
            if ( $wait > 0 ) {
                $this->rate_limited( $wait );
            }
        }
        $this->log_event( $error, $description, $status );

        $this->json_response(
            [
                'error'             => $error,
                'error_description' => $description,
            ],
            $status,
            // A client that authenticated with the Authorization header is told the scheme (RFC 6749 section 5.2).
            401 === (int) $status && $this->basic_credentials()['sent'] ? [ 'WWW-Authenticate' => 'Basic realm="Royal MCP"' ] : []
        );
    }

    /**
     * Log an OAuth event to the royal_mcp_logs table.
     *
     * STRICT SAFELIST: this method only logs values that are already public
     * (client_id is in URLs, grant_type is a fixed enum, our code strings
     * are hardcoded) plus request metadata: the IP, a trimmed UA, and the
     * request path with public query keys only (loggable_uri()). If a future change needs more context, expand this
     * safelist deliberately — DO NOT add the raw POST body, authorization
     * code, code_verifier, client_secret, refresh_token, or access_token
     * here under any circumstance. These are credentials in flight and
     * must never reach the logs table.
     *
     * @param string $code        Short machine-readable code (error name or success verb).
     * @param string $description Human-readable message.
     * @param int    $http_status HTTP status code returned to the client.
     * @param string $log_status  'error' (default) or 'success'.
     */
    private function log_event( $code, $description, $http_status, $log_status = 'error' ) {
        global $wpdb;

        // The Connection Doctor's own registration probe is not a client: not logged.
        if ( \Royal_MCP\Admin\Connection_Doctor::is_probe_request() ) {
            return;
        }

        // Read public OAuth identifiers from POST first (token/register/authorize-POST),
        // fall back to GET (authorize-GET). Avoid $_REQUEST — its contents depend on PHP's
        // request_order config and can include $_COOKIE on some hosts.
        $client_id     = $this->log_pick_param( 'client_id' );
        $grant_type    = $this->log_pick_param( 'grant_type' );
        $response_type = $this->log_pick_param( 'response_type' );

        $ip     = $this->get_client_ip();
        $status = 'success' === $log_status ? 'success' : 'error';
        $table  = $wpdb->prefix . 'royal_mcp_logs';

        // Errors, and the anonymous discovery notes, are written once per address,
        // endpoint, code and registered client in each window; repeats raise the
        // entry's count. A client id that is not registered, and every 429, do not
        // start an entry of their own. Past a site-wide number of new entries per
        // window, repeats from every address share one entry per endpoint and code.
        $collapse = 'error' === $status || in_array( $code, [ 'prm_served', 'resource_indicator', 'revoke_no_match' ], true );
        $overflow = false;
        if ( $collapse ) {
            $group    = ( 'rate_limit' !== $code && '' !== $client_id && Token_Store::get_client( $client_id ) ) ? $client_id : '';
            $seen_key = 'royal_mcp_oauth_logged_' . md5( Rate_Limit::address( $ip ) . '|' . $this->current_action . '|' . $code . '|' . $group );
            $seen     = \Royal_MCP\MCP\Support\Durable::get( $seen_key );
            if ( ! is_array( $seen ) ) {
                list( $new_rows ) = Rate_Limit::increment( 'oauth-log-rows', self::LOG_COLLAPSE_WINDOW );
                if ( $new_rows > self::LOG_NEW_ROWS_MAX ) {
                    $overflow = true;
                    $seen_key = 'royal_mcp_oauth_logged_' . md5( 'overflow|' . $this->current_action . '|' . $code );
                    $seen     = \Royal_MCP\MCP\Support\Durable::get( $seen_key );
                }
            }
            if ( is_array( $seen ) && ! empty( $seen['id'] ) ) {
                $seen['count'] = (int) ( $seen['count'] ?? 1 ) + 1;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- our own logs table
                $row = $wpdb->get_var( $wpdb->prepare( "SELECT response_data FROM `{$table}` WHERE id = %d", (int) $seen['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix
                if ( null !== $row ) {
                    $meta           = json_decode( (string) $row, true );
                    $meta           = is_array( $meta ) ? $meta : [];
                    $meta['repeat'] = $seen['count'];
                    // The entry's time moves to the latest repeat, on the database clock the table's default uses.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own logs table, name from $wpdb->prefix
                    $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET response_data = %s, timestamp = NOW() WHERE id = %d", wp_json_encode( $meta ), (int) $seen['id'] ) );
                    \Royal_MCP\MCP\Support\Durable::set( $seen_key, $seen, self::LOG_COLLAPSE_WINDOW ); // log collapse window
                    return;
                }
            }
        }

        $request_meta = [
            'method'        => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '',
            'uri'           => self::loggable_uri( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- loggable_uri() keeps only the path and allowed keys, sanitized
            'ip'            => $overflow ? 'many' : $ip,
            'user_agent'    => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, self::LOG_UA_MAX ) : '',
            'client_id'     => substr( $client_id, 0, 255 ),
            'grant_type'    => substr( $grant_type, 0, 40 ),
            'response_type' => substr( $response_type, 0, 40 ),
        ];

        $response_meta = [
            'http_status' => (int) $http_status,
            'code'        => $code,
            'description' => $description,
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct insert is intentional; this is the logs table.
        $wpdb->insert(
            $table,
            [
                'mcp_server'    => 'OAuth Server',
                'action'        => 'oauth:' . $this->current_action,
                'request_data'  => wp_json_encode( $request_meta ),
                'response_data' => wp_json_encode( $response_meta ),
                'status'        => $status,
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );
        if ( $collapse && $wpdb->insert_id ) {
            \Royal_MCP\MCP\Support\Durable::set( $seen_key, [ 'id' => (int) $wpdb->insert_id, 'count' => 1 ], self::LOG_COLLAPSE_WINDOW ); // log collapse window
        }
    }

    /** Seconds during which a repeated OAuth error raises the count of its first entry. */
    const LOG_COLLAPSE_WINDOW = 600;

    /** New collapsed OAuth entries the whole site may start per collapse window. */
    const LOG_NEW_ROWS_MAX = 200;

    /** Longest user agent kept in an Activity Log entry. */
    const LOG_UA_MAX = 200;

    /** Query keys whose values are public identifiers and may be kept in a log entry. */
    const LOG_QUERY_KEYS = [ 'response_type', 'client_id', 'scope', 'code_challenge_method', 'resource', 'token_type_hint', 'royal_mcp_oauth' ];

    /**
     * The request address as logged: the path, the values of public query keys
     * only, and the names (never values) of any other keys.
     *
     * @param string $raw Raw REQUEST_URI.
     * @return string
     */
    public static function loggable_uri( $raw ) {
        $raw  = is_string( $raw ) ? $raw : '';
        $path = (string) wp_parse_url( $raw, PHP_URL_PATH );
        $path = substr( sanitize_text_field( $path ), 0, 255 );
        $qs   = (string) wp_parse_url( $raw, PHP_URL_QUERY );
        if ( '' === $qs ) {
            return $path;
        }
        $args = [];
        wp_parse_str( $qs, $args );
        $kept    = [];
        $omitted = [];
        foreach ( $args as $k => $v ) {
            $k = (string) $k;
            if ( in_array( $k, self::LOG_QUERY_KEYS, true ) && is_string( $v ) ) {
                $kept[ $k ] = substr( sanitize_text_field( $v ), 0, 255 );
            } else {
                $name = sanitize_key( $k );
                if ( '' !== $name && count( $omitted ) < 20 ) {
                    $omitted[] = $name;
                }
            }
        }
        foreach ( $omitted as $name ) {
            $kept[ $name ] = '-';
        }
        return $path . ( $kept ? '?' . http_build_query( $kept, '', '&', PHP_QUERY_RFC3986 ) : '' );
    }

    /**
     * Read a public OAuth identifier from $_POST or $_GET (POST wins).
     * Used only by log_event() for fields we already treat as non-secret
     * (client_id, grant_type, response_type). Never use for secrets.
     */
    private function log_pick_param( $key ) {
        if ( 'client_id' === $key && in_array( $this->current_action, [ 'token', 'revoke' ], true ) ) {
            return $this->request_client_id();
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- OAuth endpoints are intentionally nonceless; logged values are public identifiers.
        if ( isset( $_POST[ $key ] ) ) {
            return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
        }
        if ( isset( $_GET[ $key ] ) ) {
            return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
        return '';
    }

    /** Transient prefix (plus md5 of the client) that holds back a second "PKCE parameters missing" entry for that client within the window. */
    const PKCE_MISSING_NOTE_KEY = 'royal_mcp_pkce_missing_noted_';

    /** Most "PKCE parameters missing" entries the whole site writes per window. */
    const PKCE_MISSING_NOTES_MAX = 20;

    /**
     * Write one Activity Log entry per client per window (at most 20 site-wide) when a registered client's sign-in request
     * arrives without its PKCE parameters, pointing the site owner to the Connection Doctor.
     *
     * @param bool $no_challenge Whether code_challenge was missing.
     * @param bool $no_method    Whether code_challenge_method was missing.
     */
    private function note_pkce_missing( $no_challenge, $no_method ) {
        $key = self::PKCE_MISSING_NOTE_KEY . md5( (string) $this->authorize_client_id );
        if ( false !== \Royal_MCP\MCP\Support\Durable::get( $key ) ) {
            return;
        }
        $window = max( 60, (int) apply_filters( 'royal_mcp_pkce_missing_log_window', 6 * HOUR_IN_SECONDS ) );
        list( $written ) = Rate_Limit::increment( 'pkce-missing-notes', $window );
        if ( $written > self::PKCE_MISSING_NOTES_MAX ) {
            return;
        }
        \Royal_MCP\MCP\Support\Durable::set( $key, time(), $window ); // one entry per client per window
        $missing = implode( ' and ', array_filter( [ $no_challenge ? 'code_challenge' : '', $no_method ? 'code_challenge_method' : '' ] ) );
        $this->log_event( 'pkce_params_missing', 'Sign-in request arrived without ' . $missing . '. If the AI app sends them, the host or a firewall may be removing them: run the Connection Doctor on the Royal MCP dashboard.', 302 );
    }

    /**
     * Redirect to the client with an error (authorize endpoint).
     */
    private function authorize_error( $redirect_uri, $state, $error, $description ) {
        // Log every authorize-error redirect; the client (e.g. claude.ai) sees this
        // as a query string but our server otherwise has no record of it.
        $this->log_event( $error, $description, empty( $redirect_uri ) || $this->error_page_only ? 400 : 302 );

        if ( empty( $redirect_uri ) || $this->error_page_only ) {
            wp_die( esc_html( $description ), esc_html__( 'Authorization Error', 'royal-mcp' ), [ 'response' => 400 ] );
        }

        $redirect = self::build_authorize_redirect_url(
            $redirect_uri,
            [
                'error'             => $error,
                'error_description' => $description,
                'state'             => $state,
            ],
            $this->authorize_client_id
        );

        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- OAuth error redirect to client's registered callback URI.
        wp_redirect( $redirect );
        exit;
    }

    /** Set when an authorize error must be shown on the page instead of sent to the client. */
    private $error_page_only = false;

    /**
     * Whether an authorize error raised before consent may be sent to this redirect URI:
     * it must be one of the client's registered URIs exactly, and the client must be
     * approved, i.e. active and either the site owner's own static client, approved
     * through the approval queue, or already authorized by a signed-in user.
     *
     * @param string $redirect_uri Redirect URI from the request (already validated).
     * @param array  $client       Client record from Token_Store::get_client().
     * @return bool
     */
    public static function may_redirect_errors_to( $redirect_uri, array $client ) {
        if ( 'active' !== ( $client['status'] ?? 'active' ) ) {
            return false;
        }
        $registered = isset( $client['redirect_uris'] ) && is_array( $client['redirect_uris'] ) ? $client['redirect_uris'] : [];
        if ( ! empty( $client['is_static'] ) ) {
            if ( empty( $registered ) ) {
                $registered = Token_Store::static_default_redirect_uris();
            }
        } else {
            $settings = get_option( 'royal_mcp_settings', [] );
            $approved = ( is_array( $settings ) && ! empty( $settings['require_client_approval'] ) ) || ! empty( $client['last_authorized_at'] );
            if ( ! $approved ) {
                return false;
            }
        }
        return in_array( (string) $redirect_uri, array_map( 'strval', $registered ), true );
    }

    /**
     * Nonce action of the consent form, bound to the client and the redirect URI the
     * consent screen showed, so a nonce from one consent screen cannot approve another.
     *
     * @param string $client_id    Client id.
     * @param string $redirect_uri Redirect URI.
     * @return string
     */
    public static function consent_nonce_action( $client_id, $redirect_uri ) {
        return 'royal_mcp_authorize|' . md5( (string) $client_id . "\n" . (string) $redirect_uri );
    }

    /**
     * The scope granted for a request: the requested names this server advertises,
     * in the order asked; names it does not know are dropped. Nothing known asked
     * for means the default scope.
     *
     * @param mixed $raw Requested scope, still slashed.
     * @return string Space-separated scope.
     */
    public static function granted_scope( $raw ) {
        $supported = [ 'mcp:full' ];
        $asked     = is_string( $raw ) ? preg_split( '/\s+/', trim( wp_unslash( $raw ) ) ) : [];
        $kept      = array_values( array_unique( array_intersect( (array) $asked, $supported ) ) );
        return $kept ? implode( ' ', $kept ) : $supported[0];
    }

    /** Budget bucket of wrong secrets presented for one client. */
    public static function secret_bucket( $client_id ) {
        return 'oauth-secret:' . md5( (string) $client_id );
    }

    /**
     * Check a client secret against the client's own wrong-secret budget: 'blocked' when
     * the budget is spent (the secret is not looked at), 'bad' for a wrong secret (counted),
     * 'ok' for the right one. Keyed by client, so callers at a shared address cannot lock
     * a client out, and only callers that already reach the secret check can spend it.
     *
     * @param array  $client Client record.
     * @param string $secret Presented secret.
     * @return string ok | bad | blocked
     */
    private function check_client_secret( array $client, $secret ) {
        $bucket = self::secret_bucket( (string) ( $client['client_id'] ?? '' ) );
        $wait   = Rate_Limit::blocked_for( $bucket, 'secret' );
        if ( $wait > 0 ) {
            $this->secret_wait = $wait;
            return 'blocked';
        }
        if ( '' !== (string) $secret && Token_Store::verify_client_secret( $client, $secret ) ) {
            return 'ok';
        }
        Rate_Limit::hit( $bucket, 'secret' );
        return 'bad';
    }

    /** Seconds to wait set by check_client_secret() when it answers 'blocked'. */
    private $secret_wait = 0;

    /** The Authorization: Basic credentials of this request, once read. */
    private $basic = null;

    /**
     * The client credentials in an Authorization: Basic header. The header is read the way the
     * REST API reads it for the MCP endpoint, so the same server set-ups pass it on. Client id
     * and secret are form-encoded in it (RFC 6749 section 2.3.1). A header without a readable
     * client id and secret counts as none.
     *
     * @return array{sent: bool, id: string, secret: string} 'sent' is true for any Basic header.
     */
    private function basic_credentials() {
        if ( null !== $this->basic ) {
            return $this->basic;
        }
        $this->basic = [ 'sent' => false, 'id' => '', 'secret' => '' ];
        $headers     = ( new \WP_REST_Server() )->get_headers( wp_unslash( $_SERVER ) );
        $header      = isset( $headers['AUTHORIZATION'] ) && is_string( $headers['AUTHORIZATION'] ) ? trim( $headers['AUTHORIZATION'] ) : '';
        if ( 1 !== preg_match( '/^Basic(?:\s+(.*))?$/is', $header, $m ) ) {
            return $this->basic;
        }
        $this->basic['sent'] = true;
        $encoded             = trim( (string) ( $m[1] ?? '' ) );
        $pair                = '' !== $encoded && strlen( $encoded ) <= 8192 ? base64_decode( $encoded, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic credentials
        if ( ! is_string( $pair ) || false === strpos( $pair, ':' ) ) {
            return $this->basic;
        }
        list( $id, $secret ) = array_map( 'sanitize_text_field', array_map( 'urldecode', explode( ':', $pair, 2 ) ) );
        if ( '' !== $id && '' !== $secret ) {
            $this->basic['id']     = $id;
            $this->basic['secret'] = $secret;
        }
        return $this->basic;
    }

    /**
     * The client a token or revocation request names: client_id in the body, or else the one in
     * its Authorization: Basic header when that is a registered client with a secret. Any other
     * header, such as the one for a password-protected site, names no client.
     *
     * @return string
     */
    private function request_client_id() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- OAuth endpoints; clients cannot send WordPress nonces.
        $posted = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $id = '' === $posted ? $this->basic_credentials()['id'] : '';
        if ( '' === $id ) {
            return $posted;
        }
        $client = Token_Store::get_client( $id );
        return $client && 'none' !== ( $client['token_endpoint_auth_method'] ?? 'none' ) ? $id : '';
    }

    /**
     * The secret a client presents, from the request body or from its Authorization: Basic header.
     * One in both places is refused. A header that names anyone else, such as the one for a
     * password-protected site, is not this client's: only the body counts then.
     *
     * @param string $client_id The client the request names.
     * @return string
     */
    private function presented_client_secret( $client_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- OAuth endpoints; clients cannot send WordPress nonces.
        $posted = isset( $_POST['client_secret'] ) && is_string( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $basic = $this->basic_credentials();
        if ( '' === $basic['secret'] || ! hash_equals( (string) $client_id, $basic['id'] ) ) {
            return $posted;
        }
        if ( '' !== $posted ) {
            $this->json_error( 'invalid_request', 'Send the client secret once: in the request body or in the Authorization header, not in both.', 400 );
        }
        return $basic['secret'];
    }

    /**
     * Authenticate a confidential client at the token endpoint. Callers reach this only
     * with a live code or refresh token of the client. Wrong secrets count against the
     * client's own budget (429 once spent) and against the address failure budget.
     *
     * @param array $client Client record.
     */
    private function authenticate_client( array $client ) {
        $result = $this->check_client_secret( $client, $this->presented_client_secret( (string) ( $client['client_id'] ?? '' ) ) );
        if ( 'blocked' === $result ) {
            $this->rate_limited( $this->secret_wait );
        }
        if ( 'ok' !== $result ) {
            $this->json_error( 'invalid_client', 'Client authentication failed.', 401 );
        }
    }

    /**
     * Build an /authorize response redirect URL with the RFC 9207 `iss`
     * parameter automatically appended. Both the success path (code + state)
     * and the error path (error + error_description + state) route through
     * this helper so every /authorize response carries the issuer identifier
     * RFC 9207 requires.
     *
     * The `iss` value is sourced from the AS metadata document so it stays
     * in lock-step with `.well-known/oauth-authorization-server` — clients
     * that pinned to the metadata issuer at registration will match the
     * redirect without a separate discovery round-trip.
     *
     * The issuer is the one the client discovered: the namespace issuer for
     * clients registered at the namespace endpoints and for clients that
     * identify by a metadata document URL (they start from the endpoint's
     * protected-resource document), the site-root issuer otherwise.
     *
     * @param string $redirect_uri Client callback URI to append to.
     * @param array  $params       Response parameters (code/state, or error/state).
     * @param string $client_id    Client the response is for.
     * @return string The final redirect URL with iss appended.
     */
    public static function build_authorize_redirect_url( $redirect_uri, array $params, $client_id = '' ) {
        $params['iss'] = self::issuer_for_client( (string) $client_id );
        // add_query_arg() does not encode values, so each one is encoded here and
        // stays a single parameter.
        $encoded = [];
        foreach ( $params as $name => $value ) {
            $encoded[ $name ] = rawurlencode( is_scalar( $value ) ? (string) $value : '' );
        }
        return add_query_arg( $encoded, $redirect_uri );
    }

    /**
     * The client's `state`, which goes back to it unchanged. A value made of
     * printable ASCII (what OAuth allows) is kept exactly; anything else is
     * cleaned as plain text. Never printed without escaping or encoding.
     *
     * @param mixed $raw Value from the request, still slashed.
     * @return string
     */
    private static function state_param( $raw ) {
        if ( ! is_string( $raw ) ) {
            return '';
        }
        $state = wp_unslash( $raw );
        if ( strlen( $state ) <= 2048 && 1 === preg_match( '/^[\x20-\x7E]*$/', $state ) ) {
            return $state;
        }
        return sanitize_text_field( $state );
    }

    /**
     * The issuer a client discovered: the namespace issuer when it came to a sign-in
     * address only the namespace document advertises, or when it registered at the
     * namespace or identifies by a metadata document URL; the site-root issuer otherwise.
     */
    public static function issuer_for_client( $client_id ) {
        $namespace = self::namespace_issuer();
        if ( '' !== $namespace && self::$issuer_mark ) {
            return $namespace;
        }
        if ( '' !== $namespace && '' !== $client_id
            && Token_Store::is_namespace_client( $client_id ) ) {
            return $namespace;
        }
        $metadata = self::build_authorization_server_metadata();
        return $metadata['issuer'];
    }

    /**
     * Validate a redirect URI: HTTPS, http:// loopback, or a private-use app
     * scheme (RFC 8252). Shared with Token_Store so /register and /authorize
     * agree on what is acceptable.
     */
    private function is_valid_redirect_uri( $uri ) {
        return Token_Store::is_acceptable_redirect_uri( $uri );
    }

    /**
     * Get the client IP address. Delegates to the MCP-side resolver so both
     * OAuth-side and /mcp-side rate limits key off the same IP-resolution
     * policy — trusted-proxy allowlist for X-Forwarded-For, CF-Ray gate for
     * CF-Connecting-IP, REMOTE_ADDR fallback. This is the address rate
     * budgets count (limit_ip()); IPv6 addresses count by their /64.
     */
    private function limit_ip() {
        return Rate_Limit::address( $this->get_client_ip() );
    }

    /** Budget bucket of one user's tokens from one client. */
    private static function issuance_bucket( $client_id, $user_id ) {
        return 'oauth-token-ok:' . md5( (string) $client_id ) . ':' . (int) $user_id;
    }

    /** Count an issued token pair against the client-and-user and the client budgets. */
    private function count_issuance( $client_id, $user_id ) {
        Rate_Limit::hit( self::issuance_bucket( $client_id, $user_id ), 'token_ok' );
        Rate_Limit::hit( 'oauth-token-client:' . $client_id, 'token_client' );
    }

    /** The real client IP, as logged (see Server::resolve_client_ip()). */
    private function get_client_ip() {
        return \Royal_MCP\MCP\Support\Client_IP::resolve();
    }
}
