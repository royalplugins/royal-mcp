<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WP Statistics' own tables; names come from the database prefix and fixed table names, values are bound.

/**
 * WP Statistics: traffic totals, top pages, traffic sources and visitors online
 * now, read-only and as totals only.
 *
 * Counts are read from WP Statistics' own tables with one bounded query each,
 * always for an explicit date range (in site time) and never more than
 * MAX_ROWS rows. No visitor-level data leaves the site: no IP address or its
 * hash, browser string, user ID, city or full referrer address. Page addresses
 * and referrers are returned without query strings.
 *
 * Who may use these tools follows WP Statistics: administrators, or the
 * capability its "view statistics" setting names.
 */
class WPStatistics {

	const MAX_ROWS     = 50;
	const DEFAULT_ROWS = 10;
	const MAX_DAYS     = 366;
	const DEFAULT_DAYS = 30;

	const TOOL_ARGS = [
		'wpstatistics_status'          => [],
		'wpstatistics_get_summary'         => [ 'date_from', 'date_to' ],
		'wpstatistics_top_pages'       => [ 'date_from', 'date_to', 'limit', 'type' ],
		'wpstatistics_traffic_sources' => [ 'date_from', 'date_to', 'limit' ],
		'wpstatistics_online_now'      => [ 'limit' ],
	];

	/** Settings shown by the status read; licence keys, e-mail lists, excluded addresses and the like never are. */
	const SAFE_SETTINGS = [ 'hash_ips', 'anonymize_ips', 'store_ua', 'geoip', 'visitors_log', 'record_exclusions', 'schedule_dbmaint', 'schedule_dbmaint_days', 'use_cache_plugin', 'bypass_ad_blockers', 'anonymous_tracking', 'do_not_track', 'consent_integration', 'attribution_model', 'read_capability', 'manage_capability' ];

	const ADDONS = [ 'data-plus', 'advanced-reporting', 'marketing', 'mini-chart', 'realtime-stats', 'customization', 'rest-api' ];

	public static function is_available() {
		return defined( 'WP_STATISTICS_VERSION' ) && ( class_exists( '\WP_Statistics' ) || function_exists( 'WP_Statistics' ) );
	}

	/**
	 * The capability WP Statistics requires to view statistics. manage_options
	 * when unset, when no role holds it (as WP Statistics itself falls back), or
	 * when it is one every logged-in user has.
	 */
	public static function cap() {
		$opt = get_option( 'wp_statistics', [] );
		$cap = is_array( $opt ) && is_string( $opt['read_capability'] ?? null ) ? $opt['read_capability'] : '';
		if ( ! preg_match( '/^[a-z0-9_]{1,60}\z/', $cap ) || in_array( $cap, [ 'read', 'exist', 'level_0' ], true ) ) {
			return 'manage_options';
		}
		$roles = wp_roles();
		if ( $roles->is_role( $cap ) ) {
			return 'manage_options';
		}
		$held = false;
		foreach ( (array) $roles->roles as $slug => $role ) {
			$caps = (array) ( $role['capabilities'] ?? [] );
			if ( ! empty( $caps[ $cap ] ) ) {
				$held = true;
			}
			if ( 'subscriber' === $slug && ! empty( $caps[ $cap ] ) ) {
				return 'manage_options';
			}
		}
		return $held ? $cap : 'manage_options';
	}

	/** Whether WP Statistics names a view permission that cap() set aside for administrators only. */
	private static function falls_back_to_admins() {
		$opt = get_option( 'wp_statistics', [] );
		$set = is_array( $opt ) && is_string( $opt['read_capability'] ?? null ) ? $opt['read_capability'] : '';
		return '' !== $set && 'manage_options' !== $set && 'manage_options' === self::cap();
	}

	public static function can_read() {
		return current_user_can( 'manage_options' ) || current_user_can( self::cap() );
	}

