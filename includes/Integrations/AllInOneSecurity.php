<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * All-In-One Security: security score and status, login lockouts, the permanent
 * block list, failed logins, the audit log, file change results and firewall
 * settings, plus unlocking, blocking and unblocking one address.
 *
 * Only All-In-One Security's database tables are written, through its own
 * functions. Nothing here changes its settings or its firewall files.
 */
class AllInOneSecurity {

	const DEFAULT_LIMIT = 20;
	const MAX_LIMIT     = 100;

	/** Reason stored with an address blocked through these tools. */
	const BLOCK_REASON = 'manual';

	/** Largest file change results file that is read, in bytes. */
	const MAX_SCAN_FILE_BYTES = 52428800;

	/** Longest text value returned from a log row. */
	const MAX_TEXT = 300;

	/** Settings shown by the status tool: reply key => [ All-In-One Security setting, kind ]. */
	const STATUS_SETTINGS = [
		'login_lockout_enabled'                 => [ 'aiowps_enable_login_lockdown', 'bool' ],
		'max_login_attempts'                    => [ 'aiowps_max_login_attempts', 'int' ],
		'login_retry_period_minutes'            => [ 'aiowps_retry_time_period', 'int' ],
		'lockout_length_minutes'                => [ 'aiowps_lockout_time_length', 'int' ],
		'max_lockout_length_minutes'            => [ 'aiowps_max_lockout_time_length', 'int' ],
		'lock_invalid_usernames'                => [ 'aiowps_enable_invalid_username_lockdown', 'bool' ],
		'unlock_requests_allowed'               => [ 'aiowps_allow_unlock_requests', 'bool' ],
		'lockout_allow_list_enabled'            => [ 'aiowps_lockdown_enable_whitelisting', 'bool' ],
		'lockout_email_notifications'           => [ 'aiowps_enable_email_notify', 'bool' ],
		'forced_logout_enabled'                 => [ 'aiowps_enable_forced_logout', 'bool' ],
		'login_captcha_enabled'                 => [ 'aiowps_enable_login_captcha', 'bool' ],
		'login_honeypot_enabled'                => [ 'aiowps_enable_login_honeypot', 'bool' ],
		'rename_login_page_enabled'             => [ 'aiowps_enable_rename_login_page', 'bool' ],
		'cookie_brute_force_prevention_enabled' => [ 'aiowps_enable_brute_force_attack_prevention', 'bool' ],
		'login_page_allow_list_enabled'         => [ 'aiowps_enable_whitelisting', 'bool' ],
		'application_passwords_disabled'        => [ 'aiowps_disable_application_password', 'bool' ],
		'manual_registration_approval'          => [ 'aiowps_enable_manual_registration_approval', 'bool' ],
		'strong_passwords_enforced'             => [ 'aiowps_enforce_strong_password', 'bool' ],
		'not_found_detection_enabled'           => [ 'aiowps_enable_404_logging', 'bool' ],
		'maintenance_mode_enabled'              => [ 'aiowps_site_lockout', 'bool' ],
		'file_editing_disabled'                 => [ 'aiowps_disable_file_editing', 'bool' ],
		'automated_file_change_scan'            => [ 'aiowps_enable_automated_fcd_scan', 'bool' ],
		'file_changes_detected'                 => [ 'aiowps_fcds_change_detected', 'bool' ],
		'comment_spambot_blocking'              => [ 'aiowps_enable_spambot_blocking', 'bool' ],
		'debug_logging_enabled'                 => [ 'aiowps_enable_debug', 'bool' ],
	];

	/** Settings shown by the firewall tool: reply key => [ All-In-One Security setting, kind ]. */
	const FIREWALL_SETTINGS = [
		'basic_firewall_rules'                  => [ 'aiowps_enable_basic_firewall', 'bool' ],
		'max_file_upload_size_mb'               => [ 'aiowps_max_file_upload_size', 'int' ],
		'xmlrpc_blocked_completely'             => [ 'aiowps_enable_pingback_firewall', 'bool' ],
		'xmlrpc_pingback_disabled'              => [ 'aiowps_disable_xmlrpc_pingback_methods', 'bool' ],
		'rss_and_atom_feeds_disabled'           => [ 'aiowps_disable_rss_and_atom_feeds', 'bool' ],
		'debug_log_file_access_blocked'         => [ 'aiowps_block_debug_log_file_access', 'bool' ],
		'directory_listing_disabled'            => [ 'aiowps_disable_index_views', 'bool' ],
		'trace_and_track_disabled'              => [ 'aiowps_disable_trace_and_track', 'bool' ],
		'proxy_comment_posting_forbidden'       => [ 'aiowps_forbid_proxy_comments', 'bool' ],
		'bad_query_strings_denied'              => [ 'aiowps_deny_bad_query_strings', 'bool' ],
		'advanced_character_filter'             => [ 'aiowps_advanced_char_string_filter', 'bool' ],
		'legacy_5g_rules'                       => [ 'aiowps_enable_5g_firewall', 'bool' ],
		'6g_rules'                              => [ 'aiowps_enable_6g_firewall', 'bool' ],
		'6g_blocked_request_methods'            => [ 'aiowps_6g_block_request_methods', 'list' ],
		'6g_block_query_strings'                => [ 'aiowps_6g_block_query', 'bool' ],
		'6g_block_request_strings'              => [ 'aiowps_6g_block_request', 'bool' ],
		'6g_block_referrers'                    => [ 'aiowps_6g_block_referrers', 'bool' ],
		'6g_block_user_agents'                  => [ 'aiowps_6g_block_agents', 'bool' ],
		'fake_googlebots_blocked'               => [ 'aiowps_block_fake_googlebots', 'bool' ],
		'blank_user_agent_and_referer_posts_banned' => [ 'aiowps_ban_post_blank_headers', 'bool' ],
		'custom_htaccess_rules_enabled'         => [ 'aiowps_enable_custom_rules', 'bool' ],
		'hotlinking_prevented'                  => [ 'aiowps_prevent_hotlinking', 'bool' ],
		'user_enumeration_prevented'            => [ 'aiowps_prevent_users_enumeration', 'bool' ],
		'unauthorized_rest_requests_disallowed' => [ 'aiowps_disallow_unauthorized_rest_requests', 'bool' ],
		'firewall_block_list_enabled'           => [ 'aiowps_enable_blacklisting', 'bool' ],
		'http_authentication_admin'             => [ 'aiowps_http_authentication_admin', 'bool' ],
		'http_authentication_frontend'          => [ 'aiowps_http_authentication_frontend', 'bool' ],
	];

