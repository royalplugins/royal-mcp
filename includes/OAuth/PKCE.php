<?php
namespace Royal_MCP\OAuth;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PKCE (Proof Key for Code Exchange) utility.
 *
 * Implements S256 code challenge verification per OAuth 2.1 / RFC 7636.
 */
class PKCE {

    /**
     * Verify a PKCE code_verifier against a stored code_challenge.
     *
     * @param string $code_verifier  The verifier sent by the client in the token request.
     * @param string $code_challenge The challenge stored from the authorization request.
     * @return bool True if the verifier matches the challenge.
     */
    public static function verify( $code_verifier, $code_challenge ) {
        if ( ! self::is_valid_verifier( $code_verifier ) || ! is_string( $code_challenge ) || '' === $code_challenge ) {
            return false;
        }
        $computed = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' );
        return hash_equals( $code_challenge, $computed );
    }

    /**
     * A code_verifier as RFC 7636 §4.1 defines it: 43 to 128 characters from
     * A-Z, a-z, 0-9 and "-", ".", "_", "~".
     *
     * @param mixed $code_verifier Value from the token request.
     * @return bool
     */
    public static function is_valid_verifier( $code_verifier ) {
        return is_string( $code_verifier ) && 1 === preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $code_verifier );
    }
}
