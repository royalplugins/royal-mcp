<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Limit Login Attempts Reloaded: status, current lockouts, the lockout log,
 * the allow and deny lists, a check of one address, and unlocking one address.
 *
 * Everything is read and written through the plugin's own Config class, so the
 * tools follow its choice between site and network options. The plugin's own
 * classes live in the \LLAR namespace and are always referenced in full.
 */
class LimitLoginAttempts {

	/** Default and largest page size of the list tools. */
	const DEFAULT_LIMIT = 20;
	const MAX_LIMIT     = 100;

	/** Longest text value returned for one field. */
	const MAX_TEXT = 200;

	/** Most usernames or log rows attached to one address in a reply. */
	const MAX_PER_ADDRESS = 20;

	/** Lists the plugin keeps, as tool name => option name. */
	const LISTS = [
		'allowlist_ips'       => 'whitelist',
		'allowlist_usernames' => 'whitelist_usernames',
		'denylist_ips'        => 'blacklist',
		'denylist_usernames'  => 'blacklist_usernames',
	];

	const CLOUD_NOTE = 'This site uses the plugin\'s cloud service: live lockouts, the event log and the access rules are held there and are not shown here. What is returned is the local copy the plugin falls back to when the cloud cannot be reached.';

	public static function is_available() {
		return defined( 'LLA_PLUGIN_FILE' )
			&& class_exists( '\LLAR\Core\Config' )
			&& method_exists( '\LLAR\Core\Config', 'get' )
			&& method_exists( '\LLAR\Core\Config', 'update' );
	}

