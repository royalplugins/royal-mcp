<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Loginizer: brute-force settings, the failed-login log, current lockouts, the
 * blacklist and whitelist, a check of one address, and two single-address
 * writes (blacklist an address, clear an address's failed-login record).
 *
 * Loginizer has no functions for these writes outside its settings screen, so
 * the writes change the same two options and the same log table that screen
 * changes, and read the result back from the database.
 */
class Loginizer {

	const DEFAULT_PAGE = 20;
	const MAX_PAGE     = 100;

	/** The two address lists and the option each is stored in. */
	const LISTS = [
		'blacklist' => 'loginizer_blacklist',
		'whitelist' => 'loginizer_whitelist',
	];

	public static function is_available() {
		return defined( 'LOGINIZER_VERSION' )
			&& version_compare( (string) LOGINIZER_VERSION, '2.0', '>=' )
			&& function_exists( 'lz_valid_ip' );
	}

	public static function get_tools() {
		$who   = ' Administrators only (manage_options, the capability Loginizer\'s own screens use).';
		$empty = [
			'type'                 => 'object',
			'properties'           => new \stdClass(),
			'additionalProperties' => false,
		];
		$ip    = [ 'type' => 'string', 'description' => 'One IPv4 or IPv6 address (no range, no CIDR).' ];
		$limit = [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PAGE, 'description' => 'Rows to return, 1-' . self::MAX_PAGE . '. Default ' . self::DEFAULT_PAGE . '.' ];
		$off   = [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Rows to skip. Default 0.' ];
		$names = [ 'type' => 'boolean', 'description' => 'true returns the last username tried in full; it can be an email address or a mistyped password. Default false: first character only.' ];

		return [
			[
				'name'        => 'loginizer_get_security_status',
				'description' => 'Loginizer brute-force protection status: whether it is on, the limits (failed logins before a lockout, lockout length, lockouts before the longer lockout, how long failed logins are remembered), the lockout email setting (address masked), whether only whitelisted addresses may log in, how Loginizer reads the visitor address, the number of blacklist and whitelist entries, addresses in the failed-login log and locked out now, failed and successful logins Loginizer counted over the last 24 hours, and the address this request came from as Loginizer sees it. Renamed login addresses, captcha keys, social login and two-factor settings are not returned. Read-only.' . $who,
				'inputSchema' => $empty,
			],
			[
				'name'        => 'loginizer_get_failed_logins',
				'description' => 'Loginizer\'s failed-login log, newest first. One row per address (Loginizer keeps only the latest attempt of each address and empties the log after its reset period, 24 hours by default): address, last username tried (first character only unless show_usernames is true), failed attempts, lockouts, time of the last attempt, the path of the page it was sent to, and whether the address is locked out now and until when. ip limits the result to one address. Up to ' . self::MAX_PAGE . ' rows per call (default ' . self::DEFAULT_PAGE . '). Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'          => $limit,
						'offset'         => $off,
						'ip'             => [ 'type' => 'string', 'description' => 'Only the row of this IPv4 or IPv6 address.' ],
						'show_usernames' => $names,
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'loginizer_get_lockouts',
				'description' => 'Addresses Loginizer locks out of logging in right now, newest first, worked out from its failed-login log with Loginizer\'s own rule: address, last username tried (first character only unless show_usernames is true), failed attempts, lockouts, when the lockout started and ends, and whether it is the longer lockout. A lockout stops logins from that address only; the site stays reachable. Blacklisted addresses are not listed here: see loginizer_list_ip_ranges. Up to ' . self::MAX_PAGE . ' rows per call (default ' . self::DEFAULT_PAGE . '). Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'          => $limit,
						'offset'         => $off,
						'show_usernames' => $names,
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'loginizer_list_ip_ranges',
				'description' => 'Loginizer\'s blacklist (addresses that may never log in) and whitelist (addresses that skip the brute-force checks): each entry\'s id, start and end address (equal for a single address) and when it was added. list: blacklist, whitelist or both (default). Up to ' . self::MAX_PAGE . ' entries per list per call (default ' . self::DEFAULT_PAGE . '). Both lists apply to logins only, not to visiting the site. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'list'   => [ 'type' => 'string', 'enum' => [ 'blacklist', 'whitelist', 'both' ], 'description' => 'Which list to return. Default both.' ],
						'limit'  => $limit,
						'offset' => $off,
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'loginizer_check_ip',
				'description' => 'What Loginizer does with a login from one address: whether a whitelist or blacklist entry covers it (with the entry), its row in the failed-login log (attempts, lockouts, last attempt), whether it is locked out now and until when, and the outcome: allowed, blacklisted, locked_out, not_whitelisted (when only whitelisted addresses may log in) or protection_off. Also says whether it is the address this request came from. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [ 'ip' => $ip ],
					'required'             => [ 'ip' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'loginizer_blacklist_ip',
				'description' => 'Add one address to Loginizer\'s blacklist: logins from it are refused until the entry is removed (the site itself stays reachable from it). Refused for the address this request came from, the server\'s own addresses, loopback, private and reserved addresses, and addresses on Loginizer\'s whitelist. An address the blacklist already covers changes nothing. The reply shows the entry as stored. To reverse: remove the entry with loginizer_remove_ip_range (Royal MCP Pro) or under Loginizer > Brute Force > Blacklist IP. Refused in read-only mode.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [ 'ip' => $ip ],
					'required'             => [ 'ip' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'loginizer_clear_lockout',
				'description' => 'Remove one address\'s row from Loginizer\'s failed-login log, like "Remove From Logs" on its Brute Force screen: a lockout of that address ends at once and its failed-attempt count starts again from zero. Does not change the blacklist. The reply says what was removed and confirms the row is gone. The removed record cannot be put back; to stop that address again use loginizer_blacklist_ip. Refused in read-only mode.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [ 'ip' => $ip ],
					'required'             => [ 'ip' ],
					'additionalProperties' => false,
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use Loginizer tools.' );
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			throw new \Exception( 'You do not have permission to use Loginizer tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Loginizer is not active' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'loginizer_get_security_status':
				self::only_args( $args, [] );
				return self::get_security_status();

			case 'loginizer_get_failed_logins':
				self::only_args( $args, [ 'limit', 'offset', 'ip', 'show_usernames' ] );
				return self::get_failed_logins(
					self::int_arg( $args, 'limit', self::DEFAULT_PAGE, 1, self::MAX_PAGE ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					array_key_exists( 'ip', $args ) ? self::ip_arg( $args ) : '',
					self::bool_arg( $args, 'show_usernames' )
				);

			case 'loginizer_get_lockouts':
				self::only_args( $args, [ 'limit', 'offset', 'show_usernames' ] );
				return self::get_lockouts(
					self::int_arg( $args, 'limit', self::DEFAULT_PAGE, 1, self::MAX_PAGE ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					self::bool_arg( $args, 'show_usernames' )
				);

			case 'loginizer_list_ip_ranges':
				self::only_args( $args, [ 'list', 'limit', 'offset' ] );
				$list = 'both';
				if ( array_key_exists( 'list', $args ) ) {
					if ( ! is_string( $args['list'] ) || ! in_array( $args['list'], [ 'blacklist', 'whitelist', 'both' ], true ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'list must be one of: blacklist, whitelist, both.' );
					}
					$list = $args['list'];
				}
				return self::list_ip_ranges(
					$list,
					self::int_arg( $args, 'limit', self::DEFAULT_PAGE, 1, self::MAX_PAGE ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX )
				);

			case 'loginizer_check_ip':
				self::only_args( $args, [ 'ip' ] );
				return self::check_ip( self::ip_arg( $args ) );

			case 'loginizer_blacklist_ip':
				self::only_args( $args, [ 'ip' ] );
				self::refuse_in_read_only_mode();
				$ip = self::ip_arg( $args );
				return self::logged( $name, $ip, self::blacklist_ip( $ip ) );

			case 'loginizer_clear_lockout':
				self::only_args( $args, [ 'ip' ] );
				self::refuse_in_read_only_mode();
				$ip = self::ip_arg( $args );
				return self::logged( $name, $ip, self::clear_lockout( $ip ) );
		}
		throw new \Exception( 'Unknown Loginizer tool: ' . esc_html( $name ) );
	}

	/** Records a change this integration made in Royal MCP's activity log, as the other security integrations do. */
	private static function logged( $tool, $ip, array $out ) {
		if ( false === ( $out['changed'] ?? null ) ) {
			return $out; // nothing was written
		}
		$facts = array_intersect_key( $out, array_flip( [ 'changed', 'unlocked', 'blocked', 'unblocked', 'was_already_blocked', 'was_already_blacklisted' ] ) );
		$data = [ 'ip' => (string) $ip ] + $facts;
		if ( class_exists( __NAMESPACE__ . '\\GuardPressControls' ) ) {
			GuardPressControls::log_security_write( $tool, $data );
		} elseif ( method_exists( '\Royal_MCP_Pro\Integrations\GuardPress_Controls', 'log_security_write' ) ) {
			\Royal_MCP_Pro\Integrations\GuardPress_Controls::log_security_write( $tool, $data );
		}
		return $out;
	}

	// ============ Argument checks ============

	/** Refuses any argument the tool does not take. */
	private static function only_args( array $args, array $allowed ) {
		$unknown = array_diff( array_map( 'strval', array_keys( $args ) ), $allowed );
		if ( $unknown ) {
			throw new Tool_Refusal( 'invalid_argument', 'Unknown argument: ' . esc_html( implode( ', ', $unknown ) ) . '.' );
		}
	}

	/** A whole number within a range; strings, decimals and booleans are refused. */
	private static function int_arg( array $args, $key, $default, $min, $max ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return $default;
		}
		$v = $args[ $key ];
		if ( is_float( $v ) && floor( $v ) === $v && abs( $v ) < 9.0E15 ) {
			$v = (int) $v;
		}
		if ( ! is_int( $v ) || $v < $min || $v > $max ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be a whole number from %d to %s.', $key, $min, PHP_INT_MAX === $max ? 'any higher value' : (string) $max ) );
		}
		return $v;
	}

	/** A true / false flag, false when absent; anything else is refused. */
	private static function bool_arg( array $args, $key ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return false;
		}
		if ( ! is_bool( $args[ $key ] ) ) {
			throw new Tool_Refusal( 'invalid_argument', $key . ' must be true or false.' );
		}
		return $args[ $key ];
	}

	/** The ip argument as one valid address in its standard spelling; refused otherwise. */
	private static function ip_arg( array $args ) {
		$ip = self::clean_ip( $args['ip'] ?? null );
		if ( '' === $ip ) {
			throw new Tool_Refusal( 'invalid_ip', 'ip must be one valid IPv4 or IPv6 address (no range, no CIDR).' );
		}
		return $ip;
	}

	private static function refuse_in_read_only_mode() {
		if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
			throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
		}
	}

	// ============ Addresses ============

	/**
	 * One address both PHP and Loginizer accept, in its standard spelling, or ''.
	 *
	 * @param mixed $value Address as given.
	 * @return string
	 */
	public static function clean_ip( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$ip = trim( $value );
		if ( '' === $ip || strlen( $ip ) > 45 || false === filter_var( $ip, FILTER_VALIDATE_IP ) || ! lz_valid_ip( $ip ) ) {
			return '';
		}
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false
		// An IPv4 address written in IPv6 form is the IPv4 address: Loginizer compares the two forms differently.
		if ( is_string( $packed ) && 16 === strlen( $packed ) && ( 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) || ( 0 === strpos( $packed, str_repeat( "\0", 12 ) ) && "\0\0\0" !== substr( $packed, 12, 3 ) ) ) ) {
			$packed = substr( $packed, 12 );
		}
		$text   = false !== $packed ? @inet_ntop( $packed ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false
		return ( is_string( $text ) && lz_valid_ip( $text ) ) ? $text : $ip;
	}

	/** An address in binary form, an IPv4-mapped IPv6 address as its IPv4 address; false when invalid. */
	private static function packed_ip( $ip ) {
		$packed = is_string( $ip ) && '' !== $ip ? @inet_pton( $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false
		if ( false !== $packed && 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			return substr( $packed, 12 );
		}
		return $packed;
	}

	/** Whether two spellings are the same address. */
	public static function same_ip( $a, $b ) {
		$pa = self::packed_ip( $a );
		return false !== $pa && $pa === self::packed_ip( $b );
	}

	/**
	 * Whether $ip lies between $start and $end. The addresses are turned into
	 * numbers and compared the way Loginizer's login check does it, so the
	 * answer is the one Loginizer will act on.
	 */
	public static function in_range( $ip, $start, $end ) {
		if ( ! function_exists( 'inet_ptoi' ) ) {
			$p = self::packed_ip( $ip );
			$s = self::packed_ip( $start );
			$e = self::packed_ip( $end );
			return false !== $p && false !== $s && false !== $e && strlen( $p ) === strlen( $s ) && strlen( $p ) === strlen( $e )
				&& strcmp( $s, $p ) <= 0 && strcmp( $p, $e ) <= 0;
		}
		$n = inet_ptoi( (string) $ip );
		$s = inet_ptoi( (string) $start );
		$e = inet_ptoi( (string) $end );
		if ( false === $n || false === $s || false === $e ) {
			return false;
		}
		return $s <= $n && $n <= $e;
	}

	/**
	 * A stored list as Loginizer keeps it (id => start, end, time), read through
	 * the options API. Entries that are not a start / end pair are left out.
	 *
	 * @param string $list blacklist or whitelist.
	 * @return array<int, array>
	 */
	public static function entries( $list ) {
		return self::usable( get_option( self::LISTS[ $list ], [] ) );
	}

	/** The same list read straight from the options table, past every cache. */
	public static function stored_entries( $list ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-back of a value just written
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LISTS[ $list ] ) );
		return self::usable( null === $raw ? [] : maybe_unserialize( $raw ) );
	}

	private static function usable( $value ) {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $id => $entry ) {
			if ( is_array( $entry ) && isset( $entry['start'], $entry['end'] ) && is_string( $entry['start'] ) && is_string( $entry['end'] ) ) {
				$out[ (int) $id ] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Saves a list the way Loginizer's settings screen does, makes the rest of
	 * this request use it, and returns what the database then holds.
	 *
	 * @param string $list    blacklist or whitelist.
	 * @param array  $entries id => start, end, time.
	 * @return array<int, array>
	 */
	public static function save_entries( $list, array $entries ) {
		global $loginizer;
		update_option( self::LISTS[ $list ], $entries );
		$stored = self::stored_entries( $list );
		if ( is_array( $loginizer ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- global owned by Loginizer
			$loginizer[ $list ] = $stored;
		}
		return $stored;
	}

	/** The id Loginizer would give the next entry of a list. */
	public static function next_id( array $entries ) {
		return ( $entries ? max( array_map( 'intval', array_keys( $entries ) ) ) : 0 ) + 1;
	}

	/** The id of the first entry that covers $ip, or null. */
	public static function entry_covering( $ip, array $entries ) {
		foreach ( $entries as $id => $entry ) {
			if ( self::in_range( $ip, $entry['start'], $entry['end'] ) ) {
				return (int) $id;
			}
		}
		return null;
	}

	/** The id of the first entry that shares an address with the range $start - $end, or null. */
	public static function entry_overlapping( $start, $end, array $entries ) {
		foreach ( $entries as $id => $entry ) {
			if ( self::in_range( $entry['start'], $start, $end ) || self::in_range( $entry['end'], $start, $end ) || self::in_range( $start, $entry['start'], $entry['end'] ) ) {
				return (int) $id;
			}
		}
		return null;
	}

	/** One list entry as the tools return it. */
	public static function entry_out( $id, array $entry ) {
		$time = isset( $entry['time'] ) && is_numeric( $entry['time'] ) ? (int) $entry['time'] : 0;
		return [
			'id'             => (int) $id,
			'start'          => (string) $entry['start'],
			'end'            => (string) $entry['end'],
			'single_address' => (string) $entry['start'] === (string) $entry['end'],
			'added'          => $time > 0 ? gmdate( 'c', $time ) : null,
		];
	}

	/**
	 * Every address this request may have come from: the one Loginizer works
	 * with, the one Royal MCP resolved, and the connecting address.
	 *
	 * @return string[]
	 */
	public static function caller_addresses() {
		global $loginizer;
		$found = [
			is_array( $loginizer ) && isset( $loginizer['current_ip'] ) && is_string( $loginizer['current_ip'] ) ? $loginizer['current_ip'] : '',
			function_exists( 'lz_getip' ) ? (string) lz_getip() : '',
			(string) \Royal_MCP\MCP\Server::resolve_client_ip(),
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		];
		$out = [];
		foreach ( $found as $ip ) {
			if ( '' !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$out[ $ip ] = true;
			}
		}
		return array_keys( $out );
	}

	/** Whether the range $start - $end holds an address this request may have come from. */
	public static function covers_caller( $start, $end ) {
		foreach ( self::caller_addresses() as $caller ) {
			if ( self::same_ip( $caller, $start ) || self::same_ip( $caller, $end ) || self::in_range( $caller, $start, $end ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether $ip is this machine: loopback, the unspecified address, or the address the server listens on. */
	public static function is_server_address( $ip ) {
		$packed = self::packed_ip( $ip );
		if ( false === $packed ) {
			return false;
		}
		if ( 4 === strlen( $packed ) ? ( "\x7f" === $packed[0] || "\0\0\0\0" === $packed ) : ( str_repeat( "\0", 16 ) === $packed || str_repeat( "\0", 15 ) . "\x01" === $packed ) ) {
			return true;
		}
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		return '' !== $server && self::same_ip( $ip, $server );
	}

	/** Whether $ip is in a private or reserved range: a proxy or the server's own network, not a visitor. */
	public static function is_internal_address( $ip ) {
		$packed = self::packed_ip( $ip );
		$text   = false !== $packed ? inet_ntop( $packed ) : false;
		return false === $text || false === filter_var( $text, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/** IPv4 blocks is_internal_address() refuses one by one (PHP's private and reserved ranges), as spans. */
	const INTERNAL_V4_BLOCKS = [
		[ '0.0.0.0', '0.255.255.255' ],
		[ '10.0.0.0', '10.255.255.255' ],
		[ '127.0.0.0', '127.255.255.255' ],
		[ '169.254.0.0', '169.254.255.255' ],
		[ '172.16.0.0', '172.31.255.255' ],
		[ '192.168.0.0', '192.168.255.255' ],
		[ '240.0.0.0', '255.255.255.255' ],
	];

	/**
	 * Whether any address from $start to $end is this machine or internal: the server's own
	 * address inside the span, or a span that overlaps a private or reserved block.
	 * An IPv6 span is held inside one /64 by the callers. Spans in ::/64 are refused outright:
	 * that network holds loopback, the unspecified and IPv4-mapped addresses, and Loginizer
	 * compares addresses as numbers across families, so a span there can also match IPv4
	 * visitors. Every other internal IPv6 block is a whole /64 or wider, so its two ends cover it.
	 */
	public static function range_holds_internal( $start, $end ) {
		foreach ( [ $start, $end ] as $edge ) {
			if ( self::is_server_address( $edge ) || self::is_internal_address( $edge ) ) {
				return true;
			}
		}
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		if ( '' !== $server && false !== self::packed_ip( $server ) && self::in_range( $server, $start, $end ) ) {
			return true;
		}
		$s = self::packed_ip( $start );
		$e = self::packed_ip( $end );
		if ( false === $s || false === $e ) {
			return false;
		}
		$zero = str_repeat( "\0", 8 );
		if ( ( 16 === strlen( $s ) && $zero === substr( $s, 0, 8 ) ) || ( 16 === strlen( $e ) && $zero === substr( $e, 0, 8 ) ) ) {
			return true;
		}
		if ( 4 !== strlen( $s ) || 4 !== strlen( $e ) ) {
			return false;
		}
		foreach ( self::INTERNAL_V4_BLOCKS as $block ) {
			$bs = (string) inet_pton( $block[0] );
			$be = (string) inet_pton( $block[1] );
			if ( strcmp( $s, $be ) <= 0 && strcmp( $e, $bs ) >= 0 ) {
				return true;
			}
		}
		return false;
	}

	// ============ Settings and the log ============

	/**
	 * Loginizer's brute-force settings with the defaults it applies itself.
	 *
	 * @return array
	 */
	public static function settings() {
		$o   = get_option( 'loginizer_options' );
		$o   = is_array( $o ) ? $o : [];
		$num = static function ( $key, $default ) use ( $o ) {
			return ( empty( $o[ $key ] ) || ! is_numeric( $o[ $key ] ) ) ? $default : (int) $o[ $key ];
		};
		return [
			'brute_force_on'  => empty( get_option( 'loginizer_disable_brute' ) ),
			'max_retries'     => max( 1, $num( 'max_retries', 3 ) ),
			'lockout_time'    => $num( 'lockout_time', 900 ),
			'max_lockouts'    => $num( 'max_lockouts', 5 ),
			'lockouts_extend' => $num( 'lockouts_extend', 86400 ),
			'reset_retries'   => $num( 'reset_retries', 86400 ),
			'notify_email'    => $num( 'notify_email', 0 ),
			'notify_address'  => ! empty( $o['notify_email_address'] ) && is_string( $o['notify_email_address'] ) ? $o['notify_email_address'] : '',
			'trusted_ips'     => ! empty( $o['trusted_ips'] ),
			'blocked_screen'  => ! empty( $o['blocked_screen'] ),
		];
	}

	/** Loginizer's log table, or null when it does not exist. */
	private static function log_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'loginizer_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table check
		return $table === (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : null;
	}

	/**
	 * Loginizer's lockout rule for one log row: locked while the attempt count
	 * is a multiple of the retry limit and the last attempt is inside the
	 * lockout time, which is the longer one once the lockout limit is reached.
	 *
	 * @return array{0:bool,1:int|null,2:bool} locked now, end time, longer lockout.
	 */
	private static function lock_state( array $row, array $s, $now ) {
		$count = (int) ( $row['count'] ?? 0 );
		if ( $count < 1 || 0 !== $count % $s['max_retries'] ) {
			return [ false, null, false ];
		}
		$long = (int) ( $row['lockout'] ?? 0 ) >= $s['max_lockouts'];
		$span = $long ? $s['lockouts_extend'] : $s['lockout_time'];
		$time = (int) ( $row['time'] ?? 0 );
		return [ $time >= $now - $span, $time + $span, $long ];
	}

	/** The SQL condition for "locked out now" and its values, matching lock_state(). */
	private static function locked_where( array $s, $now ) {
		return [
			'`count` > 0 AND MOD(`count`, %d) = 0 AND `time` >= IF(`lockout` >= %d, %d, %d)',
			[ $s['max_retries'], $s['max_lockouts'], $now - $s['lockouts_extend'], $now - $s['lockout_time'] ],
		];
	}

	/** j***@example.com for an email address, j*** for anything else. */
	private static function mask_name( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '';
		}
		$first = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
		$at    = strrpos( $name, '@' );
		if ( false !== $at && $at > 0 && $at < strlen( $name ) - 1 ) {
			return $first . '***@' . sanitize_text_field( substr( $name, $at + 1 ) );
		}
		return $first . '***';
	}

	/**
	 * The path of a logged URL. A path that holds one of Loginizer's renamed
	 * login, admin or XML-RPC addresses is not returned.
	 */
	private static function safe_path( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		foreach ( [ [ 'loginizer_security', 'login_slug' ], [ 'loginizer_security', 'xmlrpc_slug' ], [ 'loginizer_wp_admin', 'admin_slug' ] ] as $pair ) {
			$opt  = get_option( $pair[0] );
			$slug = is_array( $opt ) && ! empty( $opt[ $pair[1] ] ) && is_string( $opt[ $pair[1] ] ) ? trim( $opt[ $pair[1] ], '/' ) : '';
			if ( '' !== $slug && false !== stripos( $path, $slug ) ) {
				return '(renamed login address)';
			}
		}
		return substr( sanitize_text_field( $path ), 0, 200 );
	}

	/** One log row as the tools return it. */
	private static function row_out( array $row, array $s, $now, $show_names ) {
		list( $locked, $until, $long ) = self::lock_state( $row, $s, $now );
		$name = (string) ( $row['username'] ?? '' );
		$time = (int) ( $row['time'] ?? 0 );
		return [
			'ip'                 => (string) ( $row['ip'] ?? '' ),
			'last_username'      => $show_names ? substr( sanitize_text_field( $name ), 0, 255 ) : self::mask_name( $name ),
			'username_masked'    => ! $show_names,
			'failed_attempts'    => (int) ( $row['count'] ?? 0 ),
			'lockouts'           => (int) ( $row['lockout'] ?? 0 ),
			'last_attempt'       => $time > 0 ? gmdate( 'c', $time ) : null,
			'url_path'           => self::safe_path( $row['url'] ?? '' ),
			'locked_out'         => $locked && $s['brute_force_on'],
			'locked_until'       => ( $locked && $s['brute_force_on'] && null !== $until ) ? gmdate( 'c', $until ) : null,
			'longer_lockout'     => $locked && $long,
		];
	}

	// ============ Read tools ============

	private static function get_security_status() {
		global $wpdb, $loginizer;
		$s     = self::settings();
		$now   = time();
		$table = self::log_table();
		$rows  = 0;
		$lock  = 0;
		if ( null !== $table ) {
			list( $where, $values ) = self::locked_where( $s, $now );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Loginizer's own table; the condition holds the placeholders
			$lock = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}", $values ) );
		}

		// Loginizer counts logins per hour: 0 holds the failed ones, 1 the successful ones.
		$failed  = 0;
		$success = 0;
		$stats   = get_option( 'loginizer_login_attempt_stats', [] );
		foreach ( is_array( $stats ) ? $stats : [] as $hour => $counts ) {
			if ( is_numeric( $hour ) && (int) $hour >= $now - DAY_IN_SECONDS && is_array( $counts ) ) {
				$failed  += isset( $counts[0] ) && is_numeric( $counts[0] ) ? (int) $counts[0] : 0;
				$success += isset( $counts[1] ) && is_numeric( $counts[1] ) ? (int) $counts[1] : 0;
			}
		}

		$methods = [ 0 => 'REMOTE_ADDR', 1 => 'HTTP_X_FORWARDED_FOR', 2 => 'HTTP_CLIENT_IP', 3 => 'custom_header' ];
		$method  = (int) get_option( 'loginizer_ip_method' );
		$custom  = 3 === $method ? get_option( 'loginizer_custom_ip_method' ) : '';
		$caller  = is_array( $loginizer ) && isset( $loginizer['current_ip'] ) && is_string( $loginizer['current_ip'] ) ? $loginizer['current_ip'] : '';
		$white   = self::entries( 'whitelist' );
		$reset   = (int) get_option( 'loginizer_last_reset' );
		$address = $s['notify_address'];

		return [
			'loginizer_version'            => (string) LOGINIZER_VERSION,
			'premium_version_active'       => defined( 'LOGINIZER_PREMIUM' ),
			'brute_force_protection_on'    => $s['brute_force_on'],
			'failed_logins_before_lockout' => $s['max_retries'],
			'lockout_seconds'              => $s['lockout_time'],
			'lockouts_before_longer_lockout' => $s['max_lockouts'],
			'longer_lockout_seconds'       => $s['lockouts_extend'],
			'failed_logins_kept_seconds'   => $s['reset_retries'],
			'email_after_lockouts'         => $s['notify_email'] > 0 ? $s['notify_email'] : null,
			'email_to'                     => '' !== $address ? self::mask_name( $address ) : 'site_admin_email',
			'only_whitelisted_may_log_in'  => $s['trusted_ips'],
			'blocked_screen_on'            => $s['blocked_screen'],
			'visitor_address_from'         => $methods[ $method ] ?? 'REMOTE_ADDR',
			'visitor_address_header'       => ( 3 === $method && is_string( $custom ) ) ? substr( sanitize_text_field( $custom ), 0, 100 ) : null,
			'blacklist_entries'            => count( self::entries( 'blacklist' ) ),
			'whitelist_entries'            => count( $white ),
			'addresses_in_failed_login_log' => $rows,
			'addresses_locked_out_now'     => $s['brute_force_on'] ? $lock : 0,
			'failed_logins_last_24h'       => $failed,
			'successful_logins_last_24h'   => $success,
			'log_last_emptied'             => $reset > 0 ? gmdate( 'c', $reset ) : null,
			'this_request_address'         => '' !== $caller ? $caller : null,
			'this_request_whitelisted'     => '' !== $caller && null !== self::entry_covering( $caller, $white ),
			'log_table_found'              => null !== $table,
			'notes'                        => 'The blacklist and lockouts stop logins only; the site stays reachable. The failed-login log holds one row per address and is emptied after failed_logins_kept_seconds.',
		];
	}

	private static function get_failed_logins( $limit, $offset, $ip, $show_names ) {
		global $wpdb;
		$s     = self::settings();
		$now   = time();
		$table = self::log_table();
		$base  = [ 'total' => 0, 'limit' => $limit, 'offset' => $offset, 'count' => 0, 'entries' => [], 'log_table_found' => null !== $table ];
		if ( null === $table ) {
			return $base;
		}
		if ( '' !== $ip ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE `ip` = %s", $ip ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `username`, `time`, `count`, `lockout`, `ip`, `url` FROM `{$table}` WHERE `ip` = %s ORDER BY `time` DESC, `ip` ASC LIMIT %d OFFSET %d", $ip, $limit, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `username`, `time`, `count`, `lockout`, `ip`, `url` FROM `{$table}` ORDER BY `time` DESC, `ip` ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		}
		$out = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$out[] = self::row_out( $row, $s, $now, $show_names );
		}
		$base['total']   = $total;
		$base['count']   = count( $out );
		$base['entries'] = $out;
		$base['note']    = 'One row per address: only the latest attempt of each address is kept.';
		return $base;
	}

	private static function get_lockouts( $limit, $offset, $show_names ) {
		global $wpdb;
		$s     = self::settings();
		$now   = time();
		$table = self::log_table();
		$base  = [
			'brute_force_protection_on' => $s['brute_force_on'],
			'total'                     => 0,
			'limit'                     => $limit,
			'offset'                    => $offset,
			'count'                     => 0,
			'lockouts'                  => [],
		];
		if ( ! $s['brute_force_on'] ) {
			$base['note'] = 'Brute-force protection is switched off in Loginizer: nobody is locked out.';
			return $base;
		}
		if ( null === $table ) {
			return $base;
		}
		list( $where, $values ) = self::locked_where( $s, $now );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Loginizer's own table; the condition holds the placeholders
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}", $values ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table; the condition holds the placeholders
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `username`, `time`, `count`, `lockout`, `ip`, `url` FROM `{$table}` WHERE {$where} ORDER BY `time` DESC, `ip` ASC LIMIT %d OFFSET %d", array_merge( $values, [ $limit, $offset ] ) ), ARRAY_A );
		$out  = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$r     = self::row_out( $row, $s, $now, $show_names );
			$out[] = [
				'ip'              => $r['ip'],
				'last_username'   => $r['last_username'],
				'username_masked' => $r['username_masked'],
				'failed_attempts' => $r['failed_attempts'],
				'lockouts'        => $r['lockouts'],
				'locked_since'    => $r['last_attempt'],
				'locked_until'    => $r['locked_until'],
				'longer_lockout'  => $r['longer_lockout'],
			];
		}
		$base['total']    = $total;
		$base['count']    = count( $out );
		$base['lockouts'] = $out;
		$base['note']     = 'A lockout stops logins from the address only. End one early with loginizer_clear_lockout.';
		return $base;
	}

	private static function list_ip_ranges( $list, $limit, $offset ) {
		$out = [ 'limit' => $limit, 'offset' => $offset ];
		foreach ( array_keys( self::LISTS ) as $one ) {
			if ( 'both' !== $list && $one !== $list ) {
				continue;
			}
			$entries = self::entries( $one );
			$page    = [];
			foreach ( array_slice( $entries, $offset, $limit, true ) as $id => $entry ) {
				$page[] = self::entry_out( $id, $entry );
			}
			$out[ $one ] = [ 'total' => count( $entries ), 'count' => count( $page ), 'entries' => $page ];
		}
		$out['only_whitelisted_may_log_in'] = self::settings()['trusted_ips'];
		$out['note']                        = 'Both lists apply to logins only. A whitelisted address skips the blacklist and the lockouts.';
		return $out;
	}

	private static function check_ip( $ip ) {
		global $wpdb;
		$s     = self::settings();
		$now   = time();
		$white = self::entries( 'whitelist' );
		$black = self::entries( 'blacklist' );
		$wid   = self::entry_covering( $ip, $white );
		$bid   = self::entry_covering( $ip, $black );

		$row   = null;
		$table = self::log_table();
		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT `username`, `time`, `count`, `lockout`, `ip`, `url` FROM `{$table}` WHERE `ip` = %s", $ip ), ARRAY_A );
		}
		$log    = is_array( $row ) ? self::row_out( $row, $s, $now, false ) : null;
		$locked = null !== $log && $log['locked_out'];

		// The order Loginizer's login check uses: whitelist, whitelist-only mode, blacklist, lockout.
		if ( ! $s['brute_force_on'] ) {
			$outcome = 'protection_off';
			$why     = 'Brute-force protection is switched off in Loginizer, so none of its address rules apply.';
		} elseif ( null !== $wid ) {
			$outcome = 'allowed';
			$why     = 'The address is whitelisted: it skips the blacklist and the lockouts.';
		} elseif ( $s['trusted_ips'] ) {
			$outcome = 'not_whitelisted';
			$why     = 'Only whitelisted addresses may log in, and this one is not on the whitelist.';
		} elseif ( null !== $bid ) {
			$outcome = 'blacklisted';
			$why     = 'A blacklist entry covers the address: logins from it are refused.';
		} elseif ( $locked ) {
			$outcome = 'locked_out';
			$why     = 'The address is locked out after failed logins until ' . $log['locked_until'] . '.';
		} else {
			$outcome = 'allowed';
			$why     = 'No Loginizer rule stops a login from this address.';
		}

		$own = false;
		foreach ( self::caller_addresses() as $caller ) {
			$own = $own || self::same_ip( $caller, $ip );
		}

		return [
			'ip'                      => $ip,
			'login_outcome'           => $outcome,
			'reason'                  => $why,
			'whitelisted'             => null !== $wid,
			'whitelist_entry'         => null !== $wid ? self::entry_out( $wid, $white[ $wid ] ) : null,
			'blacklisted'             => null !== $bid,
			'blacklist_entry'         => null !== $bid ? self::entry_out( $bid, $black[ $bid ] ) : null,
			'locked_out'              => $locked,
			'locked_until'            => $locked ? $log['locked_until'] : null,
			'failed_login_record'     => $log,
			'is_this_request_address' => $own,
		];
	}

	// ============ Write tools ============

	private static function blacklist_ip( $ip ) {
		if ( self::covers_caller( $ip, $ip ) ) {
			throw new Tool_Refusal( 'own_address', 'This is the address this request came from; blacklisting it would stop the caller logging in. Nothing was changed.' );
		}
		if ( self::is_server_address( $ip ) ) {
			throw new Tool_Refusal( 'own_address', 'This is the server\'s own address; blacklisting it would stop the site signing in to itself. Nothing was changed.' );
		}
		if ( self::is_internal_address( $ip ) ) {
			throw new Tool_Refusal( 'internal_address', 'This is a private or reserved address: a proxy, a load balancer or the server\'s own network, not a visitor. Blacklisting it could stop every login that comes through it. Nothing was changed.' );
		}
		$wid = self::entry_covering( $ip, self::entries( 'whitelist' ) );
		if ( null !== $wid ) {
			throw new Tool_Refusal( 'ip_whitelisted', 'This address is on Loginizer\'s whitelist, which is checked before the blacklist; remove whitelist entry ' . $wid . ' first. Nothing was changed.', [ 'whitelist_id' => $wid ] );
		}

		$note    = 'The blacklist stops logins from this address; the site stays reachable from it.';
		$reverse = 'To reverse: remove this entry with loginizer_remove_ip_range (list blacklist and the id; Royal MCP Pro) or under Loginizer > Brute Force > Blacklist IP.';
		$black   = self::entries( 'blacklist' );
		$bid     = self::entry_covering( $ip, $black );
		if ( null !== $bid ) {
			return [
				'blacklisted'             => true,
				'changed'                 => false,
				'was_already_blacklisted' => true,
				'ip'                      => $ip,
				'entry'                   => self::entry_out( $bid, $black[ $bid ] ),
				'note'                    => 'A blacklist entry already covers this address; nothing was changed. ' . $note,
				'how_to_reverse'          => $reverse,
			];
		}

		$id           = self::next_id( $black );
		$black[ $id ] = [ 'start' => $ip, 'end' => $ip, 'time' => time() ];
		$stored       = self::save_entries( 'blacklist', $black );
		if ( ! isset( $stored[ $id ] ) || $stored[ $id ]['start'] !== $ip || $stored[ $id ]['end'] !== $ip ) {
			throw new Tool_Refusal( 'write_not_stored', 'The blacklist entry does not read back from the database; the address is not blacklisted.', [ 'ip' => $ip ] );
		}
		return [
			'blacklisted'             => true,
			'changed'                 => true,
			'was_already_blacklisted' => false,
			'ip'                      => $ip,
			'entry'                   => self::entry_out( $id, $stored[ $id ] ),
			'blacklist_entries'       => count( $stored ),
			'note'                    => $note,
			'how_to_reverse'          => $reverse,
		];
	}

	private static function clear_lockout( $ip ) {
		global $wpdb;
		$table = self::log_table();
		if ( null === $table ) {
			throw new Tool_Refusal( 'log_table_missing', 'Loginizer\'s failed-login log table was not found on this site. Nothing was changed.' );
		}
		$s   = self::settings();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT `username`, `time`, `count`, `lockout`, `ip`, `url` FROM `{$table}` WHERE `ip` = %s", $ip ), ARRAY_A );
		$bid = self::entry_covering( $ip, self::entries( 'blacklist' ) );
		$tip = null !== $bid ? ' The address is still on the blacklist (entry ' . $bid . '), so logins from it stay refused.' : '';
		if ( ! is_array( $row ) ) {
			return [
				'cleared'        => false,
				'changed'        => false,
				'ip'             => $ip,
				'was_locked_out' => false,
				'still_blacklisted' => null !== $bid,
				'note'           => 'Loginizer holds no failed-login record for this address; nothing was changed.' . $tip,
				'how_to_reverse' => 'Nothing to reverse.',
			];
		}
		$before = self::row_out( $row, $s, time(), false );

		// The same statement Loginizer's own "Remove From Logs" runs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE `ip` = %s", $ip ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Loginizer's own table, name from the prefix
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE `ip` = %s", $ip ) );
		if ( $left > 0 ) {
			throw new Tool_Refusal( 'write_not_stored', 'The failed-login record is still in the database; the lockout was not cleared.', [ 'ip' => $ip ] );
		}
		return [
			'cleared'           => true,
			'changed'           => true,
			'ip'                => $ip,
			'was_locked_out'    => $before['locked_out'],
			'removed_record'    => [
				'failed_attempts' => $before['failed_attempts'],
				'lockouts'        => $before['lockouts'],
				'last_attempt'    => $before['last_attempt'],
			],
			'still_blacklisted' => null !== $bid,
			'note'              => 'The failed-login record of this address is gone: any lockout has ended and its count starts again from zero.' . $tip,
			'how_to_reverse'    => 'The removed record cannot be put back; to stop logins from this address again use loginizer_blacklist_ip.',
		];
	}
}
