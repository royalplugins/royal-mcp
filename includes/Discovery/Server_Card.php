<?php
namespace Royal_MCP\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Public MCP Server Card manifest served at /.well-known/mcp/server-card.json.
 *
 * Complements the protocol-side tools/list (auth-gated) with a public discovery
 * document scanners like the Cloudflare Agent Readiness scanner, Vercel is-agentic,
 * and Chrome Lighthouse 13.3+ Agentic Browsing audit expect at a stable path.
 * No auth required — all fields are already discoverable elsewhere (endpoints,
 * protocol versions, category-level tool counts) so publishing them here is
 * pure signal to scanners, no new surface for attackers.
 *
 * Cached in a 5-minute transient to survive scanner hammering without
 * re-walking the tool registry on every request.
 */
class Server_Card {

    const CACHE_KEY = 'royal_mcp_server_card_json';
    const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

    /** Media type of a Server Card in the SEP-2127 shape. */
    const CARD_MEDIA_TYPE = 'application/mcp-server-card+json';

    /** JSON Schema the SEP-2127 card declares in its $schema member. */
    const CARD_SCHEMA = 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json';

    /** How long clients and caches may keep a discovery document, in seconds. */
    const PUBLIC_MAX_AGE = 3600;

    /**
     * REST callback registered against /royal-mcp/v1/discovery/server-card
     * (the card agent-readiness scanners read at /.well-known/mcp/server-card.json).
     */
    public static function handle_request( $request ) {
        return self::cacheable_response( self::build_or_cached(), $request, 'application/json; charset=utf-8' );
    }

    /**
     * REST callback for the SEP-2127 card, served at <mcp-url>/server-card.
     */
    public static function handle_card_request( $request ) {
        return self::cacheable_response( self::build_final(), $request, self::CARD_MEDIA_TYPE );
    }

    /**
     * A public discovery document as a REST response: cacheable for an hour,
     * readable from any origin, with an ETag and a 304 answer when the
     * client already holds the same document.
     */
    public static function cacheable_response( $data, $request, string $content_type ) {
        $etag   = '"' . md5( is_string( $data ) ? $data : (string) wp_json_encode( $data ) ) . '"';
        $match  = $request instanceof \WP_REST_Request ? (string) $request->get_header( 'if_none_match' ) : '';
        $status = self::etag_matches( $match, $etag ) ? 304 : 200;

        $response = new \WP_REST_Response( 304 === $status ? null : $data, $status );
        $response->header( 'Content-Type', $content_type );
        $response->header( 'Cache-Control', 'public, max-age=' . self::PUBLIC_MAX_AGE );
        $response->header( 'ETag', $etag );
        $response->header( 'Access-Control-Allow-Origin', '*' );
        $response->header( 'Access-Control-Allow-Methods', 'GET' );
        $response->header( 'Access-Control-Allow-Headers', 'Content-Type, If-None-Match' );
        $response->header( 'Access-Control-Expose-Headers', 'ETag' );
        $response->header( 'X-Content-Type-Options', 'nosniff' );
        if ( ! has_filter( 'rest_pre_serve_request', [ __CLASS__, 'serve_public_document' ] ) ) {
            add_filter( 'rest_pre_serve_request', [ __CLASS__, 'serve_public_document' ], 20, 4 );
        }
        return $response;
    }

    /** Whether an If-None-Match header value names this ETag (weak or strong) or is "*". */
    public static function etag_matches( string $header, string $etag ): bool {
        if ( '' === trim( $header ) ) {
            return false;
        }
        foreach ( explode( ',', $header ) as $candidate ) {
            $candidate = trim( $candidate );
            if ( '*' === $candidate || $etag === $candidate || 'W/' . $etag === $candidate ) {
                return true;
            }
        }
        return false;
    }

