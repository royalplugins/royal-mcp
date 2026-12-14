<?php
namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hourly limit on test emails Royal MCP sends through a mail plugin.
 *
 * Test emails from every mail plugin share one count per site; other limited
 * sends (such as resending a logged email) have their own. Each count is kept
 * in an option with its own lock row, so the read, count and write of one send
 * cannot interleave with another request taking the same slot. Every attempt
 * counts, sent or not.
 */
class Test_Email_Quota {

	/** Test emails per counter per site per hour. */
	const PER_HOUR = 5;

	/** Counter shared by every mail plugin's test email tool, so more mail plugins do not mean more test emails. */
	const SHARED = 'mail';

	/** The plugins whose test email tools share that counter, for messages and tool descriptions. */
	const SHARED_PLUGINS = 'WP Mail SMTP, FluentSMTP, Easy WP SMTP, GoSMTP and Post SMTP';

	/** Tool-description sentence for the shared limit. */
	public static function shared_note() {
		return sprintf( 'Limited to %d test emails per site per hour in total across the %s test email tools; every attempt counts, sent or not.', self::PER_HOUR, self::SHARED_PLUGINS );
	}

	/** Counts one test email against the per-site limit shared by all mail plugins, or refuses. */
	public static function take_mail_test( $label ) {
		return self::take( self::SHARED, $label );
	}

	/** Age after which a lock left behind by an ended request is taken over. */
	const LOCK_STALE_SECONDS = 30;

	/**
	 * Counts one send for $slug against the hourly limit, or refuses. Returns
	 * the sends left this hour.
	 *
	 * @param string        $slug    Short plugin key, used in the option names.
	 * @param string        $label   Plugin name for the messages.
	 * @param callable|null $on_slot Runs inside the lock once a slot is free, before the send is
	 *                               counted (for example to use up a confirmation); if it throws,
	 *                               nothing is counted.
	 */
	public static function take( $slug, $label, $on_slot = null ) {
		$slug   = sanitize_key( (string) $slug );
		$option = 'royal_mcp_' . $slug . '_test_sends';
		$lock   = self::take_lock( 'royal_mcp_' . $slug . '_test_lock' );
		if ( ! $lock ) {
			throw new Tool_Refusal(
				'busy',
				sprintf( 'Another %s test send is being counted right now, so no test email was sent. Try again in a few seconds.', $label ),
				[ 'retry_after_seconds' => 5 ]
			);
		}
		try {
			self::forget_cached_option( $option );
			$now   = time();
			$times = array_values( array_filter( array_map( 'intval', (array) get_option( $option, [] ) ), static function ( $t ) use ( $now ) {
				return $t > $now - HOUR_IN_SECONDS && $t <= $now + 60;
			} ) );
			sort( $times );
			if ( count( $times ) >= self::PER_HOUR ) {
				$retry = max( 60, $times[ count( $times ) - self::PER_HOUR ] + HOUR_IN_SECONDS - $now );
				throw new Tool_Refusal(
					'rate_limited',
					self::SHARED === $slug
						? sprintf( 'Royal MCP sends up to %d test emails per site per hour in total through %s, and %d were sent in the last hour. Try again in about %d minutes.', self::PER_HOUR, self::SHARED_PLUGINS, count( $times ), (int) ceil( $retry / 60 ) )
						: sprintf( 'Royal MCP sends up to %d %s emails per site per hour, and %d were sent in the last hour. Try again in about %d minutes.', self::PER_HOUR, $label, count( $times ), (int) ceil( $retry / 60 ) ),
					[ 'retry_after_seconds' => $retry ]
				);
			}
			if ( is_callable( $on_slot ) ) {
				$on_slot();
			}
			$times[] = $now;
			update_option( $option, $times, false );
			return self::PER_HOUR - count( $times );
		} finally {
			self::release_lock( 'royal_mcp_' . $slug . '_test_lock', $lock );
		}
	}