	public static function get_tools() {
		$range = [
			'date_from' => [ 'type' => 'string', 'description' => 'First day, YYYY-MM-DD in site time (default: ' . self::DEFAULT_DAYS . ' days ago).' ],
			'date_to'   => [ 'type' => 'string', 'description' => 'Last day, YYYY-MM-DD in site time (default: today). At most ' . self::MAX_DAYS . ' days in one call.' ],
		];
		$limit = [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_ROWS, 'description' => 'Rows to return, 1-' . self::MAX_ROWS . ' (default ' . self::DEFAULT_ROWS . ').' ];
		$rules = ' Totals only: no IP addresses, browser strings, user IDs or cities; addresses are returned without query strings. Administrators, or users with the capability WP Statistics\' "view statistics" setting names. Read-only.';
		return [
			[
				'name'        => 'wpstatistics_status',
				'description' => 'WP Statistics setup at a glance: version, its tables and their approximate row counts, how visitor addresses are stored (hashed, anonymised or in full), whether browser strings and locations are recorded, data retention, cache-plugin and ad-blocker modes, consent integration, and which WP Statistics add-ons are active. Licence keys, e-mail lists and excluded addresses are never returned.' . $rules,
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'wpstatistics_get_summary',
				'description' => 'Visitors and page views for a date range, with the same-length period before it and the change in percent.' . $rules,
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => $range ],
			],
			[
				'name'        => 'wpstatistics_top_pages',
				'description' => 'Most viewed pages for a date range: address, page type (post, page, home, category, 404 and so on), the post ID and title for posts, pages and other post types, the term ID and name for category, tag and taxonomy archives, and views. Optionally one page type.' . $rules,
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => $range + [
					'limit' => $limit,
					'type'  => [ 'type' => 'string', 'maxLength' => 40, 'description' => 'Only this page type, for example post, page, home, category, 404.' ],
				] ],
			],
			[
				'name'        => 'wpstatistics_traffic_sources',
				'description' => 'Where visitors came from in a date range: visitors by referring site (host name only; this site and direct visits are counted apart), and by source channel and source name where WP Statistics records them (version 14.11 and later).' . $rules,
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => $range + [ 'limit' => $limit ] ],
			],
			[
				'name'        => 'wpstatistics_online_now',
				'description' => 'Visitors online now (seen in the last few minutes, as WP Statistics counts them) and the pages they are on, by count. No visitor rows.' . $rules,
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => [ 'limit' => $limit ] ],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// The capability check comes first, so callers who could never use these
		// tools are not told whether WP Statistics is installed.
		if ( ! self::can_read() ) {
			throw new Tool_Refusal( 'insufficient_caps', self::falls_back_to_admins()
				? 'Only administrators can view WP Statistics through Royal MCP on this site: the permission WP Statistics\' "view statistics" setting names is held by every user, is a role name, or is held by no role, so it cannot tell who may see statistics.'
				: 'You do not have permission to view WP Statistics.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'WP Statistics is not active' );
		}
		if ( ! isset( self::TOOL_ARGS[ $name ] ) ) {
			throw new \Exception( 'Unknown WP Statistics tool: ' . esc_html( (string) $name ) );
		}
		$args = is_array( $args ) ? $args : [];
		CachePlugins::check_args( $args, self::TOOL_ARGS[ $name ] );
		switch ( $name ) {
			case 'wpstatistics_status':
				return self::status();
			case 'wpstatistics_get_summary':
				return self::summary( $args );
			case 'wpstatistics_top_pages':
				return self::top_pages( $args );
			case 'wpstatistics_traffic_sources':
				return self::traffic_sources( $args );
			default:
				return self::online_now( $args );
		}
	}

	// ============ Shared helpers (also used by the Pro tools) ============

	/** Full table name of one WP Statistics table. */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'statistics_' . $name;
	}

	/** Whether a WP Statistics table exists. */
	public static function has_table( $name ) {
		static $seen = [];
		if ( ! isset( $seen[ $name ] ) ) {
			global $wpdb;
			$t              = self::table( $name );
			$seen[ $name ] = $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
		}
		return $seen[ $name ];
	}

	/** Whether a WP Statistics table has a column (columns arrived over several versions). */
	public static function has_column( $table, $column ) {
		static $cols = [];
		if ( ! isset( $cols[ $table ] ) ) {
			global $wpdb;
			$cols[ $table ] = self::has_table( $table ) ? array_map( 'strtolower', (array) $wpdb->get_col( 'SHOW COLUMNS FROM `' . self::table( $table ) . '`' ) ) : [];
		}
		return in_array( strtolower( $column ), $cols[ $table ], true );
	}

	/** Refuses when a table these tools read is missing. */
	public static function require_tables( array $names ) {
		foreach ( $names as $n ) {
			if ( ! self::has_table( $n ) ) {
				throw new Tool_Refusal( 'table_missing', sprintf( 'WP Statistics\' %s table is missing on this site (an older version, or its tables were not created). Open WP Statistics in wp-admin to finish its setup.', $n ) );
			}
		}
	}

	/** Today in site time. */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/** One YYYY-MM-DD value, checked, or null when absent. */
	private static function date_arg( array $args, $key ) {
		if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] || '' === $args[ $key ] ) {
			return null;
		}
		$v = $args[ $key ];
		if ( ! is_string( $v ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $v, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 2000 ) {
			throw new Tool_Refusal( 'invalid_date', sprintf( '%s must be a date as YYYY-MM-DD.', $key ) );
		}
		return $v;
	}

	/**
	 * The date range of a call: [from, to, days], from date_from / date_to or the
	 * last DEFAULT_DAYS days. Refused when backwards or longer than $max_days.
	 */
	public static function range( array $args, $max_days = self::MAX_DAYS ) {
		$to   = self::date_arg( $args, 'date_to' ) ?? self::today();
		$from = self::date_arg( $args, 'date_from' ) ?? gmdate( 'Y-m-d', strtotime( $to . ' -' . ( self::DEFAULT_DAYS - 1 ) . ' days' ) );
		if ( $from > $to ) {
			throw new Tool_Refusal( 'invalid_date', 'date_from is after date_to.' );
		}
		$days = (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
		if ( $days > $max_days ) {
			throw new Tool_Refusal( 'range_too_long', sprintf( 'The range is %d days; at most %d days per call. Split it into shorter ranges.', $days, $max_days ) );
		}
		return [ $from, $to, $days ];
	}

	/** limit argument, 1..MAX_ROWS. */
	public static function limit( array $args, $default = self::DEFAULT_ROWS ) {
		if ( ! array_key_exists( 'limit', $args ) || null === $args['limit'] ) {
			return $default;
		}
		$v = $args['limit'];
		if ( ! ( is_int( $v ) || ( is_string( $v ) && ctype_digit( $v ) ) ) || (int) $v < 1 ) {
			throw new Tool_Refusal( 'invalid_argument', 'limit must be a whole number from 1 to ' . self::MAX_ROWS . '.' );
		}
		return (int) min( (int) $v, self::MAX_ROWS );
	}

	/** SQL for a page address column without its query string or fragment, so rows that differ only there group together. */
	public static function path_sql( $col ) {
		return "SUBSTRING_INDEX(SUBSTRING_INDEX({$col}, '?', 1), '#', 1)";
	}

	/** A page address without its query string or fragment, cut to 190 characters. */
	public static function clean_uri( $uri ) {
		$uri = (string) $uri;
		$cut = strcspn( $uri, '?#' );
		return function_exists( 'mb_substr' ) ? mb_substr( substr( $uri, 0, $cut ), 0, 190 ) : substr( substr( $uri, 0, $cut ), 0, 190 );
	}

	/**
	 * What a page row's id means. WP Statistics stores the queried object's id:
	 * a post for single posts, pages, products and other post types, a term for
	 * category, tag and taxonomy archives, a user for author archives, and
	 * nothing useful for the rest. Returns [post_id, term_id, title]; author
	 * rows and other types carry no id and no name.
	 */
	public static function describe_page( $type, $id ) {
		$type = (string) $type;
		$id   = (int) $id;
		if ( $id <= 0 ) {
			return [ null, null, null ];
		}
		if ( in_array( $type, [ 'post', 'page', 'product', 'attachment' ], true ) || 0 === strpos( $type, 'post_type_' ) ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return [ null, null, null ];
			}
			$want = 0 === strpos( $type, 'post_type_' ) ? substr( $type, 10 ) : $type;
			if ( $want !== $post->post_type ) {
				return [ null, null, null ];
			}
			return [ $id, null, self::title_for( $id ) ];
		}
		$tax = 'category' === $type ? 'category' : ( 'post_tag' === $type ? 'post_tag' : ( 0 === strpos( $type, 'tax_' ) ? substr( $type, 4 ) : '' ) );
		if ( '' !== $tax && taxonomy_exists( $tax ) ) {
			$term = get_term( $id, $tax );
			if ( ! $term instanceof \WP_Term ) {
				return [ null, null, null ];
			}
			return [ null, $id, is_taxonomy_viewable( $tax ) ? wp_strip_all_tags( $term->name ) : null ];
		}
		return [ null, null, null ];
	}

	/** A post's title when the caller may read the post, else null. */
	public static function title_for( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post || ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post_id ) ) ) {
			return null;
		}
		return wp_strip_all_tags( get_the_title( $post ) );
	}

	/**
	 * A host name from a referrer's authority part: no user name, password or
	 * port. Addresses written as numbers come back as "(IP address)"; anything
	 * that is not a plain host name comes back empty.
	 */
	public static function host_of( $authority ) {
		$a = strtolower( trim( (string) $authority ) );
		$at = strrpos( $a, '@' );
		if ( false !== $at ) {
			$a = substr( $a, $at + 1 );
		}
		if ( '' !== $a && '[' === $a[0] ) {
			return '(IP address)';
		}
		if ( substr_count( $a, ':' ) > 1 ) {
			return '(IP address)';
		}
		$a = (string) preg_replace( '/:\d*\z/', '', $a );
		$a = rtrim( $a, '.' );
		if ( filter_var( $a, FILTER_VALIDATE_IP ) ) {
			return '(IP address)';
		}
		if ( '' === $a || strlen( $a ) > 253 || ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\z/', $a ) ) {
			return '';
		}
		return $a;
	}

	/** Percent change, or null when the earlier value is 0. */
	public static function change( $now, $before ) {
		return $before > 0 ? round( ( $now - $before ) / $before * 100, 1 ) : null;
	}

	/** Visitors (one row per visitor per day, as WP Statistics counts them) in a range. */
	public static function count_visitors( $from, $to ) {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . self::table( 'visitor' ) . '` WHERE last_counter BETWEEN %s AND %s', $from, $to ) );
		return $n + self::summarised( 'visitors', 'visitor', 'last_counter', $from, $to );
	}

	/**
	 * Totals WP Statistics kept in its summary table for days whose detailed
	 * rows were removed by its data retention; 0 when there is no such table.
	 */
	public static function summarised( $column, $raw_table, $raw_date, $from, $to ) {
		global $wpdb;
		if ( ! self::has_table( 'summary_totals' ) || ! in_array( $column, [ 'visitors', 'views' ], true ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(st.`' . $column . '`),0) FROM `' . self::table( 'summary_totals' ) . '` st WHERE st.`date` BETWEEN %s AND %s AND NOT EXISTS (SELECT 1 FROM `' . self::table( $raw_table ) . '` r WHERE r.`' . $raw_date . '` = st.`date`)', $from, $to ) );
	}

	/** Page views in a range. */
	public static function count_views( $from, $to ) {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(`count`),0) FROM `' . self::table( 'pages' ) . '` WHERE `date` BETWEEN %s AND %s', $from, $to ) );
		return $n + self::summarised( 'views', 'pages', 'date', $from, $to );
	}

	// ============ Reads ============

	private static function status() {
		global $wpdb;
		$opt  = get_option( 'wp_statistics', [] );
		$opt  = is_array( $opt ) ? $opt : [];
		$safe = [];
		foreach ( self::SAFE_SETTINGS as $k ) {
			if ( array_key_exists( $k, $opt ) && ( is_scalar( $opt[ $k ] ) || null === $opt[ $k ] ) ) {
				$safe[ $k ] = $opt[ $k ];
			}
		}
		$tables = [];
		foreach ( [ 'visitor', 'pages', 'visitor_relationships', 'exclusions', 'historical', 'summary_totals', 'events' ] as $n ) {
			if ( ! self::has_table( $n ) ) {
				continue;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( self::table( $n ) ) ), ARRAY_A );
			$tables[ $n ] = [ 'approx_rows' => is_array( $row ) && isset( $row['Rows'] ) ? (int) $row['Rows'] : null ];
		}
		$hashed     = ! empty( $opt['hash_ips'] );
		$anonymised = ! empty( $opt['anonymize_ips'] );
		$addons     = [];
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( self::ADDONS as $slug ) {
			$addons[ $slug ] = is_plugin_active( 'wp-statistics-' . $slug . '/wp-statistics-' . $slug . '.php' );
		}
		return [
			'plugin_version'     => (string) WP_STATISTICS_VERSION,
			'tables'             => $tables,
			'missing_tables'     => array_values( array_diff( [ 'visitor', 'pages' ], array_keys( $tables ) ) ),
			'visitor_addresses'  => $hashed ? 'hashed' : ( $anonymised ? 'anonymised' : 'full' ),
			'addresses_note'     => $hashed || $anonymised ? 'Rows recorded before this setting was turned on may still hold full addresses. Royal MCP never returns addresses.' : 'WP Statistics stores visitor addresses in full on this site. Royal MCP never returns them.',
			'settings'           => $safe,
			'addons_active'      => $addons,
			'site_timezone'      => wp_timezone_string(),
			'today'              => self::today(),
		];
	}

	private static function summary( array $args ) {
		self::require_tables( [ 'visitor', 'pages' ] );
		list( $from, $to, $days ) = self::range( $args );
		$pto   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$pfrom = gmdate( 'Y-m-d', strtotime( $from . ' -' . $days . ' days' ) );
		$v     = self::count_visitors( $from, $to );
		$w     = self::count_views( $from, $to );
		$pv    = self::count_visitors( $pfrom, $pto );
		$pw    = self::count_views( $pfrom, $pto );
		return [
			'range'    => [ 'from' => $from, 'to' => $to, 'days' => $days ],
			'visitors' => $v,
			'views'    => $w,
			'previous' => [ 'from' => $pfrom, 'to' => $pto, 'visitors' => $pv, 'views' => $pw ],
			'change_percent' => [ 'visitors' => self::change( $v, $pv ), 'views' => self::change( $w, $pw ) ],
			'note'     => 'Visitors are counted as WP Statistics counts them: one per visitor per day. Days whose detailed rows were removed by data retention are counted from WP Statistics\' daily totals.',
		];
	}

	private static function top_pages( array $args ) {
		global $wpdb;
		self::require_tables( [ 'pages' ] );
		list( $from, $to, $days ) = self::range( $args );
		$limit = self::limit( $args );
		$type  = '';
		if ( array_key_exists( 'type', $args ) && null !== $args['type'] && '' !== $args['type'] ) {
			if ( ! is_string( $args['type'] ) || ! preg_match( '/^[a-z0-9_-]{1,40}$/', $args['type'] ) ) {
				throw new Tool_Refusal( 'invalid_argument', 'type must be a page type such as post, page, home, category or 404.' );
			}
			$type = $args['type'];
		}
		$where = '`date` BETWEEN %s AND %s' . ( '' !== $type ? ' AND `type` = %s' : '' );
		$vals  = '' !== $type ? [ $from, $to, $type ] : [ $from, $to ];
		$vals[] = $limit * 3;
		// Posts are grouped by ID; other pages (archives, 404s) by address.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT MIN(' . self::path_sql( '`uri`' ) . ') AS uri, `type`, `id`, SUM(`count`) AS views FROM `' . self::table( 'pages' ) . '` WHERE ' . $where . ' GROUP BY `type`, `id`, IF(`id` = 0, ' . self::path_sql( '`uri`' ) . ', \'\') ORDER BY views DESC LIMIT %d', $vals ), ARRAY_A );
		$out  = self::merge_pages( (array) $rows, $limit );
		return [ 'range' => [ 'from' => $from, 'to' => $to, 'days' => $days ], 'type' => '' !== $type ? $type : null, 'pages' => $out ];
	}

	/** Rows of [uri, type, id, views] with addresses cleaned; rows that clean to one address are added up. Author rows are keyed by address, never by user id. */
	public static function merge_pages( array $rows, $limit, $count_key = 'views' ) {
		$out = [];
		foreach ( $rows as $r ) {
			$id  = (int) ( $r['id'] ?? 0 );
			$uri = self::clean_uri( $r['uri'] ?? '' );
			$key = $id > 0 && 'author' !== ( $r['type'] ?? '' ) ? ( $r['type'] ?? '' ) . '#' . $id : ( $r['type'] ?? '' ) . '|' . $uri;
			if ( ! isset( $out[ $key ] ) ) {
				list( $pid, $tid, $title ) = self::describe_page( $r['type'] ?? '', $id );
				$out[ $key ] = [ 'uri' => $uri, 'type' => (string) ( $r['type'] ?? '' ), 'post_id' => $pid, 'term_id' => $tid, 'title' => $title, $count_key => 0 ];
			}
			$out[ $key ][ $count_key ] += (int) ( $r[ $count_key ] ?? 0 );
		}
		$out = array_values( $out );
		usort( $out, static function ( $a, $b ) use ( $count_key ) {
			return $b[ $count_key ] <=> $a[ $count_key ];
		} );
		return array_slice( $out, 0, $limit );
	}

	private static function traffic_sources( array $args ) {
		global $wpdb;
		self::require_tables( [ 'visitor' ] );
		list( $from, $to, $days ) = self::range( $args );
		$limit = self::limit( $args );
		$t     = self::table( 'visitor' );
		// The authority part only, read from the start of the value (scheme:// then host, or a bare host);
		// a URL later in the path or query never counts. User name, password and port are dropped in host_of().
		$auth  = "LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(IF(LOCATE('://', TRIM(referred)) BETWEEN 2 AND 20 AND TRIM(referred) REGEXP '^[A-Za-z][A-Za-z0-9+.-]*://', SUBSTRING(TRIM(referred), LOCATE('://', TRIM(referred)) + 3), TRIM(referred)), '/', 1), '?', 1), '#', 1), '\\\\', 1))";
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$auth} AS host, COUNT(*) AS visitors FROM `{$t}` WHERE last_counter BETWEEN %s AND %s AND referred <> '' GROUP BY host ORDER BY visitors DESC LIMIT %d", $from, $to, ( $limit + 5 ) * 2 ), ARRAY_A );
		$own   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$own_alt = 0 === strpos( $own, 'www.' ) ? substr( $own, 4 ) : 'www.' . $own;
		$sites = [];
		$internal = 0;
		foreach ( (array) $rows as $r ) {
			$h = self::host_of( (string) $r['host'] );
			if ( '' === $h ) {
				continue;
			}
			if ( $h === $own || $h === $own_alt ) {
				$internal += (int) $r['visitors'];
				continue;
			}
			// Rows whose authority differed only by user name or port add up under one host.
			if ( isset( $sites[ $h ] ) ) {
				$sites[ $h ]['visitors'] += (int) $r['visitors'];
			} else {
				$sites[ $h ] = [ 'host' => $h, 'visitors' => (int) $r['visitors'] ];
			}
		}
		$sites = array_values( $sites );
		usort( $sites, static function ( $a, $b ) {
			return $b['visitors'] <=> $a['visitors'];
		} );
		$total  = self::count_visitors( $from, $to );
		$direct = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE last_counter BETWEEN %s AND %s AND referred = ''", $from, $to ) );
		$out = [
			'range'              => [ 'from' => $from, 'to' => $to, 'days' => $days ],
			'visitors'           => $total,
			'direct_or_unknown'  => $direct,
			'from_this_site'     => $internal,
			'referring_sites'    => array_slice( $sites, 0, $limit ),
		];
		foreach ( [ 'source_channel' => 'by_channel', 'source_name' => 'by_source' ] as $col => $key ) {
			if ( ! self::has_column( 'visitor', $col ) ) {
				$out[ $key ] = null;
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `{$col}` AS name, COUNT(*) AS visitors FROM `{$t}` WHERE last_counter BETWEEN %s AND %s AND `{$col}` IS NOT NULL AND `{$col}` <> '' GROUP BY `{$col}` ORDER BY visitors DESC LIMIT %d", $from, $to, $limit ), ARRAY_A );
			$out[ $key ] = array_map( static function ( $r ) {
				return [ 'name' => sanitize_text_field( (string) $r['name'] ), 'visitors' => (int) $r['visitors'] ];
			}, (array) $rows );
		}
		return $out;
	}

	private static function online_now( array $args ) {
		global $wpdb;
		self::require_tables( [ 'visitor' ] );
		$limit   = self::limit( $args );
		$minutes = (int) apply_filters( 'wp_statistics_online_visitors_timeframe', 5 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Statistics' own filter, read so the window matches its screens
		$minutes = max( 1, min( $minutes, 1440 ) );
		$since   = wp_date( 'Y-m-d H:i:s', time() - $minutes * MINUTE_IN_SECONDS );
		$now     = wp_date( 'Y-m-d H:i:s' );
		$out     = [ 'window_minutes' => $minutes, 'online' => 0, 'pages' => [] ];
		if ( ! self::has_column( 'visitor', 'last_view' ) ) {
			$out['note'] = 'This version of WP Statistics keeps visitors online in another place; update WP Statistics to read it here.';
			return $out;
		}
		$out['online'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . self::table( 'visitor' ) . '` WHERE last_counter = %s AND last_view BETWEEN %s AND %s', self::today(), $since, $now ) );
		if ( self::has_table( 'visitor_relationships' ) && self::has_table( 'pages' ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT MIN(' . self::path_sql( 'p.uri' ) . ') AS uri, p.type, p.id, COUNT(DISTINCT r.visitor_id) AS visitors FROM `' . self::table( 'visitor_relationships' ) . '` r INNER JOIN `' . self::table( 'pages' ) . '` p ON p.page_id = r.page_id WHERE r.`date` BETWEEN %s AND %s GROUP BY p.type, p.id, IF(p.id = 0, ' . self::path_sql( 'p.uri' ) . ', \'\') ORDER BY visitors DESC LIMIT %d', $since, $now, $limit * 3 ), ARRAY_A );
			$out['pages'] = self::merge_pages( (array) $rows, $limit, 'visitors' );
		}
		return $out;
	}
}