	public static function get_tools() {
		$paging = [
			'limit'  => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Rows to return, 1-' . self::MAX_LIMIT . '. Default ' . self::DEFAULT_LIMIT . '.' ],
			'offset' => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Rows to skip. Default 0.' ],
		];
		$who    = ' Administrators only (network administrators when the plugin keeps its settings for the whole network).';

		return [
			[
				'name'        => 'llar_get_status',
				'description' => 'Limit Login Attempts Reloaded status: plugin version, whether it runs in local or cloud mode, the lockout settings (allowed retries, lockout length, lockouts before a long lockout, long lockout length, how long failed attempts are remembered, lockout notifications with the notification address masked, the request headers trusted for the visitor address) and counts: active lockouts, lockouts in total, addresses with failed attempts on record, failed attempts in the last 24 hours, lockout log rows and the size of each allow and deny list. Keys, setup codes and recovery codes are never returned. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'llar_list_lockouts',
				'description' => 'Addresses Limit Login Attempts Reloaded currently locks out of logging in, latest expiry first: the address (IPv6 visitors are locked by network, so the address can be a network prefix), when the lockout ends, seconds left and the usernames the lockout log has for it (up to ' . self::MAX_PER_ADDRESS . '; usernames that are email addresses are masked). Up to ' . self::MAX_LIMIT . ' per call with limit and offset. Local mode data only. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => $paging,
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'llar_get_lockout_log',
				'description' => 'The Limit Login Attempts Reloaded lockout log, newest first. One row per address and username: how many lockouts, when the last one was, the login route (gateway), whether it was unlocked and whether the address is locked right now. The plugin keeps no per-attempt history. Usernames are text typed by visitors; those that are email addresses are masked. ip limits the log to one address. Up to ' . self::MAX_LIMIT . ' rows per call with limit and offset. Local mode data only. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => $paging + [
						'ip' => [ 'type' => 'string', 'description' => 'Only rows of this IPv4 or IPv6 address.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'llar_get_access_lists',
				'description' => 'The allow and deny lists of Limit Login Attempts Reloaded: allowlist_ips, allowlist_usernames, denylist_ips and denylist_usernames, each with its total and a page of entries. Address entries say whether they are a single address, an IPv4 CIDR block, an IPv4 range or not recognised (the plugin\'s own screen accepts any text). Usernames that are email addresses are masked. list returns one list only; limit and offset page through each list. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => $paging + [
						'list' => [ 'type' => 'string', 'enum' => array_keys( self::LISTS ), 'description' => 'Return only this list. Default: all four.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'llar_check_ip',
				'description' => 'What Limit Login Attempts Reloaded holds on one IPv4 or IPv6 address: whether it is locked out now and until when, failed attempts on record and until when they count, attempts left before the next lockout, whether the plugin treats it as allowlisted or denylisted, and its lockout log rows (up to ' . self::MAX_PER_ADDRESS . '; usernames that are email addresses are masked). verdict is one of allowlisted, denylisted, locked_out or ok. Local mode data only. Read-only.' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'ip' => [ 'type' => 'string', 'description' => 'IPv4 or IPv6 address to look up.' ],
					],
					'required'             => [ 'ip' ],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'llar_unlock_ip',
				'description' => 'End the lockout of one IPv4 or IPv6 address in Limit Login Attempts Reloaded, like the Unlock button in its log, and mark its log rows as unlocked. An IPv6 address unlocks the network it was locked under. clear_retries true also forgets the failed attempts on record for the address, so the next failed login starts a new count. The reply reads the stored lockouts again and reports an error when the address is still locked. Not reversible by a tool: the plugin locks the address again by itself after more failed logins. Refused in read-only mode and while the plugin runs in cloud mode (lockouts are then held in its cloud).' . $who,
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'ip'            => [ 'type' => 'string', 'description' => 'IPv4 or IPv6 address to unlock.' ],
						'clear_retries' => [ 'type' => 'boolean', 'description' => 'Also forget the failed attempts on record for the address. Default false.' ],
					],
					'required'             => [ 'ip' ],
					'additionalProperties' => false,
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		$refusal = self::access_refusal();
		if ( null !== $refusal ) {
			throw new \Exception( esc_html( $refusal[1] ) );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'llar_get_status':
				self::only_args( $args, [] );
				return self::get_status();

			case 'llar_list_lockouts':
				self::only_args( $args, [ 'limit', 'offset' ] );
				return self::list_lockouts(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX )
				);

			case 'llar_get_lockout_log':
				self::only_args( $args, [ 'limit', 'offset', 'ip' ] );
				return self::get_lockout_log(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					array_key_exists( 'ip', $args ) ? self::ip_arg( $args ) : null
				);

			case 'llar_get_access_lists':
				self::only_args( $args, [ 'limit', 'offset', 'list' ] );
				$list = null;
				if ( array_key_exists( 'list', $args ) ) {
					if ( ! is_string( $args['list'] ) || ! isset( self::LISTS[ $args['list'] ] ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'list must be one of: ' . esc_html( implode( ', ', array_keys( self::LISTS ) ) ) . '.' );
					}
					$list = $args['list'];
				}
				return self::get_access_lists(
					$list,
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX )
				);

			case 'llar_check_ip':
				self::only_args( $args, [ 'ip' ] );
				return self::check_ip( self::ip_arg( $args ) );

			case 'llar_unlock_ip':
				self::only_args( $args, [ 'ip', 'clear_retries' ] );
				if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
					throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
				}
				$clear = false;
				if ( array_key_exists( 'clear_retries', $args ) ) {
					if ( ! is_bool( $args['clear_retries'] ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'clear_retries must be true or false.' );
					}
					$clear = $args['clear_retries'];
				}
				$ip = self::ip_arg( $args );
				return self::logged( $name, $ip, self::unlock_ip( $ip, $clear ) );
		}
		throw new \Exception( 'Unknown Limit Login Attempts Reloaded tool: ' . esc_html( $name ) );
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

	// ============ Access ============

	/**
	 * Why the current user may not use these tools, as [ code, message ], or null.
	 * The role is checked before the plugin, so the reply does not reveal whether it is installed.
	 */
	public static function access_refusal() {
		$denied = [ 'insufficient_caps', 'You do not have permission to use Limit Login Attempts Reloaded tools.' ];
		if ( ! current_user_can( 'manage_options' ) ) {
			return $denied;
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			return $denied;
		}
		if ( ! self::is_available() ) {
			return [ 'not_available', 'Limit Login Attempts Reloaded is not active' ];
		}
		if ( self::network_wide() && ! current_user_can( 'manage_network_options' ) ) {
			return [ 'insufficient_caps', 'Limit Login Attempts Reloaded keeps its settings for the whole network here: these tools need a network administrator.' ];
		}
		return null;
	}

	/** Whether the plugin stores its data once for the whole network rather than per site. */
	public static function network_wide() {
		if ( ! is_multisite() || ! method_exists( '\LLAR\Core\Helpers', 'use_local_options' ) ) {
			return false;
		}
		return ! \LLAR\Core\Helpers::use_local_options();
	}

