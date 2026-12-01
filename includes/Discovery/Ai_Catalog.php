<?php
namespace Royal_MCP\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AI Catalog served at /.well-known/ai-catalog.json: the domain-level list of
 * AI artifacts on this site. It holds one entry, which links to the MCP
 * server card (SEP-2127 shape) by URL; the card itself carries the server's
 * identity and endpoint.
 */
class Ai_Catalog {

    const MEDIA_TYPE = 'application/ai-catalog+json';

    const SPEC_VERSION = '0.9';

    public static function handle_request( $request ) {
        return Server_Card::cacheable_response( self::build(), $request, self::MEDIA_TYPE );
    }

    /** The site's host as used in catalog identifiers. */
    private static function publisher(): string {
        $host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $host = trim( (string) preg_replace( '/[^a-z0-9.-]/', '', $host ), '.-' );
        return '' === $host ? 'wordpress' : $host;
    }

    public static function build(): array {
        $catalog = [ 'specVersion' => self::SPEC_VERSION ];
        $name    = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
        if ( '' !== $name ) {
            $catalog['host'] = [
                'displayName' => $name,
                'identifier'  => self::publisher(),
            ];
        }
        $catalog['entries'] = [
            [
                'identifier' => 'urn:air:' . self::publisher() . ':royal-mcp:mcp',
                'type'       => Server_Card::CARD_MEDIA_TYPE,
                'url'        => Server_Card::final_card_url(),
            ],
        ];

        /**
         * Filter the AI Catalog.
         * @param array $catalog Catalog contents.
         */
        return (array) apply_filters( 'royal_mcp_ai_catalog', $catalog );
    }
}
