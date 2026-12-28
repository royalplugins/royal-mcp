<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves the site's IndexNow key to search engines. Kept apart from the launch tools,
 * which send the submissions, so a page view loads only this file.
 */
class IndexNow_Key {

	/** The public address search engines read the site's IndexNow key from. */
	const ROUTE = '/indexnow-key';

	/** Address of the key file at the site root (the home address without a translation plugin's language folder). */
	public static function url( $key ) {
		return untrailingslashit( (string) get_option( 'home' ) ) . '/' . $key . '.txt';
	}

	public static function register() {
		// The IndexNow protocol has search engines fetch the site's key, signed out, to confirm
		// the site sent a submission. The key is a public identifier, not a secret.
		add_action( 'rest_api_init', static function () {
			register_rest_route( 'royal-mcp/v1', self::ROUTE, [
				'methods'             => 'GET',
				// security-ignore: WP-AUTH-001 -- the IndexNow protocol needs a public GET of the key
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					// Read only: the key is made when a submission is first sent, never by a visitor.
					$key = get_option( 'royal_mcp_indexnow_key', '' );
					if ( ! is_string( $key ) || 32 !== strlen( $key ) || ! ctype_xdigit( $key ) ) {
						return new \WP_Error( 'not_found', 'No key.', [ 'status' => 404 ] );
					}
					return new \WP_REST_Response( $key, 200, [ 'Content-Type' => 'text/plain; charset=utf-8' ] );
				},
			] );
		} );
		// IndexNow accepts URLs only under the folder its key file sits in, so the key is also served
		// at the site's root as /<key>.txt (the address search engines check first). Where the root is
		// writable a real file is written too, for servers that answer .txt addresses without WordPress.
		add_action( 'parse_request', static function () {
			if ( empty( $_SERVER['REQUEST_URI'] ) ) {
				return;
			}
			$asked = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a fixed path only
			// Only an address shaped like a key file reads the stored key (other requests skip the lookup).
			if ( ! preg_match( '#/[0-9a-f]{32}\.txt$#', $asked ) ) {
				return;
			}
			$key = get_option( 'royal_mcp_indexnow_key', '' );
			if ( ! is_string( $key ) || 32 !== strlen( $key ) || ! ctype_xdigit( $key ) || $asked !== (string) wp_parse_url( self::url( $key ), PHP_URL_PATH ) ) {
				return;
			}
			if ( ! headers_sent() ) {
				status_header( 200 );
				header( 'Content-Type: text/plain; charset=utf-8' );
				header( 'X-Robots-Tag: noindex' );
			}
			echo esc_html( $key );
			exit;
		}, 0 );
		// The key is compared byte for byte, so it goes out as plain text, not as a JSON string.
		add_filter( 'rest_pre_serve_request', static function ( $served, $result, $request ) {
			if ( $served || ! $request instanceof \WP_REST_Request || '/royal-mcp/v1' . self::ROUTE !== strtolower( untrailingslashit( $request->get_route() ) ) ) {
				return $served;
			}
			if ( ! $result instanceof \WP_REST_Response || 200 !== $result->get_status() || ! is_string( $result->get_data() ) ) {
				return $served;
			}
			if ( ! headers_sent() ) {
				header( 'Content-Type: text/plain; charset=utf-8' );
			}
			echo esc_html( $result->get_data() );
			return true;
		}, 10, 3 );
	}
}