	/**
	 * Takes a lock row in the options table. The insert only succeeds when no row exists, and
	 * a row older than the stale age is taken over only while it still holds the value read,
	 * so two requests never both get the lock. Returns the value to release it with, or 0.
	 */
	private static function take_lock( $name ) {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data
		$got = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $name, (string) $now ) );
		if ( ! $got ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data
			$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( null !== $held && ( ! ctype_digit( (string) $held ) || (int) $held < $now - self::LOCK_STALE_SECONDS ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data
				$got = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, (string) $held ) );
			}
		}
		self::forget_cached_option( $name );
		return $got ? $now : 0;
	}

	/** Removes the lock row, only while it still holds this request's value. */
	private static function release_lock( $name, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, (string) $value ) );
		self::forget_cached_option( $name );
	}

	/** Drops any cached copy of an option written directly, so get_option() reads the table. */
	private static function forget_cached_option( $name ) {
		wp_cache_delete( $name, 'options' );
		$not = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $not ) && isset( $not[ $name ] ) ) {
			unset( $not[ $name ] );
			wp_cache_set( 'notoptions', $not, 'options' );
		}
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ $name ] ) ) {
			unset( $all[ $name ] );
			wp_cache_set( 'alloptions', $all, 'options' );
		}
	}

	/** A plain-text error: tags stripped, whitespace folded, email addresses hidden, cut to $max. */
	public static function clean_text( $text, $max ) {
		$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
		$text = Form_Entry_Privacy::hide_emails( $text );
		// Mail server replies can echo the login exchange: everything from the first sign of one
		// (AUTH, XOAUTH2, a client line, a 334 challenge) onwards is dropped. Then the value after a
		// word such as password, key or token is hidden, and anything shaped like a key, token or
		// encoded value.
		if ( preg_match( '/\b(?:X?OAUTH2|OAUTHBEARER|AUTH)\b|\bCLIENT\s*-+>|\bCLIENT\s+SENT\s*:|(?:^|\s)C:(?=\s)|(?:^|\s)334(?=[\s-])/i', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$text = substr( $text, 0, (int) $m[0][1] ) . ' [login exchange hidden]';
		}
		$text = (string) preg_replace(
			'/\b(password|passwd|pass|pwd|api[\s_-]?key|apikey|key|token|secret|bearer)\b["\']?(?:\s*[:=]\s*|\s+)(?:"[^"]*"|\'[^\']*\'|\S+)/i',
			'$1 [hidden]',
			$text
		);
		$text = (string) preg_replace(
			[
				'/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i',
				'/(?=[A-Za-z0-9_.+\/-]*\d)(?=[A-Za-z0-9_.+\/-]*[A-Za-z])[A-Za-z0-9_.+\/-]{16,}={0,2}/',
				'/[A-Za-z0-9+\/]{4,}={1,2}/',
			],
			'[hidden]',
			$text
		);
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $text ) > $max ) {
			$text = mb_substr( $text, 0, $max ) . '...';
		} elseif ( strlen( $text ) > $max ) {
			$text = substr( $text, 0, $max ) . '...';
		}
		return $text;
	}

	/** A masked address: first letter and the domain's first letter, j***@e***.com. */
	public static function mask( $address ) {
		$address = trim( (string) $address );
		if ( false === strpos( $address, '@' ) ) {
			return '[hidden]';
		}
		list( $user, $domain ) = explode( '@', $address, 2 );
		$dot = strrpos( $domain, '.' );
		$tld = false !== $dot ? sanitize_text_field( substr( $domain, $dot, 12 ) ) : '';
		return mb_substr( $user, 0, 1 ) . '***@' . mb_substr( $domain, 0, 1 ) . '***' . $tld;
	}

	/** One email address for a test send, or an exception. */
	public static function recipient( array $args ) {
		if ( ! array_key_exists( 'to', $args ) ) {
			throw new \Exception( 'to is required: one email address.' );
		}
		$to = $args['to'];
		if ( ! is_string( $to ) ) {
			throw new \Exception( 'to must be one email address.' );
		}
		$to = trim( $to );
		if ( '' === $to || strlen( $to ) > 150 || ! is_email( $to ) || sanitize_email( $to ) !== $to || false === filter_var( $to, FILTER_VALIDATE_EMAIL ) ) {
			throw new \Exception( 'to is not a valid email address.' );
		}
		return $to;
	}

	/** A whole-number argument within a range; anything else is refused, not adjusted. */
	public static function int_arg( array $args, $key, $default, $min, $max ) {
		if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] ) {
			return $default;
		}
		$v = $args[ $key ];
		if ( ! is_int( $v ) ) {
			throw new \Exception( sprintf( '%s must be a whole number from %d to %d.', esc_html( $key ), (int) $min, (int) $max ) );
		}
		if ( $v < $min || $v > $max ) {
			throw new \Exception( sprintf( '%s must be from %d to %d.', esc_html( $key ), (int) $min, (int) $max ) );
		}
		return $v;
	}

	/** Arguments as an array, refusing names the tool does not take. */
	public static function args( $args, array $allowed ) {
		if ( null === $args ) {
			$args = [];
		}
		if ( is_object( $args ) ) {
			$args = get_object_vars( $args );
		}
		if ( ! is_array( $args ) ) {
			throw new \Exception( 'Arguments must be an object.' );
		}
		$unknown = array_diff( array_map( 'strval', array_keys( $args ) ), $allowed );
		if ( $unknown ) {
			throw new Tool_Refusal( 'unknown_argument', sprintf( 'Unknown argument: %s.', esc_html( implode( ', ', array_slice( $unknown, 0, 5 ) ) ) ) );
		}
		return $args;
	}
}