	public static function is_available() {
		return class_exists( '\AIO_WP_Security' )
			&& isset( $GLOBALS['aio_wp_security'] )
			&& is_object( $GLOBALS['aio_wp_security'] )
			&& class_exists( '\AIOWPSecurity_Blocking' );
	}

	public static function get_tools() {
		$limit  = [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Rows to return, 1-' . self::MAX_LIMIT . '. Default ' . self::DEFAULT_LIMIT . '.' ];
		$offset = [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Rows to skip, for paging. Default 0.' ];
		$one_ip = [
			'type'                 => 'object',
			'properties'           => [
				'ip' => [ 'type' => 'string', 'description' => 'One IPv4 or IPv6 address. Ranges are not accepted.' ],
			],
			'required'             => [ 'ip' ],
			'additionalProperties' => false,
		];

		return [
			[
				'name'        => 'aios_get_security_status',
				'description' => 'All-In-One Security status: plugin version, whether its Premium add-on is active, the security score (points, achievable points, percent, points per category and whether each critical feature is on), how many addresses are locked out now, how many are on the permanent block list, failed logins and firewall rule hits in the last 24 hours, and the main login security settings as on/off values and numbers. Secret words, the renamed login address, passwords and keys are never returned. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_list_locked_ips',
				'description' => 'Addresses All-In-One Security has locked out right now (login lockouts that have not been released yet), newest first: address, the username and user ID the lockout was recorded for, the reason, when it started and when it ends. Usernames are text typed at the login form. Up to ' . self::MAX_LIMIT . ' rows per call (default ' . self::DEFAULT_LIMIT . '), with the total. Unlock keys are never returned. On multisite this is the current site\'s list. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'  => $limit,
						'offset' => $offset,
						'ip'     => [ 'type' => 'string', 'description' => 'Only lockouts of this one IPv4 or IPv6 address.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_list_blocked_ips',
				'description' => 'All-In-One Security\'s permanent block list, newest first: address, reason, country code when stored, and when it was added. All-In-One Security turns away visitors from these addresses while they are not signed in. Up to ' . self::MAX_LIMIT . ' rows per call (default ' . self::DEFAULT_LIMIT . '), with the total. This is not the firewall block list from its settings. On multisite this is the current site\'s list. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'  => $limit,
						'offset' => $offset,
						'ip'     => [ 'type' => 'string', 'description' => 'Only the entry for this one IPv4 or IPv6 address.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_get_failed_logins',
				'description' => 'Failed logins All-In-One Security recorded in its audit log, newest first: time, address, the username that was tried, whether that username exists on the site, and country code when stored. Usernames are text typed at the login form. Up to ' . self::MAX_LIMIT . ' rows per call (default ' . self::DEFAULT_LIMIT . '), with the total. Rows are kept only as long as the audit log keeps them. On multisite only the current site\'s rows. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'    => $limit,
						'offset'   => $offset,
						'ip'       => [ 'type' => 'string', 'description' => 'Only failed logins from this one IPv4 or IPv6 address.' ],
						'username' => [ 'type' => 'string', 'maxLength' => 60, 'description' => 'Only rows recorded under this exact username.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_get_audit_log',
				'description' => 'All-In-One Security\'s audit log, newest first: time, event type (for example plugin_activated, successful_login, failed_login, rule_triggered, user_deleted), level, username, address, country code when stored, and the event details. Long text is shortened to ' . self::MAX_TEXT . ' characters and stack traces are never returned. Up to ' . self::MAX_LIMIT . ' rows per call (default ' . self::DEFAULT_LIMIT . '), with the total. On multisite only the current site\'s rows. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'limit'      => $limit,
						'offset'     => $offset,
						'event_type' => [ 'type' => 'string', 'maxLength' => 25, 'description' => 'Only this event type, for example failed_login or plugin_updated (lowercase letters, digits and underscores).' ],
						'level'      => [ 'type' => 'string', 'maxLength' => 25, 'description' => 'Only this level, for example info or warning.' ],
						'ip'         => [ 'type' => 'string', 'description' => 'Only rows from this one IPv4 or IPv6 address.' ],
						'username'   => [ 'type' => 'string', 'maxLength' => 60, 'description' => 'Only rows recorded under this exact username.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_get_file_changes',
				'description' => 'Results of All-In-One Security\'s last file change scan: when it ran, how many files it tracks, how many were added, removed and changed, and those files (path inside the site, last modified time, size, and for changed files the reason). Up to ' . self::MAX_LIMIT . ' files per call (default ' . self::DEFAULT_LIMIT . '); the full file inventory is never returned. Also the scan schedule settings. Does not start a scan. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => [
						'type'   => [ 'type' => 'string', 'enum' => [ 'all', 'added', 'removed', 'changed' ], 'description' => 'Which files to list. Default all.' ],
						'limit'  => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Files to return, 1-' . self::MAX_LIMIT . '. Default ' . self::DEFAULT_LIMIT . '.' ],
						'offset' => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Files to skip, for paging. Default 0.' ],
					],
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_get_firewall_settings',
				'description' => 'All-In-One Security\'s firewall settings as on/off values: basic rules, XML-RPC and feed blocking, the 6G rules and which request methods they block, bad query string and character filters, fake search bot blocking, REST and user enumeration protection, HTTP authentication switches, and whether the firewall is set up. For the firewall block list, the blocked user-agent list and the firewall allow list only the number of entries is returned. Custom rules, credentials, secret words and the renamed login address are never returned. Nothing can be changed with this tool. Read-only. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				],
			],
			[
				'name'        => 'aios_unlock_ip',
				'description' => 'End All-In-One Security\'s current login lockout for one address, like Unlock on its Locked IP addresses list. Only its lockout table is changed; no settings or configuration files are touched. The reply reports what is stored afterwards. It cannot be reversed with a tool: All-In-One Security locks the address again if it breaks the login rules again, and aios_block_ip keeps an address out for good. Does not remove the address from the permanent block list (use aios_unblock_ip). Refused in read-only mode. Administrators only.',
				'inputSchema' => $one_ip,
			],
			[
				'name'        => 'aios_block_ip',
				'description' => 'Add one address to All-In-One Security\'s permanent block list, with its own function. All-In-One Security then turns away visitors from that address while they are not signed in; the block does not expire. Only its block table is changed; no .htaccess, firewall or other configuration file is rewritten and no setting is changed. Refused for the address this request came from, the server\'s own addresses, loopback, private and reserved ranges, and proxies the site trusts. The reply reports the stored entry. To reverse it use aios_unblock_ip with the same address. Refused in read-only mode. Administrators only.',
				'inputSchema' => $one_ip,
			],
			[
				'name'        => 'aios_unblock_ip',
				'description' => 'Remove one address from All-In-One Security\'s permanent block list, with its own function. Only its block table is changed; no .htaccess, firewall or other configuration file is rewritten and no setting is changed. Does not change the firewall block list in its settings and does not end a login lockout (use aios_unlock_ip). The reply reports what was removed and what is stored afterwards. To reverse it use aios_block_ip with the same address. Refused in read-only mode. Administrators only.',
				'inputSchema' => $one_ip,
			],
		];
	}

	/** A username tried at login, with an e-mail address cut to its first character and domain. */
	private static function tried_name( $value, $max ) {
		$name = self::text( $value, $max );
		if ( is_string( $name ) && false !== strpos( $name, '@' ) && is_email( $name ) ) {
			list( $local, $domain ) = explode( '@', $name, 2 );
			return substr( $local, 0, 1 ) . '***@' . $domain;
		}
		return $name;
	}

	public static function execute_tool( $name, $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use All-In-One Security tools.' );
		}
		if ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			throw new \Exception( 'You do not have permission to use All-In-One Security tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'All-In-One Security is not active' );
		}
		// A site can set its own capability for All-In-One Security's screens; honour it as well.
		if ( defined( 'AIOWPSEC_MANAGEMENT_PERMISSION' ) && is_string( AIOWPSEC_MANAGEMENT_PERMISSION ) && '' !== AIOWPSEC_MANAGEMENT_PERMISSION && ! current_user_can( AIOWPSEC_MANAGEMENT_PERMISSION ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have the capability this site requires for All-In-One Security.' );
		}
		$args = is_array( $args ) ? $args : [];

		switch ( $name ) {
			case 'aios_get_security_status':
				self::only_args( $args, [] );
				return self::get_security_status();

			case 'aios_list_locked_ips':
				self::only_args( $args, [ 'limit', 'offset', 'ip' ] );
				return self::list_locked_ips(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					self::ip_filter( $args )
				);

			case 'aios_list_blocked_ips':
				self::only_args( $args, [ 'limit', 'offset', 'ip' ] );
				return self::list_blocked_ips(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					self::ip_filter( $args )
				);

			case 'aios_get_failed_logins':
				self::only_args( $args, [ 'limit', 'offset', 'ip', 'username' ] );
				return self::get_audit_rows(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					[
						'event_type' => 'failed_login',
						'ip'         => self::ip_filter( $args ),
						'username'   => self::text_filter( $args, 'username', 60 ),
					],
					true
				);

			case 'aios_get_audit_log':
				self::only_args( $args, [ 'limit', 'offset', 'event_type', 'level', 'ip', 'username' ] );
				return self::get_audit_rows(
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX ),
					[
						'event_type' => self::slug_filter( $args, 'event_type' ),
						'level'      => self::slug_filter( $args, 'level' ),
						'ip'         => self::ip_filter( $args ),
						'username'   => self::text_filter( $args, 'username', 60 ),
					],
					false
				);

			case 'aios_get_file_changes':
				self::only_args( $args, [ 'type', 'limit', 'offset' ] );
				$type = 'all';
				if ( array_key_exists( 'type', $args ) ) {
					if ( ! is_string( $args['type'] ) || ! in_array( $args['type'], [ 'all', 'added', 'removed', 'changed' ], true ) ) {
						throw new Tool_Refusal( 'invalid_argument', 'type must be one of: all, added, removed, changed.' );
					}
					$type = $args['type'];
				}
				return self::get_file_changes(
					$type,
					self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT ),
					self::int_arg( $args, 'offset', 0, 0, PHP_INT_MAX )
				);

			case 'aios_get_firewall_settings':
				self::only_args( $args, [] );
				return self::get_firewall_settings();

			case 'aios_unlock_ip':
			case 'aios_block_ip':
			case 'aios_unblock_ip':
				self::only_args( $args, [ 'ip' ] );
				if ( \Royal_MCP\MCP\Server::read_only_mode() ) {
					throw new Tool_Refusal( 'read_only_mode', 'This site is in read-only mode: tools that change the site are switched off.' );
				}
				$ip = self::require_ip( $args );
				if ( 'aios_unlock_ip' === $name ) {
					return self::logged( $name, $ip, self::unlock_ip( $ip ) );
				}
				return self::logged( $name, $ip, 'aios_block_ip' === $name ? self::block_ip( $ip ) : self::unblock_ip( $ip ) );
		}
		throw new \Exception( 'Unknown All-In-One Security tool: ' . esc_html( $name ) );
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

	/** The required address of a write tool, in its standard spelling. */
	private static function require_ip( array $args ) {
		if ( ! array_key_exists( 'ip', $args ) || ! is_string( $args['ip'] ) || '' === trim( $args['ip'] ) ) {
			throw new Tool_Refusal( 'invalid_argument', 'ip is required: one IPv4 or IPv6 address.' );
		}
		$ip = self::normal_ip( trim( $args['ip'] ) );
		if ( null === $ip ) {
			throw new Tool_Refusal( 'invalid_argument', 'ip must be one valid IPv4 or IPv6 address. Ranges are not accepted.' );
		}
		return $ip;
	}

	/** An optional address filter, or null when it is not given. */
	private static function ip_filter( array $args ) {
		if ( ! array_key_exists( 'ip', $args ) ) {
			return null;
		}
		$ip = is_string( $args['ip'] ) ? self::normal_ip( trim( $args['ip'] ) ) : null;
		if ( null === $ip ) {
			throw new Tool_Refusal( 'invalid_argument', 'ip must be one valid IPv4 or IPv6 address.' );
		}
		return $ip;
	}

	/** An optional exact-match text filter, or null when it is not given. */
	private static function text_filter( array $args, $key, $max ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return null;
		}
		$v = $args[ $key ];
		if ( ! is_string( $v ) || '' === trim( $v ) || strlen( $v ) > $max ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be text of 1 to %d characters.', $key, $max ) );
		}
		return trim( $v );
	}

	/** An optional filter made of lowercase letters, digits and underscores, or null. */
	private static function slug_filter( array $args, $key ) {
		if ( ! array_key_exists( $key, $args ) ) {
			return null;
		}
		$v = $args[ $key ];
		if ( ! is_string( $v ) || ! preg_match( '/^[a-z0-9_]{1,25}$/', $v ) ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be 1 to 25 lowercase letters, digits or underscores.', $key ) );
		}
		return $v;
	}

	// ============ Addresses ============

	/** The standard spelling of one address, or null when it is not a valid address. */
	private static function normal_ip( $ip ) {
		if ( ! is_string( $ip ) || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validated above
		$text   = false === $packed ? false : inet_ntop( $packed );
		return false === $text ? $ip : $text;
	}

	/** The address as bytes, with an IPv4-mapped IPv6 address reduced to its IPv4 form; false when invalid. */
	private static function packed_ip( $ip ) {
		if ( ! is_string( $ip ) || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validated above
		if ( false !== $packed && 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			$packed = substr( $packed, 12 );
		}
		return $packed;
	}

	private static function same_ip( $a, $b ) {
		$pa = self::packed_ip( $a );
		return false !== $pa && $pa === self::packed_ip( $b );
	}

	/** Every address this request can be said to come from. */
	private static function caller_ips() {
		$ips = [ (string) \Royal_MCP\MCP\Server::resolve_client_ip() ];
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ips[] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		// The address All-In-One Security itself sees for this request is the one a block would act on.
		// Its server-detected lookup is used because its full lookup asks an outside service when the
		// request comes from this machine; loopback and this server's address are refused on their own.
		if ( method_exists( '\AIOS_Helper', 'get_server_detected_user_ip_address' ) ) {
			$ips[] = (string) \AIOS_Helper::get_server_detected_user_ip_address();
		}
		return array_values( array_unique( array_filter( $ips, static function ( $ip ) {
			return is_string( $ip ) && '' !== $ip;
		} ) ) );
	}

	/** Why an address must not be blocked: [ code, message ], or null when it may be. */
	private static function block_refusal( $ip ) {
		foreach ( self::caller_ips() as $caller ) {
			if ( self::same_ip( $ip, $caller ) ) {
				return [ 'own_address', 'This is the address this request came from; blocking it would lock the caller out.' ];
			}
		}
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		if ( '' !== $server && self::same_ip( $ip, $server ) ) {
			return [ 'own_address', 'This is the server\'s own address; blocking it would stop the site calling itself.' ];
		}
		foreach ( (array) apply_filters( 'royal_mcp_trusted_proxies', [] ) as $proxy ) {
			if ( is_string( $proxy ) && self::same_ip( $ip, $proxy ) ) {
				return [ 'trusted_proxy', 'This is one of the proxies the site trusts; blocking it would cut off every visitor who comes through it.' ];
			}
		}
		$packed = self::packed_ip( $ip );
		$plain  = false === $packed ? false : inet_ntop( $packed );
		if ( false === $plain || false === filter_var( $plain, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return [ 'internal_address', 'This is a loopback, private or reserved address: the server itself, a proxy or a load balancer, not a visitor. Blocking it could cut off the site or every visitor behind it.' ];
		}
		return null;
	}

	// ============ Tables ============

	private static function lockout_table() {
		global $wpdb;
		return $wpdb->prefix . 'aiowps_login_lockdown';
	}

	private static function block_table() {
		global $wpdb;
		return $wpdb->prefix . 'aiowps_permanent_block';
	}

	/** The audit log is one table for the whole network. */
	private static function audit_table() {
		global $wpdb;
		return $wpdb->get_blog_prefix( 0 ) . 'aiowps_audit_log';
	}

	/** Stops with a plain message when a table All-In-One Security should have made is missing. */
	private static function require_table( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( null === $found || strtolower( (string) $found ) !== strtolower( $table ) ) {
			throw new Tool_Refusal( 'table_missing', 'An All-In-One Security database table is missing. Open its dashboard once so it can create its tables, then try again.' );
		}
	}

	/** Stops when the last query failed, so a failed read is never reported as an empty list. */
	private static function require_query_ok( $result ) {
		global $wpdb;
		if ( null === $result && '' !== (string) $wpdb->last_error ) {
			throw new \Exception( 'All-In-One Security\'s data could not be read: the database query failed.' );
		}
	}

	/** A row count, or null when it could not be read. */
	private static function safe_count( $sql ) {
		global $wpdb;
		$shown = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by the caller
		$n = $wpdb->get_var( $sql );
		$wpdb->suppress_errors( $shown );
		return null === $n ? null : (int) $n;
	}

	private static function iso( $unix ) {
		$unix = (int) $unix;
		return $unix > 0 ? gmdate( 'c', $unix ) : null;
	}

	/** Plain one-line text, shortened. */
	private static function text( $value, $max = self::MAX_TEXT ) {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		if ( strlen( $value ) > $max ) {
			$value = substr( $value, 0, $max ) . '...';
		}
		return $value;
	}

	// ============ Settings ============

	/** One All-In-One Security setting; firewall settings live in its firewall file first. */
	private static function setting( $key, $firewall_first = false ) {
		global $aio_wp_security;
		if ( $firewall_first ) {
			$value = self::firewall_value( $key );
			if ( null !== $value ) {
				return $value;
			}
		}
		if ( isset( $aio_wp_security->configs ) && is_object( $aio_wp_security->configs ) && method_exists( $aio_wp_security->configs, 'get_value' ) ) {
			return $aio_wp_security->configs->get_value( $key );
		}
		return '';
	}

	/** A value from All-In-One Security's firewall settings file, or null when there is none. */
	private static function firewall_value( $key ) {
		if ( ! class_exists( '\AIOS_Firewall_Resource' ) || ! isset( $GLOBALS[ \AIOS_Firewall_Resource::CONFIG ] ) ) {
			return null;
		}
		$config = $GLOBALS[ \AIOS_Firewall_Resource::CONFIG ];
		if ( ! is_object( $config ) || ! method_exists( $config, 'get_value' ) ) {
			return null;
		}
		try {
			return $config->get_value( $key );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** Settings from a fixed list only, as booleans, numbers or short lists. */
	private static function allowed_settings( array $map, $firewall_first ) {
		$out = [];
		foreach ( $map as $label => $def ) {
			$value = self::setting( $def[0], $firewall_first );
			if ( 'int' === $def[1] ) {
				$out[ $label ] = is_numeric( $value ) ? (int) $value : null;
			} elseif ( 'list' === $def[1] ) {
				$list = [];
				foreach ( is_array( $value ) ? $value : [] as $item ) {
					if ( is_scalar( $item ) && count( $list ) < 20 ) {
						$list[] = self::text( $item, 20 );
					}
				}
				$out[ $label ] = $list;
			} else {
				$out[ $label ] = is_array( $value ) ? ! empty( $value ) : ( true === $value || '1' === (string) $value );
			}
		}
		return $out;
	}

	/** Number of non-empty entries in a list setting stored as lines of text or as an array. */
	private static function count_entries( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\R/', $value );
		}
		if ( ! is_array( $value ) ) {
			return 0;
		}
		$n = 0;
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				++$n;
			}
		}
		return $n;
	}

	// ============ Read tools ============

	private static function get_security_status() {
		global $wpdb;

		$since   = time() - DAY_IN_SECONDS;
		$lockout = self::lockout_table();
		$block   = self::block_table();
		$audit   = self::audit_table();
		$site    = (int) get_current_blog_id();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are built from the database prefix
		$counts = [
			'locked_ips_now'            => self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$lockout} WHERE released > UNIX_TIMESTAMP() AND 1 = %d", 1 ) ),
			'permanently_blocked_ips'   => self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$block} WHERE 1 = %d", 1 ) ),
			'failed_logins_last_24h'    => self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$audit} WHERE event_type = %s AND created >= %d AND ( 0 = %d OR site_id = %d )", 'failed_login', $since, is_multisite() ? 1 : 0, $site ) ),
			'firewall_rule_hits_last_24h' => self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$audit} WHERE event_type = %s AND created >= %d AND ( 0 = %d OR site_id = %d )", 'rule_triggered', $since, is_multisite() ? 1 : 0, $site ) ),
		];
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

		return [
			'plugin_version'  => defined( 'AIO_WP_SECURITY_VERSION' ) ? self::text( AIO_WP_SECURITY_VERSION, 20 ) : null,
			'premium_active'  => defined( 'AIOWPSECURITY_NOADS_B' ) && AIOWPSECURITY_NOADS_B,
			'security_score'  => self::security_score(),
			'counts'          => $counts,
			'counts_note'     => 'A count of null means that table could not be read.',
			'settings'        => self::allowed_settings( self::STATUS_SETTINGS, false ),
			'firewall_set_up' => self::firewall_set_up(),
			'multisite'       => is_multisite(),
		];
	}

	/** The score All-In-One Security shows on its dashboard, worked out by its own feature manager. */
	private static function security_score() {
		if ( ! class_exists( '\AIOWPSecurity_Feature_Item_Manager' ) ) {
			return [ 'available' => false, 'note' => 'This version of All-In-One Security does not expose its security score.' ];
		}
		$level = ob_get_level();
		ob_start();
		try {
			$manager = new \AIOWPSecurity_Feature_Item_Manager();
			$manager->check_feature_status_and_recalculate_points();
			$points = (int) $manager->get_total_site_points();
			$max    = (int) $manager->get_total_achievable_points();

			$categories = [];
			if ( method_exists( $manager, 'get_feature_category_points_breakdown' ) ) {
				foreach ( (array) $manager->get_feature_category_points_breakdown() as $id => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$categories[] = [
						'id'                => self::text( $id, 60 ),
						'name'              => self::text( $row['name'] ?? '', 100 ),
						'points'            => (int) ( $row['achieved_points'] ?? 0 ),
						'achievable_points' => (int) ( $row['achievable_points'] ?? 0 ),
					];
				}
			}

			$critical = [];
			if ( method_exists( '\AIOWPSecurity_Feature_Item_Manager', 'get_critical_features' ) ) {
				foreach ( (array) \AIOWPSecurity_Feature_Item_Manager::get_critical_features() as $id => $row ) {
					$item = $manager->get_feature_item_by_id( $id );
					if ( ! is_object( $item ) || ! method_exists( $item, 'is_active' ) ) {
						continue;
					}
					$critical[] = [
						'id'     => self::text( $id, 80 ),
						'name'   => self::text( is_array( $row ) ? ( $row['name'] ?? '' ) : '', 100 ),
						'active' => (bool) $item->is_active(),
					];
				}
			}

			$score = [
				'available'         => true,
				'points'            => $points,
				'achievable_points' => $max,
				'percent'           => $max > 0 ? (int) round( 100 * $points / $max ) : null,
				'categories'        => $categories,
				'critical_features' => $critical,
			];
		} catch ( \Throwable $e ) {
			$score = [ 'available' => false, 'note' => 'All-In-One Security could not work out its security score in this request.' ];
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		return $score;
	}

	/** Whether All-In-One Security reports its firewall as set up; null when it cannot say. */
	private static function firewall_set_up() {
		if ( ! method_exists( '\AIOWPSecurity_Utility_Firewall', 'is_firewall_setup' ) ) {
			return null;
		}
		try {
			return (bool) \AIOWPSecurity_Utility_Firewall::is_firewall_setup();
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	private static function list_locked_ips( $limit, $offset, $ip ) {
		global $wpdb;
		$table = self::lockout_table();
		self::require_table( $table );

		$where  = 'released > UNIX_TIMESTAMP() AND 1 = %d';
		$values = [ 1 ];
		if ( null !== $ip ) {
			$where   .= ' AND failed_login_ip = %s';
			$values[] = $ip;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is built from the database prefix; values are bound
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $values ) );
		self::require_query_ok( $total );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, user_login, created, released, failed_login_ip, lock_reason FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $values, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		self::require_query_ok( $rows );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

		$out = [];
		foreach ( (array) $rows as $row ) {
			$out[] = self::format_lockout( $row );
		}
		return [
			'total'   => (int) $total,
			'limit'   => $limit,
			'offset'  => $offset,
			'count'   => count( $out ),
			'entries' => $out,
		];
	}

	private static function format_lockout( array $row ) {
		return [
			'id'          => (int) $row['id'],
			'ip'          => self::text( $row['failed_login_ip'], 100 ),
			'username'    => self::tried_name( $row['user_login'], 150 ),
			'user_id'     => (int) $row['user_id'],
			'reason'      => self::text( $row['lock_reason'], 128 ),
			'locked_at'   => self::iso( $row['created'] ),
			'releases_at' => self::iso( $row['released'] ),
		];
	}

	private static function list_blocked_ips( $limit, $offset, $ip ) {
		global $wpdb;
		$table = self::block_table();
		self::require_table( $table );

		$where  = '1 = %d';
		$values = [ 1 ];
		if ( null !== $ip ) {
			$where   .= ' AND blocked_ip = %s';
			$values[] = $ip;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name is built from the database prefix; values are bound
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $values ) );
		self::require_query_ok( $total );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, blocked_ip, block_reason, country_origin, blocked_date, created FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $values, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		self::require_query_ok( $rows );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

		$out = [];
		foreach ( (array) $rows as $row ) {
			$out[] = self::format_block( $row );
		}
		return [
			'total'   => (int) $total,
			'limit'   => $limit,
			'offset'  => $offset,
			'count'   => count( $out ),
			'entries' => $out,
		];
	}

	private static function format_block( array $row ) {
		return [
			'id'                   => (int) $row['id'],
			'ip'                   => self::text( $row['blocked_ip'], 100 ),
			'reason'               => self::text( $row['block_reason'], 128 ),
			'country'              => '' !== (string) $row['country_origin'] ? self::text( $row['country_origin'], 50 ) : null,
			'blocked_at'           => self::iso( $row['created'] ),
			'blocked_at_site_time' => self::text( $row['blocked_date'], 30 ),
		];
	}

	/** Permanent block list rows stored for one address, in any spelling given. */
	private static function block_rows( array $spellings ) {
		global $wpdb;
		$table = self::block_table();
		$marks = implode( ', ', array_fill( 0, count( $spellings ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is built from the database prefix; one placeholder per value
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, blocked_ip, block_reason, country_origin, blocked_date, created FROM {$table} WHERE blocked_ip IN ( {$marks} ) ORDER BY id ASC LIMIT 50", $spellings ), ARRAY_A );
		self::require_query_ok( $rows );
		return (array) $rows;
	}

	/** Lockout rows still in force for one address. */
	private static function active_lockout_rows( $ip ) {
		global $wpdb;
		$table = self::lockout_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is built from the database prefix
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, user_login, created, released, failed_login_ip, lock_reason FROM {$table} WHERE released > UNIX_TIMESTAMP() AND failed_login_ip = %s ORDER BY id ASC LIMIT 50", $ip ), ARRAY_A );
		self::require_query_ok( $rows );
		return (array) $rows;
	}

	private static function get_audit_rows( $limit, $offset, array $filters, $failed_logins ) {
		global $wpdb;
		$table = self::audit_table();
		self::require_table( $table );

		$where  = [ '1 = %d' ];
		$values = [ 1 ];
		if ( is_multisite() ) {
			$where[]  = 'site_id = %d';
			$values[] = (int) get_current_blog_id();
		}
		foreach ( [ 'event_type', 'level', 'ip', 'username' ] as $column ) {
			if ( isset( $filters[ $column ] ) && null !== $filters[ $column ] ) {
				$where[]  = "`{$column}` = %s";
				$values[] = $filters[ $column ];
			}
		}
		$where = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table and column names are fixed; values are bound
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $values ) );
		self::require_query_ok( $total );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, username, ip, level, event_type, details, created, country_code FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $values, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		self::require_query_ok( $rows );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

		$out = [];
		foreach ( (array) $rows as $row ) {
			$details = json_decode( (string) $row['details'], true );
			$entry   = [
				'id'       => (int) $row['id'],
				'time'     => self::iso( $row['created'] ),
				'ip'       => self::text( $row['ip'], 45 ),
				'username' => self::tried_name( $row['username'], 100 ),
				'country'  => '' !== (string) $row['country_code'] ? self::text( $row['country_code'], 50 ) : null,
			];
			if ( $failed_logins ) {
				$tried = is_array( $details ) && isset( $details['failed_login'] ) && is_array( $details['failed_login'] ) ? $details['failed_login'] : [];
				if ( isset( $tried['username'] ) && is_scalar( $tried['username'] ) ) {
					$entry['username'] = self::tried_name( $tried['username'], 100 );
				}
				$entry['username_exists'] = array_key_exists( 'known', $tried ) ? (bool) $tried['known'] : null;
			} else {
				$entry['event_type'] = self::text( $row['event_type'], 25 );
				$entry['level']      = self::text( $row['level'], 25 );
				$entry['details']    = is_array( $details ) ? self::clean_details( $details, 0 ) : self::text( $row['details'] );
			}
			$out[] = $entry;
		}
		return [
			'total'   => (int) $total,
			'limit'   => $limit,
			'offset'  => $offset,
			'count'   => count( $out ),
			'entries' => $out,
		];
	}

	/** Event details as plain data: bounded depth and size, short text, no secret-looking fields. */
	private static function clean_details( array $data, $depth ) {
		$out = [];
		$n   = 0;
		foreach ( $data as $key => $value ) {
			if ( ++$n > 30 ) {
				$out['more'] = 'Further fields were left out.';
				break;
			}
			$key = is_int( $key ) ? $key : self::text( $key, 60 );
			if ( is_string( $key ) && preg_match( '/pass|secret|token|salt|cookie|nonce|stack|backtrace|(^|_)(key|auth)($|_)/i', $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = $depth >= 3 ? 'Nested data was left out.' : self::clean_details( $value, $depth + 1 );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$out[ $key ] = $value;
			} else {
				$out[ $key ] = self::text( $value );
			}
		}
		return $out;
	}

	private static function get_file_changes( $type, $limit, $offset ) {
		$reply = [
			'scan_available' => false,
			'schedule'       => [
				'automated_scan_enabled' => '1' === (string) self::setting( 'aiowps_enable_automated_fcd_scan' ),
				'frequency'              => is_numeric( self::setting( 'aiowps_fcd_scan_frequency' ) ) ? (int) self::setting( 'aiowps_fcd_scan_frequency' ) : null,
				'frequency_unit'         => [ '0' => 'hours', '1' => 'days', '2' => 'weeks' ][ (string) self::setting( 'aiowps_fcd_scan_interval' ) ] ?? null,
				'email_on_change'        => '1' === (string) self::setting( 'aiowps_send_fcd_scan_email' ),
			],
			'changes_flagged' => ! empty( self::setting( 'aiowps_fcds_change_detected' ) ),
		];

		// Without a results file name there has been no scan; asking the scanner would make it create one.
		$filename = self::setting( 'aiowps_fcd_filename' );
		if ( ! is_string( $filename ) || '' === $filename || ! method_exists( '\AIOWPSecurity_File_Scanner', 'get_fcd_data' ) || ! defined( 'AIO_WP_SECURITY_BACKUPS_DIR_NAME' ) ) {
			$reply['note'] = 'All-In-One Security has no file change scan results yet.';
			return $reply;
		}
		$file = WP_CONTENT_DIR . '/' . AIO_WP_SECURITY_BACKUPS_DIR_NAME . '/' . basename( $filename );
		if ( ! is_file( $file ) || 0 === (int) filesize( $file ) ) {
			$reply['note'] = 'All-In-One Security has no file change scan results yet.';
			return $reply;
		}
		if ( filesize( $file ) > self::MAX_SCAN_FILE_BYTES ) {
			$reply['note'] = 'The scan results file is too large to read here. Open the scan results in All-In-One Security instead.';
			return $reply;
		}

		$data = \AIOWPSecurity_File_Scanner::get_fcd_data();
		if ( ! is_array( $data ) || ! isset( $data['file_scan_data'] ) ) {
			$reply['note'] = 'All-In-One Security\'s file change scan results could not be read.';
			return $reply;
		}

		$result = isset( $data['last_scan_result'] ) && is_array( $data['last_scan_result'] ) ? $data['last_scan_result'] : [];
		$groups = [
			'added'   => isset( $result['files_added'] ) && is_array( $result['files_added'] ) ? $result['files_added'] : [],
			'removed' => isset( $result['files_removed'] ) && is_array( $result['files_removed'] ) ? $result['files_removed'] : [],
			'changed' => isset( $result['files_changed'] ) && is_array( $result['files_changed'] ) ? $result['files_changed'] : [],
		];

		$reply['scan_available']         = true;
		$reply['last_scan_at_site_time'] = isset( $data['date_time'] ) ? self::text( $data['date_time'], 30 ) : null;
		$reply['files_tracked']          = is_array( $data['file_scan_data'] ) ? count( $data['file_scan_data'] ) : 0;
		$reply['counts']                 = [
			'added'   => count( $groups['added'] ),
			'removed' => count( $groups['removed'] ),
			'changed' => count( $groups['changed'] ),
		];
		unset( $data );

		$files = [];
		$skip  = $offset;
		$total = 0;
		foreach ( $groups as $kind => $list ) {
			if ( 'all' !== $type && $type !== $kind ) {
				continue;
			}
			$n      = count( $list );
			$total += $n;
			$room   = $limit - count( $files );
			if ( $room <= 0 ) {
				continue;
			}
			if ( $skip >= $n ) {
				$skip -= $n;
				continue;
			}
			foreach ( array_slice( $list, $skip, $room, true ) as $path => $meta ) {
				$meta    = is_array( $meta ) ? $meta : [];
				$files[] = [
					'change'        => $kind,
					'path'          => self::site_path( $path ),
					'last_modified' => isset( $meta['last_modified'] ) ? self::iso( $meta['last_modified'] ) : null,
					'size_bytes'    => isset( $meta['filesize'] ) && is_numeric( $meta['filesize'] ) ? (int) $meta['filesize'] : null,
					'reason'        => isset( $meta['reason'] ) ? self::text( $meta['reason'], 40 ) : null,
				];
			}
			$skip = 0;
		}

		$reply['type']   = $type;
		$reply['total']  = $total;
		$reply['limit']  = $limit;
		$reply['offset'] = $offset;
		$reply['count']  = count( $files );
		$reply['files']  = $files;
		return $reply;
	}

	/** A scanned file's path from the site folder down; never the server's full path. */
	private static function site_path( $path ) {
		$path = wp_normalize_path( (string) $path );
		$root = trailingslashit( wp_normalize_path( ABSPATH ) );
		if ( 0 === strpos( $path, $root ) ) {
			$path = substr( $path, strlen( $root ) );
		} else {
			$path = basename( $path );
		}
		return self::text( $path, 400 );
	}

	private static function get_firewall_settings() {
		$allow_list = null;
		if ( class_exists( '\AIOWPS\Firewall\Allow_List' ) && method_exists( '\AIOWPS\Firewall\Allow_List', 'get_ips' ) ) {
			try {
				$allow_list = self::count_entries( (string) \AIOWPS\Firewall\Allow_List::get_ips() );
			} catch ( \Throwable $e ) {
				$allow_list = null;
			}
		}

		$agents = self::firewall_value( 'aiowps_blacklist_user_agents' );
		$method = self::setting( 'aiowps_ip_retrieve_method' );

		return [
			'firewall_set_up'         => self::firewall_set_up(),
			'firewall_settings_file'  => class_exists( '\AIOS_Firewall_Resource' ) && isset( $GLOBALS[ \AIOS_Firewall_Resource::CONFIG ] ),
			'settings'                => self::allowed_settings( self::FIREWALL_SETTINGS, true ),
			'lists'                   => [
				'firewall_block_list_entries'   => self::count_entries( self::setting( 'aiowps_banned_ip_addresses' ) ),
				'blocked_user_agent_entries'    => null === $agents ? self::count_entries( self::setting( 'aiowps_banned_user_agents' ) ) : self::count_entries( $agents ),
				'firewall_allow_list_entries'   => $allow_list,
				'login_page_allow_list_entries' => self::count_entries( self::setting( 'aiowps_allowed_ip_addresses' ) ),
				'lockout_allow_list_entries'    => self::count_entries( self::setting( 'aiowps_lockdown_allowed_ip_addresses' ) ),
			],
			'ip_detection_method_id'  => is_numeric( $method ) ? (int) $method : null,
			'note'                    => 'Read only: firewall settings are changed in All-In-One Security itself. The permanent block list (aios_list_blocked_ips) is separate from the firewall block list counted here.',
		];
	}

	// ============ Write tools ============

	private static function unlock_ip( $ip ) {
		if ( ! method_exists( '\AIOWPSecurity_Utility', 'unlock_ip' ) ) {
			throw new Tool_Refusal( 'aios_unsupported', 'This version of All-In-One Security has no unlock function these tools can call. Update All-In-One Security, or unlock the address on its Locked IP addresses list.' );
		}
		self::require_table( self::lockout_table() );

		$before = self::active_lockout_rows( $ip );
		if ( ! $before ) {
			throw new Tool_Refusal( 'not_locked', 'All-In-One Security has no current lockout for this address. Nothing was changed.' );
		}

		\AIOWPSecurity_Utility::unlock_ip( $ip );

		$after = self::active_lockout_rows( $ip );
		if ( $after ) {
			throw new \Exception( 'The unlock did not take effect: All-In-One Security still holds a current lockout for this address.' );
		}
		return [
			'unlocked'       => true,
			'ip'             => $ip,
			'lockouts_ended' => array_map( [ __CLASS__, 'format_lockout' ], $before ),
			'stored_now'     => [ 'current_lockouts_for_ip' => 0 ],
			'how_to_reverse' => 'No tool locks an address again: All-In-One Security does that itself when the address breaks the login rules again. To keep the address out, use aios_block_ip.',
		];
	}

	private static function block_ip( $ip ) {
		$refusal = self::block_refusal( $ip );
		if ( null !== $refusal ) {
			throw new Tool_Refusal( $refusal[0], $refusal[1] );
		}
		if ( ! method_exists( '\AIOWPSecurity_Blocking', 'add_ip_to_block_list' ) ) {
			throw new Tool_Refusal( 'aios_unsupported', 'This version of All-In-One Security has no block function these tools can call.' );
		}
		self::require_table( self::block_table() );

		$existing = self::block_rows( [ $ip ] );
		$already  = (bool) $existing;
		if ( ! $already ) {
			$ok     = \AIOWPSecurity_Blocking::add_ip_to_block_list( $ip, self::BLOCK_REASON );
			$stored = self::block_rows( [ $ip ] );
			if ( ! $stored ) {
				throw new \Exception( false === $ok ? 'All-In-One Security refused to block this address. Nothing was stored.' : 'The block did not land: the address is not on All-In-One Security\'s permanent block list.' );
			}
			$existing = $stored;
		}

		return [
			'blocked'             => true,
			'ip'                  => $ip,
			'was_already_blocked' => $already,
			'stored'              => self::format_block( $existing[0] ),
			'effect'              => 'All-In-One Security turns away visitors from this address while they are not signed in. No configuration file was changed.',
			'how_to_reverse'      => 'Use aios_unblock_ip with the same address.',
		];
	}

	private static function unblock_ip( $ip ) {
		if ( ! method_exists( '\AIOWPSecurity_Blocking', 'unblock_ip' ) ) {
			throw new Tool_Refusal( 'aios_unsupported', 'This version of All-In-One Security has no unblock function these tools can call.' );
		}
		self::require_table( self::block_table() );

		$before = self::block_rows( [ $ip ] );
		if ( ! $before ) {
			throw new Tool_Refusal( 'not_blocked', 'This address is not on All-In-One Security\'s permanent block list. Nothing was changed.' );
		}

		\AIOWPSecurity_Blocking::unblock_ip( $ip );

		if ( self::block_rows( [ $ip ] ) ) {
			throw new \Exception( 'The unblock did not take effect: the address is still on All-In-One Security\'s permanent block list.' );
		}
		return [
			'unblocked'      => true,
			'ip'             => $ip,
			'removed'        => array_map( [ __CLASS__, 'format_block' ], $before ),
			'stored_now'     => [ 'block_list_entries_for_ip' => 0 ],
			'how_to_reverse' => 'Use aios_block_ip with the same address.',
		];
	}
}
