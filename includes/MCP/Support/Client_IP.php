<?php
namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address a request really comes from.
 *
 * Order: the visitor address Cloudflare reports, when the connection itself
 * comes from Cloudflare or from a proxy the site trusts; then the forwarded
 * chain, read from the right, when the connection comes from a trusted proxy;
 * then the connection's own address. Kept apart from the MCP server so the
 * sign-in documents can use it without loading that class.
 */
final class Client_IP {

    /** Cloudflare's published edge ranges (cloudflare.com/ips); a site can update them with royal_mcp_cloudflare_ranges. */
    const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Whether an address is inside one of Cloudflare's edge ranges. */
    public static function is_cloudflare_ip( $ip ) {
        $bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unparsable address is simply not Cloudflare's
        if ( false === $bin ) {
            return false;
        }
        if ( 16 === strlen( $bin ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
            $bin = substr( $bin, 12 ); // IPv4-mapped address (::ffff:a.b.c.d) as some dual-stack servers report it
        }
        foreach ( (array) apply_filters( 'royal_mcp_cloudflare_ranges', self::CLOUDFLARE_RANGES ) as $cidr ) {
            $parts = explode( '/', (string) $cidr, 2 );
            $net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
                continue;
            }
            $bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $bin ) * 8;
            $bytes = intdiv( $bits, 8 );
            if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
                continue;
            }
            $rest = $bits % 8;
            if ( 0 === $rest || ( ( ord( $bin[ $bytes ] ) ^ ord( $net[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) === 0 ) {
                return true;
            }
        }
        return false;
    }

    /**
     * An address in one comparable form: binary, with IPv4-mapped IPv6 reduced to IPv4.
     * False when it is not an address.
     */
    private static function packed( $ip ) {
        $bin = @inet_pton( trim( (string) $ip ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unparsable address is simply not one
        if ( false === $bin ) {
            return false;
        }
        if ( 16 === strlen( $bin ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
            $bin = substr( $bin, 12 );
        }
        return $bin;
    }

    /** Whether an address is one of the trusted proxies, whatever way either is written. */
    private static function is_trusted_proxy( $ip, array $trusted ) {
        $bin = self::packed( $ip );
        if ( false === $bin ) {
            return false;
        }
        foreach ( $trusted as $proxy ) {
            if ( self::packed( $proxy ) === $bin ) {
                return true;
            }
        }
        return false;
    }

    /** One X-Forwarded-For entry as a plain address: a port ("a.b.c.d:port", "[v6]:port") is dropped. */
    private static function forwarded_address( $entry ) {
        $entry = trim( (string) $entry );
        if ( 1 === preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $entry, $m ) ) {
            $entry = $m[1];
        } elseif ( 1 === preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $entry, $m ) ) {
            $entry = $m[1];
        }
        return filter_var( $entry, FILTER_VALIDATE_IP ) ? $entry : '';
    }

    /**
     * @return string The client address, or 127.0.0.1 when nothing usable was sent.
     */
    public static function resolve() {
        // CF-Connecting-IP is only meaningful when Cloudflare's edge is the
        // last hop before origin. Any request path that reaches origin
        // directly can spoof both CF-Connecting-IP and CF-Ray, so header
        // presence alone is not proof that CF is actually fronting the
        // request. It is trusted when the connection itself comes from one of
        // Cloudflare's edge ranges (is_cloudflare_ip), or when a site says so
        // with royal_mcp_trust_cloudflare_ip or lists the address in the
        // trusted-proxies list also used by X-Forwarded-For below.
        $cf_ip           = isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP'])) : '';
        $trusted_proxies = array_values(array_filter(array_map('strval', (array) apply_filters('royal_mcp_trusted_proxies', [])), static function ($p) { return '' !== trim($p); }));
        $remote_addr     = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        // A request that reaches the site from Cloudflare's own published addresses is
        // Cloudflare's: its CF-Connecting-IP is trusted with no setting. Anyone else who
        // sends the header directly is not trusted.
        $trust_cf        = apply_filters('royal_mcp_trust_cloudflare_ip', self::is_cloudflare_ip( $remote_addr ))
                           || self::is_trusted_proxy( $remote_addr, $trusted_proxies );
        if ('' !== $cf_ip && $trust_cf && filter_var($cf_ip, FILTER_VALIDATE_IP)) {
            return $cf_ip;
        }

        // X-Forwarded-For: only trusted when the connection comes from a proxy on the
        // trusted-proxies filter. Each proxy appends the address it received the request
        // from, so the list is read from the right: the first valid entry that is not a
        // trusted proxy is the client. Entries to its left were written by the client.
        // A list of trusted proxies only gives its leftmost entry, the furthest address the
        // trusted chain vouches for; a malformed entry falls back to the connection's own address.
        if (self::is_trusted_proxy($remote_addr, $trusted_proxies)) {
            $xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])) : '';
            $hops = '' !== $xff ? array_reverse(array_map('trim', explode(',', $xff))) : [];
            $furthest = '';
            foreach ($hops as $hop) {
                $hop = self::forwarded_address($hop);
                if ('' === $hop) {
                    $furthest = '';
                    break;
                }
                if (!self::is_trusted_proxy($hop, $trusted_proxies)) {
                    return $hop;
                }
                $furthest = $hop;
            }
            if ('' !== $furthest) {
                return $furthest;
            }
        }

        return '' !== $remote_addr ? $remote_addr : '127.0.0.1';
    }
}
