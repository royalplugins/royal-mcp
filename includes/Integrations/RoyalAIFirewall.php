<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Royal AI Firewall MCP Integration
 *
 * Exposes RAIF's bot invocation log, per-bot policies, daily rollups, and
 * panic-block over MCP. All tools consume RAIF's existing public surface
 * (FingerprintDB catalog, PolicyWriter apply path, raif_* tables); no RAIF
 * internal state is touched directly.
 */
class RoyalAIFirewall {

	public static function is_available() {
		return defined( 'ROYAL_AI_FIREWALL_VERSION' );
	}

	public static function get_tools() {
		// Always register so tools appear in MCP tools/list regardless of the
		// underlying plugin activation state. execute_tool gates at call time
		// with a clean 'not active' throw. Prevents ghost-tools UX where
		// activating a plugin post-MCP-connection requires the client to
		// reconnect before the tools become discoverable.

		return [
			[
				'name'        => 'raif_get_dashboard_stats',
				'description' => 'Get Royal AI Firewall dashboard snapshot: total bot invocations in a window, per-bot breakdown (hits, blocked, unique IPs, last seen, current policy), plus MCP/abilities activity summary.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'window_hours' => [ 'type' => 'integer', 'description' => 'Rolling window in hours (default 24, max 720)', 'minimum' => 1, 'maximum' => 720 ],
					],
				],
			],
			[
				'name'        => 'raif_get_recent_hits',
				'description' => 'Get recent bot invocation log entries with optional filters (bot_id, source, since). Returns per-hit rows: timestamp, bot, category, source, request path (without its query string), IP, policy decision, response status.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'limit'  => [ 'type' => 'integer', 'description' => 'Max rows (default 50, max 500)', 'minimum' => 1, 'maximum' => 500 ],
						'bot_id' => [ 'type' => 'string', 'description' => 'Filter to a single bot (matches FingerprintDB bot id).' ],
						'source' => [ 'type' => 'string', 'description' => 'Filter by request source: http (regular HTTP bot hits), mcp-server (Royal MCP tool calls), abilities (WordPress Abilities API calls).', 'enum' => [ 'http', 'mcp-server', 'abilities' ] ],
						'since'  => [ 'type' => 'string', 'description' => 'ISO 8601 timestamp (UTC) — only rows at or after this instant.' ],
					],
				],
			],
			[
				'name'        => 'raif_get_bot_policies',
				'description' => 'Get per-bot allow/block/log-only policy state for every recognized bot. Returns catalog entry (name, category, owner, always_allow) plus effective policy and its source (per-bot override vs. site default).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'bot_id' => [ 'type' => 'string', 'description' => 'Optional — restrict to a single bot.' ],
					],
				],
			],
			[
				'name'        => 'raif_set_bot_policy',
				'description' => 'Set a per-bot policy override (allow, block, log-only, rate-limit or paywall-redirect) or clear the override so the bot reverts to the site default policy. rate-limit needs rate_limit_per_min (or keeps the bot\'s current one); paywall-redirect sends the bot to paywall_url (or answers 402 when there is none). Pass null for rate_limit_per_min or paywall_url to clear it. Blocking, limiting or paywalling a search engine is refused (raif_search_engine_guard) unless that override is enabled in Royal AI Firewall. rate-limit and paywall-redirect need Royal AI Firewall 1.0.12 or later. Returns an undo token that puts the bot\'s earlier policy back.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'bot_id'             => [ 'type' => 'string', 'description' => 'Bot id (matches FingerprintDB).' ],
						'policy'             => [ 'type' => 'string', 'description' => 'New policy. Use "default" to remove the override.', 'enum' => [ 'allow', 'block', 'log-only', 'rate-limit', 'paywall-redirect', 'default' ] ],
						'rate_limit_per_min' => [ 'type' => [ 'integer', 'null' ], 'minimum' => 1, 'maximum' => 65535, 'description' => 'Requests per minute before the bot gets 429 + Retry-After. Required for rate-limit unless the bot already has one. On an allow or log-only bot a stored limit is enforced too. Pass null to clear the stored limit.' ],
						'paywall_url'        => [ 'type' => [ 'string', 'null' ], 'description' => 'Full http(s) address the bot is redirected to (302) under paywall-redirect. Pass null to clear the stored address.' ],
					],
					'required'   => [ 'bot_id', 'policy' ],
				],
			],
			[
				'name'        => 'raif_get_daily_rollup',
				'description' => 'Get historical daily rollup aggregates for reporting and trending: per date + per bot, hits, blocked, rate_limited, bytes_total, unique IPs, unique paths.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'days'   => [ 'type' => 'integer', 'description' => 'Number of days back from today (default 7, max 30)', 'minimum' => 1, 'maximum' => 30 ],
						'bot_id' => [ 'type' => 'string', 'description' => 'Optional — restrict to a single bot.' ],
					],
				],
			],
			[
				'name'        => 'raif_block_all_ai_bots',
				'description' => 'Panic button: set the per-bot override to "block" for every recognized bot except those marked always_allow. dry_run true lists what would change and needs no confirm; applying requires confirm:true. Each bot keeps its rate limit and paywall URL. Returns blocked_count and results per bot (bot_id, before, after, status, reason) with one undo token that puts every changed bot back.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'confirm' => [ 'type' => 'boolean', 'description' => 'MUST be true to apply — refused otherwise.' ],
						'dry_run' => [ 'type' => 'boolean', 'description' => 'true previews (no confirm needed).' ],
					],
				],
			],
			[
				'name'        => 'raif_set_bot_policies',
				'description' => 'Set policies for several bots: changes [{bot_id, policy (allow, block, log-only, rate-limit, paywall-redirect or default), rate_limit_per_min?, paywall_url?}]. Rate limit and paywall URL are kept unless passed; null clears one. rate-limit needs rate_limit_per_min (1-65535 per minute, or its current limit); over it the bot gets 429 + Retry-After. A limit stored on an allow or log-only bot is enforced too. paywall-redirect sends a 302 to paywall_url, or answers 402 without one. rate-limit and paywall-redirect need a current Royal AI Firewall (else firewall_update_needed). dry_run defaults to true. Each result has before, after and status (changed, unchanged, would_change, refused). Blocking a search engine is refused (raif_search_engine_guard) unless that override is on in the firewall. One undo token restores every changed bot; a bot changed again since, or not restorable, stays as is and is listed as pending; the token stays valid for it.',
				'inputSchema' => [
					'type'       => 'object',
					'required'   => [ 'changes' ],
					'properties' => [
						'changes' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'required'   => [ 'bot_id', 'policy' ],
								'properties' => [
									'bot_id'             => [ 'type' => 'string' ],
									'policy'             => [ 'type' => 'string', 'enum' => [ 'allow', 'block', 'log-only', 'rate-limit', 'paywall-redirect', 'default' ] ],
									'rate_limit_per_min' => [ 'type' => [ 'integer', 'null' ], 'minimum' => 1, 'maximum' => 65535, 'description' => 'Pass null to clear the stored limit.' ],
									'paywall_url'        => [ 'type' => [ 'string', 'null' ], 'description' => 'Pass null to clear the stored address.' ],
								],
							],
						],
						'dry_run' => [ 'type' => 'boolean', 'description' => 'Default true (preview). Pass false to apply.' ],
					],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// MUST check cap before is_available() — otherwise "not active" leaks presence.
		// On multisite, network administrators only.
		if ( ! current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use Royal AI Firewall tools.' );
		}

		if ( ! self::is_available() ) {
			throw new \Exception( 'Royal AI Firewall is not active' );
		}

		switch ( $name ) {
			case 'raif_get_dashboard_stats':
				return self::get_dashboard_stats( $args );

			case 'raif_get_recent_hits':
				return self::get_recent_hits( $args );

			case 'raif_get_bot_policies':
				return self::get_bot_policies( $args );

			case 'raif_set_bot_policy':
				return self::set_bot_policy( $args );

			case 'raif_get_daily_rollup':
				return self::get_daily_rollup( $args );

			case 'raif_block_all_ai_bots':
				return self::block_all_ai_bots( $args );

			case 'raif_set_bot_policies':
				return self::set_bot_policies( $args );

			default:
				throw new \Exception( 'Unknown Royal AI Firewall tool: ' . esc_html( $name ) );
		}
	}

	private static function get_dashboard_stats( $args ) {
		global $wpdb;

		$hours = isset( $args['window_hours'] ) ? intval( $args['window_hours'] ) : 24;
		if ( $hours < 1 || $hours > 720 ) {
			$hours = 24;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $hours * HOUR_IN_SECONDS ) );

		$log_table    = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_LOG;
		$policy_table = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY;
		$log_sql      = '`' . esc_sql( $log_table ) . '`';
		$policy_sql   = '`' . esc_sql( $policy_table ) . '`';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix and escaped; values bound by prepare()
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT bot_id, bot_category,
					COUNT(*) AS hits,
					SUM(CASE WHEN policy_action = \'block\' THEN 1 ELSE 0 END) AS blocked,
					SUM(response_bytes) AS bytes_total,
					COUNT(DISTINCT ip) AS unique_ips,
					MAX(occurred_at) AS last_seen
				FROM ' . $log_sql . '
				WHERE occurred_at >= %s
				GROUP BY bot_id, bot_category
				ORDER BY hits DESC',
				$since
			),
			ARRAY_A
		);
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix and escaped; values bound by prepare()
		$override_rows = (array) $wpdb->get_results(
			'SELECT bot_id, action FROM ' . $policy_sql,
			ARRAY_A
		);
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		$overrides = [];
		foreach ( $override_rows as $r ) {
			$overrides[ $r['bot_id'] ] = $r['action'];
		}

		$default_mode = (string) get_option( 'raif_default_policy', 'log-only' );

		$bots          = [];
		$total_hits    = 0;
		$total_blocked = 0;

		foreach ( (array) $rows as $row ) {
			$hits    = (int) $row['hits'];
			$blocked = (int) $row['blocked'];

			$total_hits    += $hits;
			$total_blocked += $blocked;

			$bot_def = \Royal_AI_Firewall\FingerprintDB::get_bot_by_id( $row['bot_id'] );

			$policy_action = isset( $overrides[ $row['bot_id'] ] )
				? $overrides[ $row['bot_id'] ]
				: self::derive_default_action( $bot_def, $default_mode );
			$policy_source = isset( $overrides[ $row['bot_id'] ] ) ? 'per-bot' : 'default';

			$bots[] = [
				'bot_id'       => $row['bot_id'],
				'bot_name'     => $bot_def['name'] ?? $row['bot_id'],
				'category'     => $row['bot_category'],
				'owner'        => $bot_def['owner'] ?? null,
				'hits'         => $hits,
				'blocked'      => $blocked,
				'bytes_total'  => (int) $row['bytes_total'],
				'unique_ips'   => (int) $row['unique_ips'],
				'last_seen'    => $row['last_seen'],
				'always_allow' => ! empty( $bot_def['always_allow'] ),
				'policy'       => [ 'action' => $policy_action, 'source' => $policy_source ],
			];
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix and escaped; values bound by prepare()
		$mcp_rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT source, ability_id, COUNT(*) AS hits,
					SUM(CASE WHEN response_status >= 400 THEN 1 ELSE 0 END) AS errors
				FROM ' . $log_sql . '
				WHERE source IN (\'abilities\',\'mcp-server\') AND occurred_at >= %s
				GROUP BY source, ability_id
				ORDER BY hits DESC
				LIMIT 20',
				$since
			),
			ARRAY_A
		);
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		$mcp_total = 0;
		foreach ( $mcp_rows as $r ) {
			$mcp_total += (int) $r['hits'];
		}

		return [
			'window_hours' => $hours,
			'hero'         => [
				'total_hits'    => $total_hits,
				'total_blocked' => $total_blocked,
				'total_bots'    => count( $bots ),
				'default_mode'  => $default_mode,
			],
			'bots'         => $bots,
			'mcp_activity' => [
				'total_invocations' => $mcp_total,
				'top_tools'         => $mcp_rows,
			],
			'raif_version' => ROYAL_AI_FIREWALL_VERSION,
		];
	}

	private static function get_recent_hits( $args ) {
		global $wpdb;

		$limit = isset( $args['limit'] ) ? intval( $args['limit'] ) : 50;
		if ( $limit < 1 || $limit > 500 ) {
			$limit = 50;
		}

		$log_table = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_LOG;

		$where  = [ '1=1' ];
		$params = [];

		if ( ! empty( $args['bot_id'] ) ) {
			$where[]  = 'bot_id = %s';
			$params[] = sanitize_key( $args['bot_id'] );
		}
		if ( ! empty( $args['source'] ) ) {
			$source = sanitize_key( $args['source'] );
			if ( in_array( $source, [ 'http', 'mcp-server', 'abilities' ], true ) ) {
				$where[]  = 'source = %s';
				$params[] = $source;
			}
		}
		if ( ! empty( $args['since'] ) ) {
			$ts = strtotime( (string) $args['since'] );
			if ( false !== $ts ) {
				$where[]  = 'occurred_at >= %s';
				$params[] = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}

		$where_sql = implode( ' AND ', $where );

		$sql_parts   = array_merge( $params, [ $limit ] );
		$prepared    = call_user_func_array(
			[ $wpdb, 'prepare' ],
			array_merge(
				[
					'SELECT occurred_at, bot_id, bot_category, source, ability_id,
						request_method, request_uri, response_status, policy_action,
						INET6_NTOA(ip) AS ip_text
					FROM `' . esc_sql( $log_table ) . '`
					WHERE ' . $where_sql . '
					ORDER BY occurred_at DESC
					LIMIT %d',
				],
				$sql_parts
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name built from $wpdb->prefix; no caller values in this query
		$rows = (array) $wpdb->get_results( $prepared, ARRAY_A );

		return [
			'hits'      => array_map(
				function ( $r ) {
					return [
						'timestamp'       => $r['occurred_at'],
						'bot_id'          => $r['bot_id'],
						'category'        => $r['bot_category'],
						'source'          => $r['source'],
						'ability_id'      => $r['ability_id'],
						'method'          => $r['request_method'],
						'path'            => \Royal_MCP\MCP\Support\Untrusted_Text::url_path( (string) $r['request_uri'] ),
						'response_status' => (int) $r['response_status'],
						'policy_action'   => $r['policy_action'],
						'ip'              => $r['ip_text'],
					];
				},
				$rows
			),
			'returned'  => count( $rows ),
			'truncated' => count( $rows ) === $limit,
		];
	}

	private static function get_bot_policies( $args ) {
		global $wpdb;

		$policy_table = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY;
		$default_mode = (string) get_option( 'raif_default_policy', 'log-only' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$override_rows = (array) $wpdb->get_results(
			'SELECT bot_id, action, rate_limit_per_min, paywall_url, updated_at FROM `' . esc_sql( $policy_table ) . '`',
			ARRAY_A
		);
		$overrides = [];
		foreach ( $override_rows as $r ) {
			$overrides[ $r['bot_id'] ] = $r;
		}

		$catalog = (array) \Royal_AI_Firewall\FingerprintDB::get_all_bots();

		if ( ! empty( $args['bot_id'] ) ) {
			$only = sanitize_key( $args['bot_id'] );
			$catalog = array_values( array_filter(
				$catalog,
				function ( $b ) use ( $only ) {
					return ( $b['id'] ?? '' ) === $only;
				}
			) );
		}

		$policies = [];
		foreach ( $catalog as $bot ) {
			$bot_id = $bot['id'] ?? '';
			if ( '' === $bot_id ) {
				continue;
			}
			$override = $overrides[ $bot_id ] ?? null;

			$policies[] = [
				'bot_id'       => $bot_id,
				'name'         => $bot['name'] ?? $bot_id,
				'category'     => $bot['category'] ?? 'unknown-ai',
				'owner'        => $bot['owner'] ?? null,
				'always_allow' => ! empty( $bot['always_allow'] ),
				'policy'       => $override
					? [
						'action'             => $override['action'],
						'source'             => 'per-bot',
						'rate_limit_per_min' => isset( $override['rate_limit_per_min'] ) ? (int) $override['rate_limit_per_min'] : null,
						'paywall_url'        => $override['paywall_url'] ?? null,
						'updated_at'         => $override['updated_at'] ?? null,
					]
					: [
						'action' => self::derive_default_action( $bot, $default_mode ),
						'source' => 'default',
					],
			];
		}

		return [
			'policies'      => $policies,
			'global_default' => $default_mode,
			'total_count'   => count( $policies ),
		];
	}

	private static function set_bot_policy( $args ) {
		global $wpdb;

		$bot_id = isset( $args['bot_id'] ) ? sanitize_key( $args['bot_id'] ) : '';
		$policy = isset( $args['policy'] ) ? sanitize_key( $args['policy'] ) : '';

		if ( '' === $bot_id ) {
			throw new \Exception( 'bot_id is required.' );
		}
		if ( ! in_array( $policy, self::POLICIES, true ) ) {
			throw new \Exception( 'policy must be one of: ' . implode( ', ', self::POLICIES ) . '.' );
		}
		self::check_extras( $args, 'arguments' );
		self::check_supported( $policy );

		$bot_def = \Royal_AI_Firewall\FingerprintDB::get_bot_by_id( $bot_id );
		if ( null === $bot_def ) {
			throw new \Exception( 'Unknown bot_id: ' . esc_html( $bot_id ) );
		}

		$policy_table = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$previous_row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT action FROM `' . esc_sql( $policy_table ) . '` WHERE bot_id = %s', $bot_id ),
			ARRAY_A
		);
		$previous_action = $previous_row['action'] ?? null;
		$prior_row       = self::policy_row( $bot_id );

		if ( 'default' === $policy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $policy_table, [ 'bot_id' => $bot_id ], [ '%s' ] );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Royal AI Firewall
			do_action( 'raif_policy_override_cleared', $bot_id );

			return self::single_policy_reply( $bot_id, 'default', $previous_action, $prior_row );
		}

		// The bot keeps its rate limit and paywall URL unless new ones are passed; null clears one.
		$extras = self::kept_extras( self::policy_row( $bot_id ) );
		if ( array_key_exists( 'rate_limit_per_min', $args ) ) {
			$extras['rate_limit_per_min'] = null === $args['rate_limit_per_min'] ? null : (int) $args['rate_limit_per_min'];
		}
		if ( array_key_exists( 'paywall_url', $args ) ) {
			$extras['paywall_url'] = null === $args['paywall_url'] ? '' : esc_url_raw( (string) $args['paywall_url'], [ 'http', 'https' ] );
		}
		// Search engines may not be blocked, limited or paywalled unless the firewall's override is on.
		$limits_it = (int) ( $extras['rate_limit_per_min'] ?? 0 ) > 0;
		if ( ! empty( $bot_def['always_allow'] ) && ( in_array( $policy, [ 'block', 'rate-limit', 'paywall-redirect' ], true ) || $limits_it ) && '1' !== (string) get_option( 'raif_allow_search_engine_block', '0' ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'raif_search_engine_guard', sprintf( '%s is a major search engine. Enable the search-engine override in Royal AI Firewall settings before blocking, limiting or paywalling it.', esc_html( (string) ( $bot_def['name'] ?? $bot_id ) ) ) );
		}
		if ( 'rate-limit' === $policy && (int) ( $extras['rate_limit_per_min'] ?? 0 ) < 1 ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'rate_limit_required', 'rate-limit needs rate_limit_per_min (1 to 65535); this bot has no limit to keep.' );
		}
		$result = \Royal_AI_Firewall\PolicyWriter::apply( $bot_id, $policy, $extras );
		if ( is_wp_error( $result ) ) {
			throw new \Exception( esc_html( $result->get_error_message() ) );
		}

		return self::single_policy_reply( $bot_id, $policy, $previous_action, $prior_row );
	}

	/** Reply of raif_set_bot_policy, with an undo token that puts the bot's earlier policy back. */
	/** A note for the reply when a paywall address is on another host than this site. */
	private static function offsite_paywall_note( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || $host === $own ) {
			return '';
		}
		return sprintf( 'The paywall address is on another site (%s): bots under this policy are sent there. Confirm with the user that this is the address they meant.', $host );
	}

	private static function single_policy_reply( $bot_id, $policy, $previous_action, $prior_row ) {
		$after_row = self::policy_row( $bot_id );
		$struct    = [
			'updated'         => true,
			'bot_id'          => $bot_id,
			'policy'          => $policy,
			'previous_policy' => $previous_action,
		];
		$offsite = self::offsite_paywall_note( is_array( $after_row ) ? (string) ( $after_row['paywall_url'] ?? '' ) : '' );
		if ( '' !== $offsite ) {
			$struct['warnings'] = [ $offsite ];
		}
		$undo = null;
		if ( $prior_row !== $after_row ) {
			$undo = \Royal_MCP\MCP\Undo_Store::store( [
				'op'           => 'raif_set_bot_policies',
				'summary'      => sprintf( 'Restore the earlier policy of bot %s.', $bot_id ),
				'target'       => [ 'bot_ids' => [ $bot_id ] ],
				'pre_op_state' => [ 'items' => [ [ 'bot_id' => $bot_id, 'prior_row' => $prior_row, 'after_row' => $after_row ] ] ],
			] );
		}
		if ( ! $undo ) {
			$struct['undo']        = null;
			$struct['undo_reason'] = $prior_row === $after_row ? 'nothing_changed' : 'not_stored';
		}
		return \Royal_MCP\MCP\Support\Envelope::success( sprintf( 'Bot %s now uses policy %s (was %s).', $bot_id, $policy, null === $previous_action ? 'the site default' : $previous_action ), $struct, $undo ?: null );
	}

	private static function get_daily_rollup( $args ) {
		global $wpdb;

		$days = isset( $args['days'] ) ? intval( $args['days'] ) : 7;
		if ( $days < 1 || $days > 30 ) {
			$days = 7;
		}

		$rollup_table = $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_ROLLUP;
		$since        = gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) );
		$rollup_sql   = '`' . esc_sql( $rollup_table ) . '`';

		if ( ! empty( $args['bot_id'] ) ) {
			$only = sanitize_key( $args['bot_id'] );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix and escaped; values bound by prepare()
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT rollup_date, bot_id, bot_category, hits, blocked, rate_limited, bytes_total, unique_ips, unique_paths
					FROM ' . $rollup_sql . '
					WHERE rollup_date >= %s AND bot_id = %s
					ORDER BY rollup_date DESC, bot_id ASC',
					$since,
					$only
				),
				ARRAY_A
			);
			// phpcs:enable
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		} else {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix and escaped; values bound by prepare()
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT rollup_date, bot_id, bot_category, hits, blocked, rate_limited, bytes_total, unique_ips, unique_paths
					FROM ' . $rollup_sql . '
					WHERE rollup_date >= %s
					ORDER BY rollup_date DESC, hits DESC',
					$since
				),
				ARRAY_A
			);
			// phpcs:enable
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		}

		return [
			'rollup'      => array_map(
				function ( $r ) {
					return [
						'rollup_date'  => $r['rollup_date'],
						'bot_id'       => $r['bot_id'],
						'bot_category' => $r['bot_category'],
						'hits'         => (int) $r['hits'],
						'blocked'      => (int) $r['blocked'],
						'rate_limited' => (int) $r['rate_limited'],
						'bytes_total'  => (int) $r['bytes_total'],
						'unique_ips'   => (int) $r['unique_ips'],
						'unique_paths' => (int) $r['unique_paths'],
					];
				},
				$rows
			),
			'window_days' => $days,
			'total_count' => count( $rows ),
		];
	}

	private static function block_all_ai_bots( $args ) {
		$preview = array_key_exists( 'dry_run', $args ) && ! in_array( $args['dry_run'], [ false, 0, '0', 'false', null, '' ], true );
		if ( ! $preview && ( empty( $args['confirm'] ) || true !== filter_var( $args['confirm'], FILTER_VALIDATE_BOOLEAN ) ) ) {
			throw new \Exception( 'confirm must be true to run this destructive operation.' );
		}

		$changes = [];
		$skipped = [];
		foreach ( (array) \Royal_AI_Firewall\FingerprintDB::get_all_bots() as $bot ) {
			$bot_id = $bot['id'] ?? '';
			if ( '' === $bot_id ) {
				continue;
			}
			if ( ! empty( $bot['always_allow'] ) ) {
				$skipped[] = $bot_id;
				continue;
			}
			$changes[] = [ 'bot_id' => $bot_id, 'policy' => 'block' ];
		}

		list( $results, $undo_items ) = self::apply_policies( $changes, $preview );
		$errors = [];
		foreach ( $results as $r ) {
			if ( 'refused' === $r['status'] ) {
				$errors[ $r['bot_id'] ] = (string) ( $r['reason'] ?? '' );
			}
		}
		$out = [
			'dry_run'                 => $preview,
			'blocked_count'           => count( array_filter( $results, function ( $r ) { return in_array( $r['status'], [ 'changed', 'unchanged', 'would_change' ], true ); } ) ),
			'changed_count'           => count( array_filter( $results, function ( $r ) { return in_array( $r['status'], [ 'changed', 'would_change' ], true ); } ) ),
			'skipped_always_allow'    => $skipped,
			'errors'                  => (object) $errors,
			'previous_global_default' => (string) get_option( 'raif_default_policy', 'log-only' ),
			'results'                 => $results,
		];
		return self::policies_reply( $preview ? sprintf( '[dry-run] %d bot(s) would be blocked.', $out['changed_count'] ) : sprintf( 'Blocked %d bot(s).', $out['changed_count'] ), $out, $undo_items );
	}

	/** The bot's stored override row, or null. */
	public static function policy_row( $bot_id ) {
		global $wpdb;
		$table = '`' . esc_sql( $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY ) . '`';
		// policy_source and auto_reason arrived with Royal AI Firewall's auto-block; older tables lack them.
		static $has_source = null;
		if ( null === $has_source ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- column check on Royal AI Firewall's own table
			$has_source = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $table . ' LIKE %s', 'auto_reason' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one row of Royal AI Firewall's own table
		$row = $has_source
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- table name built from $wpdb->prefix and escaped; values bound by prepare()
			? $wpdb->get_row( $wpdb->prepare( 'SELECT action, rate_limit_per_min, paywall_url, policy_source, auto_reason FROM ' . $table . ' WHERE bot_id = %s', $bot_id ), ARRAY_A )
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name built from $wpdb->prefix and escaped; values bound by prepare()
			: $wpdb->get_row( $wpdb->prepare( 'SELECT action, rate_limit_per_min, paywall_url FROM ' . $table . ' WHERE bot_id = %s', $bot_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/** Rate limit and paywall to keep when a policy changes. */
	private static function kept_extras( $row ) {
		return [
			'rate_limit_per_min' => ( is_array( $row ) && null !== $row['rate_limit_per_min'] ) ? (int) $row['rate_limit_per_min'] : null,
			'paywall_url'        => is_array( $row ) ? (string) ( $row['paywall_url'] ?? '' ) : '',
		];
	}

	/** A bot's policy as reported: action, source, rate limit, paywall. */
	private static function state_of( $bot_def, $row ) {
		if ( is_array( $row ) ) {
			return [
				'action'             => (string) $row['action'],
				'source'             => 'per-bot',
				'rate_limit_per_min' => null !== $row['rate_limit_per_min'] ? (int) $row['rate_limit_per_min'] : null,
				'paywall_url'        => isset( $row['paywall_url'] ) && '' !== $row['paywall_url'] ? (string) $row['paywall_url'] : null,
			];
		}
		return [
			'action'             => self::derive_default_action( $bot_def, (string) get_option( 'raif_default_policy', 'log-only' ) ),
			'source'             => 'default',
			'rate_limit_per_min' => null,
			'paywall_url'        => null,
		];
	}

	/** Policies the tools accept; "default" removes the override. */
	const POLICIES = [ 'allow', 'block', 'log-only', 'rate-limit', 'paywall-redirect', 'default' ];

	/** rate_limit_per_min and paywall_url as Royal AI Firewall accepts them; null clears a stored one. */
	private static function check_extras( array $c, $where ) {
		if ( array_key_exists( 'rate_limit_per_min', $c ) && null !== $c['rate_limit_per_min'] && ! ( is_int( $c['rate_limit_per_min'] ) && $c['rate_limit_per_min'] >= 1 && $c['rate_limit_per_min'] <= 65535 ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', sprintf( '%s.rate_limit_per_min must be a whole number from 1 to 65535, or null to clear it.', $where ) );
		}
		if ( array_key_exists( 'paywall_url', $c ) && null !== $c['paywall_url'] ) {
			$raw = is_string( $c['paywall_url'] ) ? trim( $c['paywall_url'] ) : '';
			if ( ! preg_match( '#^https?://[^/\s]#i', $raw ) || ! preg_match( '#^https?://#i', esc_url_raw( $raw, [ 'http', 'https' ] ) ) ) {
				throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', sprintf( '%s.paywall_url must be a full http(s) address.', $where ) );
			}
		}
	}

	/** Refuse an action the installed Royal AI Firewall does not know yet. */
	private static function check_supported( $policy ) {
		if ( 'default' === $policy || ! defined( '\Royal_AI_Firewall\PolicyWriter::ALLOWED_ACTIONS' ) ) {
			return;
		}
		if ( ! in_array( $policy, (array) \Royal_AI_Firewall\PolicyWriter::ALLOWED_ACTIONS, true ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'firewall_update_needed', sprintf( 'The installed Royal AI Firewall does not support "%s" yet. Update Royal AI Firewall to 1.0.12 or later.', $policy ) );
		}
	}

	private static function set_bot_policies( $args ) {
		$changes = $args['changes'] ?? null;
		if ( ! is_array( $changes ) || [] === $changes || count( $changes ) > 100 || array_keys( $changes ) !== range( 0, count( $changes ) - 1 ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', 'changes must be a list of 1 to 100 items like {"bot_id": "openai-gptbot", "policy": "block"}.' );
		}
		$seen = [];
		foreach ( $changes as $i => $c ) {
			if ( ! is_array( $c ) || ! isset( $c['bot_id'], $c['policy'] ) || ! is_string( $c['bot_id'] ) || ! in_array( $c['policy'], self::POLICIES, true ) ) {
				throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', sprintf( 'changes[%d] needs bot_id and policy (%s).', $i, implode( ', ', self::POLICIES ) ) );
			}
			self::check_supported( $c['policy'] );
			if ( array_diff( array_keys( $c ), [ 'bot_id', 'policy', 'rate_limit_per_min', 'paywall_url' ] ) ) {
				throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', sprintf( 'changes[%d] has unknown fields.', $i ) );
			}
			self::check_extras( $c, sprintf( 'changes[%d]', $i ) );
			// Compared after cleaning, the way each bot id is applied below.
			$seen_id = sanitize_key( $c['bot_id'] );
			if ( isset( $seen[ $seen_id ] ) ) {
				throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_args', sprintf( '%s is listed twice.', $seen_id ) );
			}
			$seen[ $seen_id ] = true;
		}
		$preview = ! ( array_key_exists( 'dry_run', $args ) && in_array( $args['dry_run'], [ false, 0, '0', 'false' ], true ) );
		list( $results, $undo_items ) = self::apply_policies( $changes, $preview );
		$changed = count( array_filter( $results, function ( $r ) { return in_array( $r['status'], [ 'changed', 'would_change' ], true ); } ) );
		$refused = count( array_filter( $results, function ( $r ) { return 'refused' === $r['status']; } ) );
		return self::policies_reply(
			$preview ? sprintf( '[dry-run] %d bot(s) would change; %d refused.', $changed, $refused ) : sprintf( '%d bot(s) changed; %d refused.', $changed, $refused ),
			[ 'dry_run' => $preview, 'changed_count' => $changed, 'refused_count' => $refused, 'results' => $results ],
			$undo_items
		);
	}

	/**
	 * Apply (or preview) policy changes bot by bot.
	 *
	 * @return array [ results, undo items ]
	 */
	private static function apply_policies( array $changes, $preview ) {
		$results    = [];
		$undo_items = [];
		$guard_off  = '1' === (string) get_option( 'raif_allow_search_engine_block', '0' );
		foreach ( $changes as $c ) {
			$bot_id = sanitize_key( (string) $c['bot_id'] );
			$bot    = \Royal_AI_Firewall\FingerprintDB::get_bot_by_id( $bot_id );
			if ( null === $bot ) {
				$results[] = [ 'bot_id' => $bot_id, 'status' => 'refused', 'reason' => 'unknown_bot' ];
				continue;
			}
			$row    = self::policy_row( $bot_id );
			$before = self::state_of( $bot, $row );
			$policy = (string) $c['policy'];
			if ( 'default' === $policy ) {
				$after = self::state_of( $bot, null );
			} else {
				$kept  = self::kept_extras( $row );
				$after = [
					'action'             => $policy,
					'source'             => 'per-bot',
					'rate_limit_per_min' => array_key_exists( 'rate_limit_per_min', $c ) ? ( null === $c['rate_limit_per_min'] ? null : (int) $c['rate_limit_per_min'] ) : $kept['rate_limit_per_min'],
					'paywall_url'        => array_key_exists( 'paywall_url', $c ) ? ( null === $c['paywall_url'] ? null : esc_url_raw( (string) $c['paywall_url'], [ 'http', 'https' ] ) ) : ( '' !== $kept['paywall_url'] ? $kept['paywall_url'] : null ),
				];
			}
			$item = [ 'bot_id' => $bot_id, 'name' => (string) ( $bot['name'] ?? $bot_id ), 'before' => $before, 'after' => $after ];
			if ( $before === $after ) {
				$results[] = $item + [ 'status' => 'unchanged' ];
				continue;
			}
			$limits_it = 'default' !== $policy && (int) ( $after['rate_limit_per_min'] ?? 0 ) > 0;
			if ( ( in_array( $policy, [ 'block', 'rate-limit', 'paywall-redirect' ], true ) || $limits_it ) && ! empty( $bot['always_allow'] ) && ! $guard_off ) {
				$results[] = $item + [ 'status' => 'refused', 'reason' => 'raif_search_engine_guard' ];
				continue;
			}
			if ( 'rate-limit' === $policy && (int) ( $after['rate_limit_per_min'] ?? 0 ) < 1 ) {
				$results[] = $item + [ 'status' => 'refused', 'reason' => 'rate_limit_required' ];
				continue;
			}
			if ( $preview ) {
				$results[] = $item + [ 'status' => 'would_change' ];
				continue;
			}
			if ( 'default' === $policy ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the same delete Royal AI Firewall's own screen does
				$wpdb->delete( $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY, [ 'bot_id' => $bot_id ], [ '%s' ] );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Royal AI Firewall
				do_action( 'raif_policy_override_cleared', $bot_id );
			} else {
				$done = \Royal_AI_Firewall\PolicyWriter::apply( $bot_id, $policy, [ 'rate_limit_per_min' => $after['rate_limit_per_min'], 'paywall_url' => (string) $after['paywall_url'] ] );
				if ( is_wp_error( $done ) ) {
					$results[] = $item + [ 'status' => 'refused', 'reason' => $done->get_error_code() ];
					continue;
				}
			}
			$results[]    = $item + [ 'status' => 'changed' ];
			$undo_items[] = [ 'bot_id' => $bot_id, 'prior_row' => $row, 'after_row' => self::policy_row( $bot_id ) ];
		}
		return [ $results, $undo_items ];
	}

	private static function policies_reply( $text, array $struct, array $undo_items ) {
		$offsite = [];
		foreach ( (array) ( $struct['results'] ?? [] ) as $one ) {
			if ( is_array( $one ) && in_array( (string) ( $one['status'] ?? '' ), [ 'changed', 'would_change' ], true ) && is_array( $one['after'] ?? null ) ) {
				$note = self::offsite_paywall_note( (string) ( $one['after']['paywall_url'] ?? '' ) );
				if ( '' !== $note ) {
					$offsite[ $note ] = $note;
				}
			}
		}
		if ( $offsite ) {
			$struct['warnings'] = array_values( array_merge( (array) ( $struct['warnings'] ?? [] ), $offsite ) );
		}
		$undo = null;
		if ( ! $struct['dry_run'] && $undo_items ) {
			$undo = \Royal_MCP\MCP\Undo_Store::store( [
				'op'           => 'raif_set_bot_policies',
				'summary'      => sprintf( 'Restore the policy of %d bot(s).', count( $undo_items ) ),
				'target'       => [ 'bot_ids' => array_column( $undo_items, 'bot_id' ) ],
				'pre_op_state' => [ 'items' => $undo_items ],
			] );
		} elseif ( ! $struct['dry_run'] ) {
			$struct['undo']        = null;
			$struct['undo_reason'] = 'nothing_changed';
		}
		return \Royal_MCP\MCP\Support\Envelope::success( $text, $struct, $undo );
	}

	/**
	 * Put bots back as they were before a policy change; a bot changed again
	 * since, or one the firewall refuses to restore, is left as it is and
	 * listed as skipped.
	 *
	 * @return array [ restored bot ids, skipped [ {bot_id, reason, error_code?} ] ]
	 * @throws \Royal_MCP\MCP\Support\Tool_Refusal When nothing was restored because the firewall refused.
	 */
	public static function undo_policies( array $items, $force = false ) {
		global $wpdb;
		$restored = [];
		$skipped  = [];
		$same     = function ( $a, $b ) {
			if ( null === $a || null === $b ) {
				return null === $a && null === $b;
			}
			return (string) $a['action'] === (string) $b['action'] && (string) $a['rate_limit_per_min'] === (string) $b['rate_limit_per_min'] && (string) $a['paywall_url'] === (string) $b['paywall_url'];
		};
		foreach ( $items as $it ) {
			$bot_id = sanitize_key( (string) ( $it['bot_id'] ?? '' ) );
			if ( '' === $bot_id ) {
				continue;
			}
			$now = self::policy_row( $bot_id );
			if ( ! $force && ! $same( $now, $it['after_row'] ?? null ) ) {
				$skipped[] = [ 'bot_id' => $bot_id, 'reason' => 'edited_since_write' ];
				continue;
			}
			$prior = $it['prior_row'] ?? null;
			if ( null === $prior ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the same delete Royal AI Firewall's own screen does
				$deleted = $wpdb->delete( $wpdb->prefix . ROYAL_AI_FIREWALL_TABLE_POLICY, [ 'bot_id' => $bot_id ], [ '%s' ] );
				if ( false === $deleted ) {
					$skipped[] = [ 'bot_id' => $bot_id, 'reason' => 'restore_failed', 'error_code' => 'raif_policy_delete_failed' ];
					continue;
				}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Royal AI Firewall
				do_action( 'raif_policy_override_cleared', $bot_id );
			} else {
				$done = \Royal_AI_Firewall\PolicyWriter::apply( $bot_id, (string) $prior['action'], [
					'rate_limit_per_min' => null !== $prior['rate_limit_per_min'] ? (int) $prior['rate_limit_per_min'] : null,
					'paywall_url'        => (string) ( $prior['paywall_url'] ?? '' ),
					'policy_source'      => (string) ( $prior['policy_source'] ?? '' ),
					'auto_reason'        => (string) ( $prior['auto_reason'] ?? '' ),
				] );
				if ( is_wp_error( $done ) ) {
					$skipped[] = [ 'bot_id' => $bot_id, 'reason' => 'restore_failed', 'error_code' => (string) $done->get_error_code() ];
					continue;
				}
			}
			$restored[] = $bot_id;
		}
		// Nothing restored and the firewall refused at least one bot: refuse the undo
		// so the token stays valid and can be used again once the firewall allows it.
		$failed = array_values( array_filter( $skipped, static function ( $s ) { return 'restore_failed' === $s['reason']; } ) );
		if ( ! $restored && $failed ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal(
				'restore_refused',
				sprintf(
					'Cannot undo: Royal AI Firewall refused to restore %1$s (%2$s). Nothing was changed and the undo token stays valid: undo again once the firewall allows it (for a search engine, enable the search-engine override in Royal AI Firewall settings).',
					esc_html( implode( ', ', array_column( $failed, 'bot_id' ) ) ),
					esc_html( implode( ', ', array_unique( array_column( $failed, 'error_code' ) ) ) )
				),
				[ 'skipped' => $skipped, 'pending_bot_ids' => array_column( $skipped, 'bot_id' ) ]
			);
		}
		return [ $restored, $skipped ];
	}

	/**
	 * Derive the effective default action for a bot when no per-bot override
	 * exists. Mirrors DashboardRoute::derive_default_action_for() semantics so
	 * dashboard-widget vs. MCP-tool answers stay consistent.
	 */
	private static function derive_default_action( $bot_def, $mode ) {
		if ( is_array( $bot_def ) && ! empty( $bot_def['always_allow'] ) ) {
			return 'allow';
		}
		$category = is_array( $bot_def ) ? (string) ( $bot_def['category'] ?? '' ) : '';
		switch ( $mode ) {
			case 'block-all':
				return 'block';
			case 'block-training':
				return ( 'training-crawler' === $category || 'dataset-scraper' === $category ) ? 'block' : 'allow';
			case 'log-only':
			default:
				return 'log-only';
		}
	}
}
