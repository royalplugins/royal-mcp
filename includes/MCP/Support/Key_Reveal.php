<?php
/**
 * The one-time API key reveal: the new key is kept for its user for a few minutes so the
 * settings page can show it once. It is stored encrypted with a key derived from the site's
 * auth salt, so the database row alone does not give the API key away.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Key_Reveal {

	const PREFIX = 'royal_mcp_reveal_api_key_';

	const TTL = 15 * MINUTE_IN_SECONDS;

	/** Marks an encrypted value. */
	const FORMAT = 'rv1:';

	/**
	 * @param int    $user_id   User the key belongs to.
	 * @param string $plaintext The new API key.
	 */
	public static function keep( $user_id, $plaintext ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}
		$sealed = self::seal( (string) $plaintext );
		if ( '' === $sealed ) {
			// Without encryption the key is not kept; the owner regenerates it to see a new one.
			return;
		}
		Durable::set( self::PREFIX . $user_id, $sealed, self::TTL );
	}

	/**
	 * Reads and removes the kept key in one step.
	 *
	 * @param int $user_id User.
	 * @return string The key, or '' when none is kept or it cannot be read.
	 */
	public static function take( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return '';
		}
		$held = Durable::take( self::PREFIX . $user_id );
		if ( ! is_string( $held ) || '' === $held ) {
			return '';
		}
		if ( 0 !== strpos( $held, self::FORMAT ) ) {
			// Kept before this format existed (at most TTL ago): shown once, as it was stored.
			return 1 === preg_match( '/^[a-f0-9]{32,64}$/D', $held ) ? $held : '';
		}
		return self::open( substr( $held, strlen( self::FORMAT ) ) );
	}

	/** @param int $user_id User. */
	public static function forget( $user_id ) {
		Durable::delete( self::PREFIX . (int) $user_id );
	}

	private static function secret() {
		return hash( 'sha256', 'royal_mcp_key_reveal|' . wp_salt( 'auth' ), true );
	}

	private static function seal( $plaintext ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return '';
		}
		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return self::FORMAT . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, self::secret() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext stored as text
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	private static function open( $encoded ) {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$raw = base64_decode( (string) $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reads what seal() stored
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::secret() );
		} catch ( \Throwable $e ) {
			return '';
		}
		return is_string( $plain ) ? $plain : '';
	}
}