    /**
     * WordPress answers cross-origin REST requests by echoing the caller's
     * origin with credentials allowed; a public document is readable by any
     * origin without credentials instead. A 304 answer carries no body.
     */
    public static function serve_public_document( $served, $result, $request, $server ) {
        unset( $server );
        if ( ! $result instanceof \WP_HTTP_Response || ! isset( $result->get_headers()['ETag'] ) || ! $request instanceof \WP_REST_Request
            || 0 !== strpos( (string) $request->get_route(), '/royal-mcp/v1/' ) ) {
            return $served;
        }
        if ( ! headers_sent() ) {
            header( 'Access-Control-Allow-Origin: *' );
            header_remove( 'Access-Control-Allow-Credentials' );
        }
        if ( 304 === $result->get_status() ) {
            return true;
        }
        // A markdown file goes out as its exact bytes, not JSON-encoded.
        $data = $result->get_data();
        if ( is_string( $data ) && 0 === strpos( (string) ( $result->get_headers()['Content-Type'] ?? '' ), 'text/markdown' ) ) {
            if ( 'HEAD' !== $request->get_method() ) {
                echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markdown document served as text/markdown, not HTML
            }
            return true;
        }
        return $served;
    }

    /** The MCP endpoint URL clients connect to (the REST address when pretty permalinks are off). */
    public static function mcp_url(): string {
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            return rest_url( 'royal-mcp/v1/mcp' );
        }
        return rtrim( (string) home_url(), '/' ) . '/mcp';
    }

    /** Where the SEP-2127 card is served: <mcp-url>/server-card, or its REST address when pretty permalinks are off. */
    public static function final_card_url(): string {
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            return rest_url( 'royal-mcp/v1/discovery/mcp-server-card' );
        }
        return self::mcp_url() . '/server-card';
    }

    /** The site's host reversed into a card namespace (example.com becomes com.example). */
    public static function card_namespace(): string {
        $host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $host = (string) preg_replace( '/[^a-z0-9.-]/', '', $host );
        $host = trim( $host, '.-' );
        if ( '' === $host ) {
            return 'wordpress';
        }
        return implode( '.', array_reverse( explode( '.', $host ) ) );
    }

    /**
     * The card in the SEP-2127 shape: identity, a short description and the
     * remote endpoint with its protocol versions. Tools, resources, prompts and
     * capabilities stay out: they depend on who signs in and are listed only
     * over the protocol itself.
     */
    public static function build_final(): array {
        $card = [
            '$schema'     => self::CARD_SCHEMA,
            'name'        => self::card_namespace() . '/royal-mcp',
            // Empty so the public card is not an install-fingerprint source.
            'version'     => '',
            'description' => 'WordPress MCP server for content, WooCommerce, page builders, SEO and site operations.',
        ];
        $title = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
        if ( '' !== $title ) {
            $card['title'] = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 100 ) : substr( $title, 0, 100 );
        }
        $card['websiteUrl'] = home_url( '/' );
        $card['remotes']    = [
            [
                'type'                      => 'streamable-http',
                'url'                       => self::mcp_url(),
                'supportedProtocolVersions' => array_values( \Royal_MCP\MCP\Server::SUPPORTED_PROTOCOL_VERSIONS ),
            ],
        ];

        /**
         * Filter the SEP-2127 server card.
         * @param array $card Card contents.
         */
        $card = (array) apply_filters( 'royal_mcp_server_card_final', $card );
        // The spec keeps these out of the card whatever a filter adds.
        unset( $card['tools'], $card['resources'], $card['prompts'], $card['capabilities'] );
        return $card;
    }

    /** Royal MCP's issuer path while another plugin owns the site-root sign-in documents, else ''. */
    private static function own_sign_in_path(): string {
        if ( '' === \Royal_MCP\OAuth\Server::namespace_issuer() || ! class_exists( '\Royal_MCP\Integrations\Coexistence_Check' )
            || '' === \Royal_MCP\Integrations\Coexistence_Check::root_documents_owner( false ) ) {
            return '';
        }
        return (string) \Royal_MCP\OAuth\Server::namespace_issuer_path();
    }

    /**
     * Build the card (or return the cached version). Cache invalidation is
     * time-based (5 min) plus manual — options-page save handlers can call
     * delete_transient( self::CACHE_KEY ) when a change materially affects
     * the card contents (e.g. webmcp_enabled toggle).
     */
    public static function build_or_cached(): array {
        $cached = get_transient( self::CACHE_KEY );
        // A cached card built before another plugin took (or left) the site-root sign-in
        // documents names the wrong sign-in addresses: build it again.
        if ( is_array( $cached ) && ( '' !== self::own_sign_in_path() ) === ( '' !== (string) ( $cached['endpoints']['authorizationServerPath'] ?? '' ) ) ) {
            return $cached;
        }

        $card = self::build();
        set_transient( self::CACHE_KEY, $card, self::CACHE_TTL );
        return $card;
    }

    /**
     * Assemble the card from live server state. Runtime cost is
     * Server::get_all_tools() (walks integration tool bundles), so this
     * always runs behind the cache.
     */
    public static function build(): array {
        $home    = rtrim( (string) home_url(), '/' );
        $server  = new \Royal_MCP\MCP\Server();
        $tools   = $server->get_all_tools();
        $summary = self::tools_summary( $tools );

        // Only the OAuth method is listed: whether browser-session access is switched on
        // is a site setting, not something the public card discloses.
        $auth = [
            'methods' => [ 'oauth2' ],
            'oauth2'  => [
                'flows' => [ 'authorization_code' ],
                'pkce'  => 'S256_required',
                'dcr'   => 'supported',
            ],
        ];

        // Empty so this endpoint doesn't act as an install-fingerprint
        // source. The serverInfo.version key stays present to satisfy the
        // schema.
        $version = '';

        // While another plugin owns the site-root sign-in documents, point at Royal MCP's own copies.
        $card_issuer_path   = self::own_sign_in_path();
        $card_resource_path = '' !== $card_issuer_path ? \Royal_MCP\OAuth\Server::rest_namespace_path() . '/mcp' : '';

        // The draft card shape agent-readiness scanners still read at the
        // /.well-known/mcp/ paths (serverInfo, endpoint, capabilities). The
        // final SEP-2127 card, which carries no capabilities, is build_final().
        // Top-level `name`/`version`/`endpoints` are kept for tooling that reads them.
        $card = [
            'serverInfo'       => [
                'name'    => 'Royal MCP',
                'version' => $version,
            ],
            'endpoint'         => $home . '/mcp',
            'capabilities'     => [
                'tools'       => true,
                'resources'   => true,
                'prompts'     => true,
                'completions' => false,
            ],
            'name'             => 'Royal MCP',
            'description'      => 'WordPress MCP server exposing tools for content, WooCommerce, page builders, SEO, and site operations.',
            'version'          => $version,
            'protocolVersions' => \Royal_MCP\MCP\Server::SUPPORTED_PROTOCOL_VERSIONS,
            'endpoints'        => [
                'mcp'                         => $home . '/mcp',
                'authorizationServer'         => $home . '/.well-known/oauth-authorization-server' . $card_issuer_path,
                'protectedResource'           => $home . '/.well-known/oauth-protected-resource' . $card_resource_path,
                'authorizationServerPath'     => $card_issuer_path,
                // wp-json fallback URLs for managed hosts whose edge layer
                // reserves the root /.well-known/* prefix before requests
                // reach PHP (SiteGround, WP Engine, some cPanel edge). Both
                // fallback paths return byte-identical JSON to the root
                // paths, so scanners that discover either URL succeed.
                'authorizationServerFallback' => $home . \Royal_MCP\OAuth\Server::rest_namespace_path() . '/.well-known/oauth-authorization-server',
                'protectedResourceFallback'   => $home . \Royal_MCP\OAuth\Server::rest_namespace_path() . '/.well-known/oauth-protected-resource',
            ],
            'auth'             => $auth,
            'tools_summary'    => $summary,
            'documentation'    => 'https://royalplugins.com/support/royal-mcp/',
            'vendor'           => [
                'name' => 'Royal Plugins',
                'url'  => 'https://royalplugins.com',
            ],
        ];

        /**
         * Filter the assembled server card before caching.
         * @param array $card Card contents.
         */
        return (array) apply_filters( 'royal_mcp_server_card', $card );
    }

    /**
     * Group tools by prefix (first token before the underscore). Publish
     * counts + category names — NOT full tool names or schemas. Tool names
     * are only exposed to authenticated tools/list callers so a scanner
     * can't enumerate the full attack surface from this document.
     */
    private static function tools_summary( array $tools ): array {
        $tools       = self::public_tools( $tools );
        $total       = count( $tools );
        $by_category = [];

        foreach ( $tools as $tool ) {
            $name = isset( $tool['name'] ) ? (string) $tool['name'] : '';
            if ( $name === '' ) {
                continue;
            }
            $underscore = strpos( $name, '_' );
            $prefix     = $underscore === false ? $name : substr( $name, 0, $underscore );
            $category   = self::prefix_to_category( $prefix );
            if ( ! isset( $by_category[ $category ] ) ) {
                $by_category[ $category ] = 0;
            }
            $by_category[ $category ]++;
        }

        ksort( $by_category );
        return [
            'total'             => $total,
            'categories'        => array_keys( $by_category ),
            'count_by_category' => $by_category,
            'integrations'      => 'Tools for supported plugins are listed to signed-in clients only.',
        ];
    }

    /**
     * Tools that are the same on every site: WordPress core and Royal MCP's own.
     * Integration tools appear only when their plugin is active, so listing them
     * in a public document would tell anyone which plugins a site runs.
     */
    public static function public_tools( array $tools ): array {
        return array_values( array_filter( $tools, static function ( $tool ) {
            $name = isset( $tool['name'] ) ? (string) $tool['name'] : '';
            return '' !== $name && self::is_public_tool_name( $name );
        } ) );
    }

    public static function is_public_tool_name( string $name ): bool {
        if ( in_array( $name, [ 'discover_tools', 'get_tool_info', 'execute_tool' ], true ) ) {
            return true;
        }
        $underscore = strpos( $name, '_' );
        $prefix     = false === $underscore ? $name : substr( $name, 0, $underscore );
        return in_array( $prefix, [ 'wp', 'mcp', 'royal' ], true );
    }

    /**
     * Map tool-name prefixes to human-friendly category names used in the
     * card. Unknown prefixes fall through as-is so newly-added integrations
     * appear in the summary without requiring a code change here.
     */
    private static function prefix_to_category( string $prefix ): string {
        $map = [
            'wp'              => 'wordpress-core',
            'wc'              => 'woocommerce',
            'wcs'             => 'woocommerce-subscriptions',
            'elementor'       => 'elementor',
            'divi'            => 'divi',
            'divi5'           => 'divi-5',
            'acf'             => 'acf',
            'yoast'           => 'yoast-seo',
            'rankmath'        => 'rank-math-seo',
            'aioseo'          => 'all-in-one-seo',
            'seopress'        => 'seopress',
            'siteseo'         => 'siteseo',
            'surerank'        => 'surerank',
            'seobolt'         => 'seobolt',
            'seo'             => 'seo-tools',
            'gp'              => 'guardpress',
            'raif'            => 'royal-ai-firewall',
            'solid'           => 'solid-security',
            'wordfence'       => 'wordfence',
            'litespeed'       => 'litespeed-cache',
            'fc'              => 'forgecache',
            'w3tc'            => 'w3-total-cache',
            'wprocket'        => 'wp-rocket',
            'wpfc'            => 'wp-fastest-cache',
            'sgo'             => 'siteground-optimizer',
            'autoptimize'     => 'autoptimize',
            'redis'           => 'redis-object-cache',
            'breeze'          => 'breeze',
            'cookieyes'       => 'cookieyes',
            'disable'         => 'disable-comments',
            'wpstatistics'    => 'wp-statistics',
            'cookie'          => 'cookie-notice',
            'cptui'           => 'custom-post-type-ui',
            'sv'              => 'sitevault',
            'updraftplus'     => 'updraftplus',
            'duplicator'      => 'duplicator',
            'ai1wm'           => 'all-in-one-wp-migration',
            'wpvivid'         => 'wpvivid-backuprestore',
            'jetpack'         => 'jetpack-backup',
            'backwpup'        => 'backwpup',
            'wpforms'         => 'wpforms',
            'formforge'       => 'formforge',
            'cf7'             => 'contact-form-7',
            'bp'              => 'buddypress',
            'rlinks'          => 'royal-links',
            'rl'              => 'royal-ledger',
            'rafp'            => 'royal-affiliate',
            'monsterinsights' => 'monsterinsights',
            'redirection'     => 'redirection',
            'eps301'          => 'eps-301-redirects',
            'rmcp'            => 'royal-mcp-diagnostics',
            'mcp'             => 'royal-mcp-diagnostics',
            'royal'           => 'royal-mcp-diagnostics',
        ];
        return $map[ $prefix ] ?? $prefix;
    }
}