	/** Whether lockouts and access rules are held by the plugin's cloud service. */
	public static function cloud_mode() {
		return 'custom' === self::option( 'active_app' );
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
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be a whole number from %d to %s.', esc_html( $key ), (int) $min, PHP_INT_MAX === $max ? 'any higher value' : (string) (int) $max ) );
		}
		return $v;
	}

	/** The ip argument as one valid address in its standard spelling. */
	private static function ip_arg( array $args ) {
		$ip = isset( $args['ip'] ) && is_string( $args['ip'] ) ? self::canonical_ip( $args['ip'] ) : null;
		if ( null === $ip ) {
			throw new Tool_Refusal( 'invalid_ip', 'ip must be one valid IPv4 or IPv6 address.' );
		}
		return $ip;
	}

	// ============ Addresses and list entries ============

	/** A valid address in its standard spelling (IPv6 compressed, lower case), or null. */
	public static function canonical_ip( $ip ) {
		$ip = is_string( $ip ) ? trim( $ip ) : '';
		if ( '' === $ip || strlen( $ip ) > 45 || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		if ( false !== strpos( $ip, ':' ) && function_exists( 'inet_pton' ) && function_exists( 'inet_ntop' ) ) {
			$packed = inet_pton( $ip );
			$text   = false !== $packed ? inet_ntop( $packed ) : false;
			if ( is_string( $text ) && '' !== $text ) {
				return strtolower( $text );
			}
		}
		return strtolower( $ip );
	}

	/** An IPv4 address as a number, or null for anything else. */
	private static function v4_number( $ip ) {
		if ( ! is_string( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return null;
		}
		return (float) sprintf( '%u', ip2long( $ip ) );
	}

	/**
	 * Reads one list entry the way the plugin matches it: a single address, an IPv4
	 * CIDR block or an IPv4 range. Returns kind, the entry in its standard spelling and,
	 * for IPv4, the first and last address as numbers; null when the plugin would never match it.
	 */
	public static function parse_entry( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw || strlen( $raw ) > 100 ) {
			return null;
		}
		if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3})\/(\d{1,2})$/', $raw, $m ) ) {
			$base = self::v4_number( $m[1] );
			$bits = (int) $m[2];
			if ( null === $base || $bits > 32 ) {
				return null;
			}
			$size = pow( 2, 32 - $bits );
			$low  = floor( $base / $size ) * $size;
			return [
				'kind'  => 'cidr',
				'entry' => long2ip( (int) $low ) . '/' . $bits,
				'low'   => $low,
				'high'  => $low + $size - 1,
			];
		}
		if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3})\s*-\s*(\d{1,3}(?:\.\d{1,3}){3})$/', $raw, $m ) ) {
			$low  = self::v4_number( $m[1] );
			$high = self::v4_number( $m[2] );
			if ( null === $low || null === $high || $low > $high ) {
				return null;
			}
			return [
				'kind'  => 'range',
				'entry' => $m[1] . '-' . $m[2],
				'low'   => $low,
				'high'  => $high,
			];
		}
		$ip = self::canonical_ip( $raw );
		if ( null === $ip ) {
			return null;
		}
		$n = self::v4_number( $ip );
		return [
			'kind'  => 'single',
			'entry' => $ip,
			'low'   => $n,
			'high'  => $n,
		];
	}

	/** Whether two parsed entries share at least one address. */
	public static function entries_overlap( array $a, array $b ) {
		if ( null === $a['low'] || null === $b['low'] ) {
			return null === $a['low'] && null === $b['low'] && $a['entry'] === $b['entry'];
		}
		return $a['low'] <= $b['high'] && $b['low'] <= $a['high'];
	}

	/** The address entries of one of the plugin's lists, as trimmed non-empty strings. */
	public static function list_entries( $option ) {
		$out = [];
		foreach ( (array) self::option( $option ) as $entry ) {
			if ( is_scalar( $entry ) && '' !== trim( (string) $entry ) ) {
				$out[] = trim( (string) $entry );
			}
		}
		return $out;
	}

	/** The key the plugin files an address under: IPv6 addresses share one per network. */
	private static function rate_key( $ip ) {
		if ( method_exists( '\LLAR\Core\Helpers', 'normalize_ip_for_rate_limit' ) ) {
			$key = \LLAR\Core\Helpers::normalize_ip_for_rate_limit( $ip );
			if ( is_string( $key ) && '' !== $key ) {
				return $key;
			}
		}
		return $ip;
	}

	/** Every key a lockout of this address can be stored under. */
	private static function lockout_keys( $ip ) {
		return array_values( array_unique( [ $ip, self::rate_key( $ip ) ] ) );
	}

	/** When the lockout of an address ends, or 0 when it is not locked. */
	private static function locked_until( array $lockouts, $ip ) {
		$until = 0;
		foreach ( self::lockout_keys( $ip ) as $key ) {
			if ( isset( $lockouts[ $key ] ) ) {
				$until = max( $until, (int) $lockouts[ $key ] );
			}
		}
		return $until > time() ? $until : 0;
	}

	// ============ Stored data ============

	/** One of the plugin's options through its own reader. */
	public static function option( $name ) {
		return \LLAR\Core\Config::get( $name );
	}

	private static function map( $name ) {
		$value = self::option( $name );
		return is_array( $value ) ? $value : [];
	}

	/** One of the plugin's options read from the database again, past any cached copy. */
	public static function stored( $name ) {
		$key = 'limit_login_' . $name;
		if ( self::network_wide() ) {
			wp_cache_delete( get_current_network_id() . ':' . $key, 'site-options' );
		} else {
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		return self::option( $name );
	}

	// ============ Text ============

	/** Plain single-line text of limited length. */
	private static function text( $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( wp_check_invalid_utf8( (string) $value, true ) ) : '';
		if ( strlen( $value ) > self::MAX_TEXT ) {
			$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_TEXT ) : substr( $value, 0, self::MAX_TEXT );
		}
		return $value;
	}

	/** A username as stored; one that is an email address keeps its first character and domain only. */
	private static function username( $value ) {
		$value = self::text( $value );
		$at    = strrpos( $value, '@' );
		if ( false !== $at && $at > 0 && is_email( $value ) ) {
			return substr( $value, 0, 1 ) . '***' . substr( $value, $at );
		}
		return $value;
	}

	private static function iso( $timestamp ) {
		$timestamp = (int) $timestamp;
		return $timestamp > 0 ? gmdate( 'c', $timestamp ) : null;
	}

	/** Log rows of the plugin as a flat list, newest first. */
	private static function log_rows( array $lockouts ) {
		$rows = [];
		foreach ( self::map( 'logged' ) as $ip => $users ) {
			if ( ! is_array( $users ) ) {
				continue;
			}
			$ip     = (string) $ip;
			$locked = self::locked_until( $lockouts, $ip ) > 0;
			foreach ( $users as $name => $data ) {
				// Older rows hold the lockout count alone.
				$data   = is_array( $data ) ? $data : [ 'counter' => $data ];
				$rows[] = [
					'ip'               => self::text( $ip ),
					'username'         => self::username( (string) $name ),
					'lockouts'         => isset( $data['counter'] ) && is_numeric( $data['counter'] ) ? (int) $data['counter'] : 0,
					'last_lockout_at'  => self::iso( isset( $data['date'] ) && is_numeric( $data['date'] ) ? $data['date'] : 0 ),
					'gateway'          => isset( $data['gateway'] ) ? self::text( $data['gateway'] ) : null,
					'unlocked'         => ! empty( $data['unlocked'] ),
					'currently_locked' => $locked,
				];
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( (string) $b['last_lockout_at'], (string) $a['last_lockout_at'] );
			}
		);
		return $rows;
	}

	private static function page( array $rows, $limit, $offset ) {
		$total = count( $rows );
		$slice = array_slice( $rows, $offset, $limit );
		return [
			'total'    => $total,
			'limit'    => $limit,
			'offset'   => $offset,
			'count'    => count( $slice ),
			'has_more' => $offset + count( $slice ) < $total,
			'rows'     => $slice,
		];
	}

	// ============ Tools ============

	private static function get_status() {
		$now      = time();
		$cloud    = self::cloud_mode();
		$active   = 0;
		foreach ( self::map( 'lockouts' ) as $until ) {
			if ( (int) $until > $now ) {
				++$active;
			}
		}
		$tracked = 0;
		$retries = self::map( 'retries' );
		foreach ( self::map( 'retries_valid' ) as $key => $until ) {
			if ( (int) $until > $now && ! empty( $retries[ $key ] ) ) {
				++$tracked;
			}
		}
		// Failed attempts are counted per hour; older data is counted per day.
		$last_day = 0;
		$today    = date_i18n( 'Y-m-d' );
		foreach ( self::map( 'retries_stats' ) as $key => $count ) {
			if ( ( is_numeric( $key ) && (int) $key > $now - DAY_IN_SECONDS ) || ( ! is_numeric( $key ) && $today === $key ) ) {
				$last_day += (int) $count;
			}
		}
		$log_rows = 0;
		foreach ( self::map( 'logged' ) as $users ) {
			$log_rows += is_array( $users ) ? count( $users ) : 0;
		}

		$version = self::option( 'plugin_version' );
		if ( ! is_string( $version ) || '' === $version ) {
			$header  = get_file_data( LLA_PLUGIN_FILE, [ 'version' => 'Version' ] );
			$version = isset( $header['version'] ) ? (string) $header['version'] : '';
		}

		$notify  = array_values( array_filter( array_map( 'trim', explode( ',', (string) self::option( 'lockout_notify' ) ) ) ) );
		$email   = self::option( 'admin_notify_email' );
		$origins = [];
		foreach ( (array) self::option( 'trusted_ip_origins' ) as $origin ) {
			if ( is_string( $origin ) && '' !== $origin ) {
				$origins[] = self::text( $origin );
			}
		}
		if ( ! in_array( 'REMOTE_ADDR', $origins, true ) ) {
			$origins[] = 'REMOTE_ADDR';
		}

		$counts = [
			'active_lockouts'                => $active,
			'lockouts_total'                 => (int) self::option( 'lockouts_total' ),
			'addresses_with_failed_attempts' => $tracked,
			'failed_attempts_last_24h'       => $last_day,
			'lockout_log_rows'               => $log_rows,
		];
		foreach ( self::LISTS as $list => $option ) {
			$counts[ $list ] = count( self::list_entries( $option ) );
		}

		return [
			'plugin_version'        => self::text( $version ),
			'mode'                  => $cloud ? 'cloud' : 'local',
			'note'                  => $cloud ? self::CLOUD_NOTE : null,
			'network_wide_settings' => self::network_wide(),
			'settings'              => [
				'allowed_retries'                => (int) self::option( 'allowed_retries' ),
				'lockout_seconds'                => (int) self::option( 'lockout_duration' ),
				'lockouts_before_long_lockout'   => (int) self::option( 'allowed_lockouts' ),
				'long_lockout_seconds'           => (int) self::option( 'long_duration' ),
				'failed_attempts_kept_seconds'   => (int) self::option( 'valid_duration' ),
				'notify_on_lockout'              => array_map( [ __CLASS__, 'text' ], $notify ),
				'notify_email_after_lockouts'    => (int) self::option( 'notify_email_after' ),
				'notify_email'                   => is_string( $email ) && '' !== $email ? self::username( $email ) : null,
				'trusted_address_headers'        => $origins,
				'login_page_privacy_notice'      => ! empty( self::option( 'gdpr' ) ),
				'second_factor_enabled'          => ! empty( self::option( 'mfa_enabled' ) ),
			],
			'counts'                => $counts,
		];
	}

	private static function list_lockouts( $limit, $offset ) {
		$now      = time();
		$lockouts = self::map( 'lockouts' );

		// Usernames from the log, filed under every key their address can be locked by.
		$names = [];
		foreach ( self::map( 'logged' ) as $ip => $users ) {
			if ( ! is_array( $users ) ) {
				continue;
			}
			foreach ( self::lockout_keys( (string) $ip ) as $key ) {
				foreach ( $users as $name => $data ) {
					if ( is_array( $data ) && ! empty( $data['unlocked'] ) ) {
						continue;
					}
					$names[ $key ][ self::username( (string) $name ) ] = true;
				}
			}
		}

		$rows = [];
		foreach ( $lockouts as $key => $until ) {
			$until = (int) $until;
			if ( $until <= $now ) {
				continue;
			}
			$key    = (string) $key;
			$known  = isset( $names[ $key ] ) ? array_map( 'strval', array_keys( $names[ $key ] ) ) : [];
			$rows[] = [
				'address'         => self::text( $key ),
				'locked_until'    => self::iso( $until ),
				'seconds_left'    => $until - $now,
				'usernames'       => array_slice( $known, 0, self::MAX_PER_ADDRESS ),
				'usernames_total' => count( $known ),
			];
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['seconds_left'] <=> $a['seconds_left'];
			}
		);

		$out = self::page( $rows, $limit, $offset );
		if ( self::cloud_mode() ) {
			$out['note'] = self::CLOUD_NOTE;
		}
		return $out;
	}

	private static function get_lockout_log( $limit, $offset, $ip ) {
		$rows = self::log_rows( self::map( 'lockouts' ) );
		if ( null !== $ip ) {
			$rows = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $ip ) {
						return self::canonical_ip( $row['ip'] ) === $ip;
					}
				)
			);
		}
		$out = self::page( $rows, $limit, $offset );
		if ( self::cloud_mode() ) {
			$out['note'] = self::CLOUD_NOTE;
		}
		return $out;
	}

	private static function get_access_lists( $only, $limit, $offset ) {
		$out = [
			'limit'  => $limit,
			'offset' => $offset,
			'lists'  => [],
		];
		foreach ( self::LISTS as $list => $option ) {
			if ( null !== $only && $only !== $list ) {
				continue;
			}
			$all     = self::list_entries( $option );
			$entries = [];
			foreach ( array_slice( $all, $offset, $limit ) as $entry ) {
				if ( '_usernames' === substr( $list, -10 ) ) {
					$entries[] = self::username( $entry );
					continue;
				}
				$parsed    = self::parse_entry( $entry );
				$entries[] = [
					'entry' => self::text( $entry ),
					'kind'  => null === $parsed ? 'not_recognised' : $parsed['kind'],
				];
			}
			$out['lists'][ $list ] = [
				'total'    => count( $all ),
				'count'    => count( $entries ),
				'has_more' => $offset + count( $entries ) < count( $all ),
				'entries'  => $entries,
			];
		}
		$out['note'] = self::cloud_mode()
			? self::CLOUD_NOTE
			: 'An allowlisted address or username is never locked out or denied, also when a deny list names it.';
		return $out;
	}

	private static function check_ip( $ip ) {
		$now      = time();
		$lockouts = self::map( 'lockouts' );
		$until    = self::locked_until( $lockouts, $ip );

		// Failed attempts are filed under the address, its network key, or a hash of either.
		$retries = self::map( 'retries' );
		$valid   = self::map( 'retries_valid' );
		$count   = 0;
		$counted = 0;
		foreach ( self::lockout_keys( $ip ) as $key ) {
			foreach ( [ $key, md5( $key ) ] as $k ) {
				$count   = max( $count, isset( $retries[ $k ] ) ? (int) $retries[ $k ] : 0 );
				$counted = max( $counted, isset( $valid[ $k ] ) ? (int) $valid[ $k ] : 0 );
			}
		}
		if ( $counted <= $now ) {
			$count   = 0;
			$counted = 0;
		}
		$allowed = max( 1, (int) self::option( 'allowed_retries' ) );

		// The plugin's own decision, including entries other code adds through its filters.
		$allowlisted = true === apply_filters( 'limit_login_whitelist_ip', false, $ip ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's hook
		$denylisted  = true === apply_filters( 'limit_login_blacklist_ip', false, $ip ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's hook

		$rows = array_values(
			array_filter(
				self::log_rows( $lockouts ),
				static function ( $row ) use ( $ip ) {
					return self::canonical_ip( $row['ip'] ) === $ip;
				}
			)
		);

		if ( $allowlisted ) {
			$verdict = 'allowlisted';
		} elseif ( $denylisted ) {
			$verdict = 'denylisted';
		} else {
			$verdict = $until > 0 ? 'locked_out' : 'ok';
		}

		$key = self::rate_key( $ip );
		return [
			'ip'                           => $ip,
			'verdict'                      => $verdict,
			'locked_out'                   => $until > 0,
			'locked_until'                 => self::iso( $until ),
			'seconds_left'                 => $until > 0 ? $until - $now : 0,
			'locked_as'                    => $key !== $ip ? self::text( $key ) : null,
			'failed_attempts'              => $count,
			'failed_attempts_count_until'  => self::iso( $counted ),
			'attempts_before_next_lockout' => $allowed - ( $count % $allowed ),
			'on_allowlist'                 => $allowlisted,
			'on_denylist'                  => $denylisted,
			'log_rows_total'               => count( $rows ),
			'log_rows'                     => array_slice( $rows, 0, self::MAX_PER_ADDRESS ),
			'note'                         => self::cloud_mode() ? self::CLOUD_NOTE : null,
		];
	}

	private static function unlock_ip( $ip, $clear_retries ) {
		if ( self::cloud_mode() ) {
			throw new Tool_Refusal( 'cloud_mode', 'Limit Login Attempts Reloaded runs in cloud mode on this site: lockouts are held in its cloud and are unlocked from the plugin\'s own screen. Nothing was changed.' );
		}
		$keys     = self::lockout_keys( $ip );
		$lockouts = self::map( 'lockouts' );
		$was      = self::locked_until( $lockouts, $ip ) > 0;
		$removed  = [];
		foreach ( $keys as $key ) {
			if ( isset( $lockouts[ $key ] ) ) {
				unset( $lockouts[ $key ] );
				$removed[] = $key;
			}
		}
		if ( $removed ) {
			\LLAR\Core\Config::update( 'lockouts', $lockouts );
		}

		// Log rows of the address, or of its network, show as unlocked like in the plugin's screen.
		$marked = 0;
		if ( $removed ) {
			$log = self::map( 'logged' );
			foreach ( $log as $log_ip => $users ) {
				if ( ! is_array( $users ) || ! array_intersect( self::lockout_keys( (string) $log_ip ), $keys ) ) {
					continue;
				}
				foreach ( $users as $name => $data ) {
					$data = is_array( $data ) ? $data : [ 'counter' => $data ];
					if ( empty( $data['unlocked'] ) ) {
						$data['unlocked'] = true;
						++$marked;
					}
					$log[ $log_ip ][ $name ] = $data;
				}
			}
			if ( $marked ) {
				\LLAR\Core\Config::update( 'logged', $log );
			}
		}

		$cleared = 0;
		if ( $clear_retries ) {
			$retries = self::map( 'retries' );
			$valid   = self::map( 'retries_valid' );
			$touched = false;
			foreach ( $keys as $key ) {
				foreach ( [ $key, md5( $key ) ] as $k ) {
					if ( isset( $retries[ $k ] ) || isset( $valid[ $k ] ) ) {
						$cleared = max( $cleared, isset( $retries[ $k ] ) ? (int) $retries[ $k ] : 0 );
						unset( $retries[ $k ], $valid[ $k ] );
						$touched = true;
					}
				}
			}
			if ( $touched ) {
				\LLAR\Core\Config::update( 'retries', $retries );
				\LLAR\Core\Config::update( 'retries_valid', $valid );
			}
		}

		// Read back what the plugin now has stored.
		$after = self::stored( 'lockouts' );
		$after = is_array( $after ) ? $after : [];
		$still = self::locked_until( $after, $ip );
		if ( $still > 0 ) {
			throw new Tool_Refusal( 'not_saved', 'The lockout of ' . esc_html( $ip ) . ' is still stored after the unlock: the change did not save.' );
		}
		$retries_left = 0;
		if ( $clear_retries ) {
			$stored_retries = self::stored( 'retries' );
			$stored_retries = is_array( $stored_retries ) ? $stored_retries : [];
			foreach ( $keys as $key ) {
				foreach ( [ $key, md5( $key ) ] as $k ) {
					$retries_left = max( $retries_left, isset( $stored_retries[ $k ] ) ? (int) $stored_retries[ $k ] : 0 );
				}
			}
			if ( $retries_left > 0 ) {
				throw new Tool_Refusal( 'not_saved', 'The lockout of ' . esc_html( $ip ) . ' was removed, but its failed attempts are still stored: that part did not save.' );
			}
		}

		if ( $was ) {
			$message = 'The lockout of ' . $ip . ' was removed.';
		} elseif ( $removed ) {
			$message = $ip . ' was not locked any more; its expired lockout was removed.';
		} else {
			$message = $ip . ' was not locked out; nothing to unlock.';
		}

		return [
			'ip'                        => $ip,
			'unlocked'                  => $was,
			'was_locked'                => $was,
			'locked_now'                => false,
			'removed_lockouts'          => array_map( [ __CLASS__, 'text' ], $removed ),
			'log_rows_marked_unlocked'  => $marked,
			'retries_cleared'           => $clear_retries,
			'failed_attempts_forgotten' => $cleared,
			'message'                   => $message,
			'reverse'                   => 'No tool locks an address again: the plugin locks it by itself after more failed logins.',
		];
	}
}
