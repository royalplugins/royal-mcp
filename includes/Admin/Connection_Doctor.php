<?php
/**
 * Connection Doctor: walks the path an AI client takes to connect (switched on,
 * permalinks, the 401 challenge, the discovery documents, client registration,
 * the Authorization header, the sign-in addresses) from inside the site, names
 * the first step that blocks, and says how to fix it. Shown as a dashboard card.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Royal_MCP\Integrations\Coexistence_Check;
use Royal_MCP\OAuth\Server as OAuth_Server;
use Royal_MCP\OAuth\Token_Store;

class Connection_Doctor {

	const RESULT_OPTION = 'royal_mcp_connection_doctor';
	const RUN_ACTION    = 'royal_mcp_run_connection_doctor';
	const PROBE_HEADER  = 'X-Royal-MCP-Doctor';
	const PROBE_KEY     = 'royal_mcp_doctor_probe';

	/** Whether this request is the Doctor's own registration probe (it is not written to the Activity Log). */
	public static function is_probe_request() {
		return self::is_probe_request_value( isset( $_SERVER['HTTP_X_ROYAL_MCP_DOCTOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_ROYAL_MCP_DOCTOR'] ) ) : '' );
	}

	/** Whether a header value is the live one-time probe value. */
	public static function is_probe_request_value( $sent ) {
		static $used = [];
		$sent = (string) $sent;
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $sent ) ) {
			return false;
		}
		// One request per value: the first match uses it up, later checks in the same request reuse the answer.
		if ( isset( $used[ $sent ] ) ) {
			return true;
		}
		$key  = self::PROBE_KEY . '_' . md5( $sent );
		$want = (string) \Royal_MCP\MCP\Support\Durable::get( $key );
		if ( '' === $want || ! hash_equals( $want, $sent ) ) {
			return false;
		}
		\Royal_MCP\MCP\Support\Durable::delete( $key );
		$used[ $sent ] = true;
		return true;
	}

	public static function register() {
		add_action( 'admin_post_' . self::RUN_ACTION, [ __CLASS__, 'handle_run' ] );
	}

	/** The last run, or null. */
	public static function last() {
		$r = get_option( self::RESULT_OPTION, null );
		if ( ! is_array( $r ) || ! isset( $r['steps'] ) || ! is_array( $r['steps'] ) ) {
			return null;
		}
		$r['ok']            = ! empty( $r['ok'] );
		$r['checked_at']    = (int) ( $r['checked_at'] ?? 0 );
		$r['first_problem'] = is_array( $r['first_problem'] ?? null ) ? $r['first_problem'] + [ 'label' => '' ] : [ 'label' => '' ];
		$r['steps']         = array_values( array_filter( array_map( static function ( $s ) {
			return is_array( $s ) ? $s + [ 'key' => '', 'label' => '', 'status' => 'info', 'detail' => '', 'link' => '', 'link_text' => '' ] : null;
		}, $r['steps'] ) ) );
		return $r;
	}

	public static function handle_run() {
		if ( ! current_user_can( Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site option only
			wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::RUN_ACTION );
		update_option( self::RESULT_OPTION, self::run(), false );
		wp_safe_redirect( admin_url( 'admin.php?page=royal-mcp#royal-mcp-doctor' ) );
		exit;
	}

	/**
	 * Run every step.
	 *
	 * @return array{ok: bool, checked_at: int, first_problem: ?array, steps: array}
	 */
	public static function run() {
		$steps    = [];
		$settings = get_option( 'royal_mcp_settings', [] );
		$on       = is_array( $settings ) && ! empty( $settings['enabled'] );
		$steps[]  = $on
			? self::step( 'switched_on', __( 'AI access is on', 'royal-mcp' ), 'ok' )
			: self::step( 'switched_on', __( 'AI access is paused', 'royal-mcp' ), 'problem', __( 'AI clients are refused while AI access is paused. Resume it under Royal MCP → Safety.', 'royal-mcp' ), admin_url( 'admin.php?page=' . Menu_Layout::SAFETY ), __( 'Open Safety', 'royal-mcp' ) );

		$health  = ( new \ReflectionClass( Site_Health_Tests::class ) )->newInstanceWithoutConstructor();
		$steps[] = self::from_health( 'permalinks', $health->test_permalinks() );
		$pretty  = '' !== (string) get_option( 'permalink_structure' );

		if ( $on && $pretty ) {
			$chain = Coexistence_Check::discovery_chain( true );
			$names = [
				'challenge'            => __( 'The MCP address asks clients to sign in (401 with the discovery link)', 'royal-mcp' ),
				'protected_resource'   => __( 'Discovery document (protected resource)', 'royal-mcp' ),
				'authorization_server' => __( 'Discovery document (authorization server)', 'royal-mcp' ),
			];
			foreach ( (array) ( $chain['steps'] ?? [] ) as $s ) {
				$key = (string) ( $s['step'] ?? '' );
				if ( ! isset( $names[ $key ] ) ) {
					continue;
				}
				$by = (string) ( $s['answered_by'] ?? '' );
				if ( in_array( $by, [ 'royal_mcp', 'redirects' ], true ) && ! empty( $s['via'] ) ) {
					$steps[] = self::step( $key, $names[ $key ], 'warn', self::openid_fallback_detail( $s ) );
				} elseif ( in_array( $by, [ 'royal_mcp', 'redirects' ], true ) ) {
					$steps[] = self::step( $key, $names[ $key ], 'ok', (string) ( $s['url'] ?? '' ) );
				} elseif ( 'unknown' === $by ) {
					$steps[] = self::step( $key, $names[ $key ], 'warn', __( 'The site could not reach its own address to check this (a loopback request was blocked or timed out). Clients outside may still connect; if they cannot, ask the host whether the server can call itself.', 'royal-mcp' ) );
				} elseif ( 'other' === $by ) {
					$steps[] = self::step( $key, $names[ $key ], 'problem', ! empty( $s['plugin'] )
						/* translators: 1: plugin name, 2: how to fix it */
						? sprintf( __( 'Another plugin answers this address: %1$s. %2$s', 'royal-mcp' ), (string) $s['plugin'], (string) $s['fix'] )
						: __( 'Something other than Royal MCP answers this address (another plugin, a cache or the host), so clients that read it are sent elsewhere. Clearing the site and host caches is the first thing to try.', 'royal-mcp' ), Well_Known_Notice::STALE_SUPPORT_URL, __( 'Read the support article', 'royal-mcp' ) );
				} else {
					/* translators: %d: HTTP status code */
					$steps[] = self::step( $key, $names[ $key ], 'problem', sprintf( __( 'Nothing usable answers this address (HTTP %d). A security plugin, a firewall or the host may block it.', 'royal-mcp' ), (int) ( $s['http_status'] ?? 0 ) ), Well_Known_Notice::SUPPORT_URL, __( 'Read the support article', 'royal-mcp' ) );
				}
			}
			$steps[] = self::registration_step( OAuth_Server::build_authorization_server_metadata( '' !== OAuth_Server::namespace_issuer() ) );
			$steps[] = self::pkce_step();
			$steps[] = self::speed_step();
			$steps[] = self::parallel_step();
		} else {
			$steps[] = self::step( 'discovery', __( 'Discovery and sign-in', 'royal-mcp' ), 'skipped', __( 'Not checked until the steps above are fixed.', 'royal-mcp' ) );
		}
		$security = self::security_plugin_step();
		if ( null !== $security ) {
			$steps[] = $security;
		}
		$files = self::well_known_files_step();
		if ( null !== $files ) {
			$steps[] = $files;
		}
		$salts = self::salts_step();
		if ( null !== $salts ) {
			$steps[] = $salts;
		}

		$steps[] = self::from_health( 'authorization_header', $health->test_authorization_header() );
		$steps[] = self::from_health( 'sign_in_addresses', $health->test_sign_in_addresses() );
		$restore = self::rule_restore_step();
		if ( null !== $restore ) {
			$steps[] = $restore;
		}
		$cimd = self::cimd_step();
		if ( null !== $cimd ) {
			$steps[] = $cimd;
		}
		$steps[] = self::activity_step();

		$first = null;
		foreach ( $steps as $s ) {
			if ( 'problem' === $s['status'] ) {
				$first = $s;
				break;
			}
		}
		return [ 'ok' => null === $first, 'checked_at' => time(), 'first_problem' => $first, 'steps' => $steps ];
	}

	/**
	 * Detail for an authorization-server step that passed only at an OpenID Connect
	 * address: clients sign in, and nothing on the server needs removing.
	 *
	 * @param array $s Discovery chain step.
	 * @return string
	 */
	private static function openid_fallback_detail( array $s ) {
		return sprintf(
			/* translators: 1: OpenID Connect discovery URL, 2: standard discovery URL, 3: HTTP status code */
			__( 'AI clients find this document at the OpenID Connect address %1$s, so they can sign in. The standard address %2$s answers HTTP %3$d before WordPress sees it (the host answers it); keep any discovery files the host serves in /.well-known/, they are not the cause.', 'royal-mcp' ),
			(string) ( $s['url'] ?? '' ),
			(string) ( $s['rfc8414_url'] ?? '' ),
			(int) ( $s['rfc8414_status'] ?? 0 )
		);
	}

	/** Client registration answers as an OAuth server should (an empty request is refused with a JSON error; nothing is created). */
	private static function registration_step( $as_doc ) {
		$label = __( 'Client registration answers', 'royal-mcp' );
		$url   = is_array( $as_doc ) && ! empty( $as_doc['registration_endpoint'] ) && is_string( $as_doc['registration_endpoint'] ) ? $as_doc['registration_endpoint'] : '';
		$host  = static function ( $u ) { return strtolower( (string) wp_parse_url( (string) $u, PHP_URL_HOST ) ); };
		if ( '' === $url || $host( $url ) !== $host( home_url( '/' ) ) ) {
			return self::step( 'registration', $label, 'skipped', __( 'The discovery document did not name a registration address on this site.', 'royal-mcp' ) );
		}
		$probe = wp_generate_password( 32, false );
		$probe_key = self::PROBE_KEY . '_' . md5( $probe );
		\Royal_MCP\MCP\Support\Durable::set( $probe_key, $probe, MINUTE_IN_SECONDS );
		$res = wp_remote_post( $url, [ 'timeout' => 5, 'redirection' => 0, 'sslverify' => false, 'headers' => [ 'Content-Type' => 'application/json', self::PROBE_HEADER => $probe ], 'body' => '' ] );
		\Royal_MCP\MCP\Support\Durable::delete( $probe_key );
		if ( is_wp_error( $res ) ) {
			return self::step( 'registration', $label, 'warn', __( 'The site could not reach its own registration address to check it (loopback blocked or timed out).', 'royal-mcp' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 && $code < 500 && is_array( $json ) && isset( $json['error'] ) ) {
			return self::step( 'registration', $label, 'ok', $url );
		}
		/* translators: %d: HTTP status code */
		return self::step( 'registration', $label, 'problem', sprintf( __( 'The registration address answered HTTP %d without an OAuth error. A security plugin, a firewall rule or a cache may be answering it instead of Royal MCP; AI apps cannot register there.', 'royal-mcp' ), $code ) );
	}

	/** Seconds per request above which a client that sends several requests at once may time out. */
	const SLOW_SECONDS = 1.0;

	/**
	 * How fast the site answers a Royal MCP address: the median of three requests to a
	 * public discovery document, sent one after another. A slow site is pointed at the
	 * compact tool list, which is far smaller to build and send.
	 */
	/** Requests sent at once by the parallel step (AI clients send up to about this many when they connect). */
	const PARALLEL_REQUESTS = 6;

	/** Median seconds per request from the last speed step, or null when it could not time the site. */
	private static $last_median = null;

	/**
	 * How the site handles several requests at once: a few plain GETs of the discovery document
	 * sent together. Failures (5xx, timeouts) or a total time far above one request point at a
	 * low limit on PHP requests running at the same time on the hosting plan.
	 */
	private static function parallel_step() {
		$label = __( 'Several requests at once', 'royal-mcp' );
		if ( null === self::$last_median ) {
			return self::step( 'parallel', $label, 'skipped', __( 'Not checked: the site could not be timed above.', 'royal-mcp' ) );
		}
		$class = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( '\Requests' ) ? '\Requests' : '' );
		if ( '' === $class ) {
			return self::step( 'parallel', $label, 'skipped', __( 'Not checked: this WordPress version cannot send requests at the same time.', 'royal-mcp' ) );
		}
		$base     = add_query_arg( 'rest_route', '/royal-mcp/v1/.well-known/oauth-protected-resource', home_url( '/' ) );
		$requests = [];
		for ( $i = 0; $i < self::PARALLEL_REQUESTS; $i++ ) {
			// A different query string per request, so a page cache cannot answer all of them.
			$requests[] = [ 'url' => add_query_arg( 'rmcp_doctor_n', wp_generate_password( 8, false, false ), $base ), 'type' => 'GET', 'headers' => [], 'data' => [] ];
		}
		$start = microtime( true );
		try {
			$responses = call_user_func( [ $class, 'request_multiple' ], $requests, [ 'timeout' => 15, 'connect_timeout' => 10, 'verify' => false, 'follow_redirects' => false ] );
		} catch ( \Throwable $e ) {
			return self::step( 'parallel', $label, 'skipped', __( 'Not checked: the requests could not be sent.', 'royal-mcp' ) );
		}
		$wall     = microtime( true ) - $start;
		$statuses = [];
		foreach ( (array) $responses as $res ) {
			$statuses[] = is_object( $res ) && isset( $res->status_code ) ? (int) $res->status_code : 0;
		}
		return self::classify_parallel( (float) self::$last_median, $wall, $statuses );
	}

	/**
	 * Result of the parallel step from what came back.
	 *
	 * @param float $median   Seconds one request takes on its own.
	 * @param float $wall     Seconds until every parallel request had answered.
	 * @param int[] $statuses HTTP status per request; 0 when it failed or timed out.
	 * @return array Step.
	 */
	public static function classify_parallel( $median, $wall, array $statuses ) {
		$label  = __( 'Several requests at once', 'royal-mcp' );
		$sent   = count( $statuses );
		$failed = count( array_filter( $statuses, static function ( $s ) { return 200 !== (int) $s; } ) );
		if ( $sent > 0 && $failed > 0 ) {
			$codes = array_unique( array_map( static function ( $s ) { return (int) $s > 0 ? (string) (int) $s : __( 'no answer', 'royal-mcp' ); }, array_filter( $statuses, static function ( $s ) { return 200 !== (int) $s; } ) ) );
			return self::step(
				'parallel',
				$label,
				'problem',
				sprintf(
					/* translators: 1: requests that failed, 2: requests sent, 3: HTTP status codes */
					__( '%1$d of %2$d requests sent at the same time failed (%3$s). AI clients send several requests at once when they connect, so some of their calls will fail the same way. This usually means the hosting plan allows only a few PHP requests at a time: ask the host to raise that limit (PHP workers, PHP processes or entry processes), and connect AI clients to the compact address meanwhile.', 'royal-mcp' ),
					$failed,
					$sent,
					implode( ', ', $codes )
				)
			);
		}
		$median = max( 0.05, (float) $median );
		$queued = (float) $wall > 2.0 && (float) $wall > 2.5 * $median;
		if ( $sent > 0 && $queued ) {
			$at_once = max( 1, (int) round( $sent * $median / (float) $wall ) );
			return self::step(
				'parallel',
				$label,
				'warn',
				sprintf(
					/* translators: 1: requests sent, 2: seconds for all of them, 3: seconds for one, 4: requests the site seems to run at once */
					__( '%1$d requests sent at the same time took %2$s s together, against %3$s s for one, so they waited for each other: the site seems to run about %4$d at a time. AI clients send several requests at once when they connect and may time out on a busy moment. Ask the host whether the plan limits PHP requests running at the same time.', 'royal-mcp' ),
					$sent,
					number_format_i18n( (float) $wall, 1 ),
					number_format_i18n( $median, 1 ),
					$at_once
				)
			);
		}
		/* translators: 1: requests sent, 2: seconds */
		return self::step( 'parallel', $label, 'ok', sprintf( __( '%1$d requests at the same time all answered, in %2$s s together.', 'royal-mcp' ), $sent, number_format_i18n( (float) $wall, 1 ) ) );
	}

	/**
	 * Files left on disk where the sign-in documents live. A file at
	 * /.well-known/oauth-authorization-server stops the server from reaching WordPress for any
	 * address under it, so the namespaced document AI clients ask for gets the web server's 404.
	 *
	 * @param string[]|null $roots Folders to look in; the site's web root folders when null.
	 * @return array|null Step, or null when nothing is there.
	 */
	public static function well_known_files_step( $roots = null ) {
		if ( null === $roots ) {
			$roots = [ ABSPATH ];
			$doc   = isset( $_SERVER['DOCUMENT_ROOT'] ) ? (string) wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a folder path compared on disk only.
			if ( '' !== $doc ) {
				$roots[] = $doc;
			}
		}
		$found = [];
		foreach ( array_unique( array_map( static function ( $r ) { return rtrim( str_replace( '\\', '/', (string) $r ), '/' ); }, (array) $roots ) ) as $root ) {
			if ( '' === $root ) {
				continue;
			}
			foreach ( [ 'oauth-authorization-server', 'oauth-protected-resource', 'openid-configuration' ] as $name ) {
				if ( is_file( $root . '/.well-known/' . $name ) ) {
					$found[ $name ] = '/.well-known/' . $name;
				}
			}
		}
		if ( ! $found ) {
			return null;
		}
		$label     = __( 'Old sign-in files in /.well-known/', 'royal-mcp' );
		$list      = implode( ', ', array_values( $found ) );
		$namespace = '' !== OAuth_Server::namespace_issuer_path();
		return self::step(
			'well_known_files',
			$label,
			$namespace ? 'problem' : 'warn',
			$namespace
				/* translators: %s: file paths */
				? sprintf( __( 'These files are on the server: %s. While they are there, the sign-in addresses under them never reach WordPress and AI clients get a 404 on their next fresh sign-in, even if connections made earlier still work. Delete them (or rename them) unless another app on this domain needs them.', 'royal-mcp' ), $list )
				/* translators: %s: file paths */
				: sprintf( __( 'These files are on the server: %s. The web server sends them instead of the documents Royal MCP builds, so AI clients read whatever they say. Delete them (or rename them) unless another app on this domain needs them.', 'royal-mcp' ), $list ),
			Well_Known_Notice::STALE_SUPPORT_URL,
			__( 'Read the support article', 'royal-mcp' )
		);
	}

	private static function speed_step() {
		$label = __( 'Response time', 'royal-mcp' );
		$url   = add_query_arg( 'rest_route', '/royal-mcp/v1/.well-known/oauth-protected-resource', home_url( '/' ) );
		$times = [];
		self::$last_median = null;
		for ( $i = 0; $i < 3; $i++ ) {
			$start = microtime( true );
			$res   = wp_remote_get( $url, [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => false ] );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				return self::step( 'speed', $label, 'warn', __( 'The site could not reach its own address to time it (a loopback request was blocked or timed out), so there is no result for this step.', 'royal-mcp' ) );
			}
			$times[] = microtime( true ) - $start;
		}
		sort( $times );
		$median  = (float) $times[1];
		self::$last_median = $median;
		$compact = add_query_arg( 'tools', 'compact', rest_url( 'royal-mcp/v1/mcp' ) );
		if ( $median <= self::SLOW_SECONDS ) {
			/* translators: %s: seconds, one decimal */
			return self::step( 'speed', $label, 'ok', sprintf( __( 'About %s s per request.', 'royal-mcp' ), number_format_i18n( $median, 1 ) ) );
		}
		return self::step(
			'speed',
			$label,
			'warn',
			sprintf(
				/* translators: 1: seconds, one decimal, 2: MCP address with the compact tool list */
				__( 'About %1$s s per request. AI clients send several requests at once when they connect, and on a site this slow some of them can time out. If a client reports that it could not reach the site, connect it to the compact address instead, which sends a much smaller tool list: %2$s', 'royal-mcp' ),
				number_format_i18n( $median, 1 ),
				$compact
			)
		);
	}

	/**
	 * The sign-in address receives code_challenge and code_challenge_method: a request with a
	 * made-up client and the Doctor's one-time header, which the sign-in page answers only with
	 * the PKCE parameters that reached it (nothing is stored, logged or counted).
	 */
	private static function pkce_step() {
		$label     = __( 'Sign-in requests keep their PKCE parameters', 'royal-mcp' );
		$challenge = wp_generate_password( 43, false );
		$url       = add_query_arg(
			[
				'response_type'         => 'code',
				'client_id'             => 'royal-mcp-doctor-probe',
				'redirect_uri'          => rawurlencode( 'https://doctor-probe.invalid/callback' ),
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
				'state'                 => 'doctor-probe',
			],
			OAuth_Server::probe_authorize_url()
		);
		$probe     = wp_generate_password( 32, false );
		$probe_key = self::PROBE_KEY . '_' . md5( $probe );
		\Royal_MCP\MCP\Support\Durable::set( $probe_key, $probe, MINUTE_IN_SECONDS );
		$res = wp_remote_get( $url, [ 'timeout' => 5, 'redirection' => 0, 'sslverify' => false, 'headers' => [ self::PROBE_HEADER => $probe ] ] );
		\Royal_MCP\MCP\Support\Durable::delete( $probe_key );
		if ( is_wp_error( $res ) ) {
			return self::step( 'pkce', $label, 'warn', __( 'The site could not reach its own sign-in address to check this (loopback blocked or timed out). AI apps outside may still sign in.', 'royal-mcp' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) || 'pkce' !== ( $json['royal_mcp_doctor'] ?? '' ) || ! is_array( $json['received'] ?? null ) ) {
			/* translators: %d: HTTP status code */
			return self::step( 'pkce', $label, 'warn', sprintf( __( 'The sign-in address answered HTTP %d without the check\'s reply, so this could not be checked. A security plugin, a firewall or a cache may be answering it.', 'royal-mcp' ), $code ) );
		}
		$missing = [];
		if ( empty( $json['received']['code_challenge'] ) ) {
			$missing[] = 'code_challenge';
		}
		if ( true !== ( $json['received']['code_challenge_method_s256'] ?? null ) ) {
			$missing[] = 'code_challenge_method';
		}
		if ( ! $missing ) {
			return self::step( 'pkce', $label, 'ok' );
		}
		return self::step(
			'pkce',
			$label,
			'problem',
			/* translators: %s: names of the missing query parameters */
			sprintf( __( 'The host or a firewall removes %s from sign-in requests before they reach Royal MCP, so AI apps cannot sign in. Ask the host to let these query parameters through on this site.', 'royal-mcp' ), implode( ' and ', $missing ) ),
			self::PKCE_SUPPORT_URL,
			__( 'Read the support article', 'royal-mcp' )
		);
	}

	/** Support article for sign-in requests that lose their PKCE parameters on the way in. */
	const PKCE_SUPPORT_URL = Help_Page::SUPPORT_URLS['pkce_stripped'];

	/** Shown when the sign-in address has had to be put back: how often, when, and the next try. */
	private static function rule_restore_step() {
		if ( ! class_exists( '\\Royal_MCP_Plugin' ) || ! method_exists( '\\Royal_MCP_Plugin', 'rule_restore_state' ) ) {
			return null;
		}
		\Royal_MCP_Plugin::settle_rule_restore_state();
		$s = \Royal_MCP_Plugin::rule_restore_state();
		if ( $s['count'] < 1 ) {
			return null;
		}
		$fmt   = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		$label = __( 'The sign-in addresses stay in place', 'royal-mcp' );
		$wait  = $s['next'] > time() ? human_time_diff( time(), $s['next'] ) : __( 'on the next page load', 'royal-mcp' );
		if ( $s['count'] < 2 ) {
			/* translators: %s: date and time */
			return self::step( 'rule_restore', $label, 'info', sprintf( __( 'The sign-in address was missing from the site\'s stored addresses and was put back on %s.', 'royal-mcp' ), wp_date( $fmt, $s['last'] ) ) );
		}
		return self::step(
			'rule_restore',
			$label,
			'warn',
			/* translators: 1: date and time, 2: time until the next try (e.g. "4 hours") */
			sprintf( __( 'Something keeps removing the sign-in addresses; last restored %1$s, retrying in %2$s. Another plugin that rebuilds the site\'s addresses is the usual cause. Saving Settings → Permalinks puts them back now.', 'royal-mcp' ), wp_date( $fmt, $s['last'] ), $wait ),
			admin_url( 'options-permalink.php' ),
			__( 'Permalinks settings', 'royal-mcp' )
		);
	}

	/** Shown after the site could not fetch an AI app's client information document. */
	private static function cimd_step() {
		if ( ! method_exists( Token_Store::class, 'cimd_fetch_failure' ) ) {
			return null;
		}
		$f = Token_Store::cimd_enabled() ? Token_Store::cimd_fetch_failure() : null;
		if ( null === $f ) {
			return null;
		}
		$fmt   = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		$label = __( 'AI app information documents can be fetched', 'royal-mcp' );
		$host  = '' !== $f['host'] ? $f['host'] : '-';
		if ( Token_Store::cimd_fallback_active() ) {
			return self::step(
				'cimd',
				$label,
				'warn',
				/* translators: 1: date and time, 2: date and time, 3: host name as reported in the request */
				sprintf( __( 'On %1$s a client\'s metadata document could not be fetched. Until %2$s the site asks AI apps to register instead. If sign-in keeps failing, the host may be blocking outgoing requests: use manual credentials (OAuth Client ID and Secret). Reported document host: %3$s', 'royal-mcp' ), wp_date( $fmt, $f['at'] ), wp_date( $fmt, $f['until'] ), $host ),
				admin_url( 'admin.php?page=' . Menu_Layout::CONNECTIONS ),
				__( 'Connection settings', 'royal-mcp' )
			);
		}
		/* translators: 1: date and time, 2: host name as reported in the request */
		return self::step( 'cimd', $label, 'info', sprintf( __( 'A client\'s metadata document last failed to fetch on %1$s. The site offers these documents to AI apps again; the next successful fetch clears this. Reported document host: %2$s', 'royal-mcp' ), wp_date( $fmt, $f['at'] ), $host ) );
	}

	/** What the Activity Log shows of real clients: the last sign-in and the last tool call. */
	private static function activity_step() {
		global $wpdb;
		$table = $wpdb->prefix . 'royal_mcp_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix
		// The log is stamped by the database clock, so the window is expressed on that clock.
		$since = gmdate( 'Y-m-d H:i:s', time() + \Royal_MCP\Admin\Settings_Page::db_clock_offset() - 30 * DAY_IN_SECONDS - DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix
		$call = $wpdb->get_var( $wpdb->prepare( "SELECT timestamp FROM `{$table}` WHERE timestamp >= %s AND action LIKE %s AND status = 'success' ORDER BY id DESC LIMIT 1", $since, $wpdb->esc_like( 'tools/call:' ) . '%' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix
		$sign = $wpdb->get_var( $wpdb->prepare( "SELECT timestamp FROM `{$table}` WHERE timestamp >= %s AND action = 'oauth:token' AND status = 'success' ORDER BY id DESC LIMIT 1", $since ) );
		$fmt  = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		$when = static function ( $ts ) use ( $fmt ) {
			// Shown as the Activity Log shows the same column.
			return $ts ? \Royal_MCP\Admin\Settings_Page::log_time( $ts, $fmt ) : __( 'none in the last 30 days', 'royal-mcp' );
		};
		/* translators: 1: date of the last sign-in, 2: date of the last tool call */
		$detail = sprintf( __( 'Last AI sign-in: %1$s. Last tool call: %2$s.', 'royal-mcp' ), $when( $sign ), $when( $call ) );
		// The last refused sign-in or MCP request, with the reason the log recorded.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from $wpdb->prefix
		$refused = $wpdb->get_row( $wpdb->prepare( "SELECT action, response_data, timestamp FROM `{$table}` WHERE timestamp >= %s AND status = 'error' AND ( action LIKE %s OR action LIKE %s ) ORDER BY id DESC LIMIT 1", $since, $wpdb->esc_like( 'oauth:' ) . '%', $wpdb->esc_like( 'mcp:' ) . '%' ), ARRAY_A );
		if ( $refused ) {
			$data   = json_decode( (string) $refused['response_data'], true );
			$reason = is_array( $data ) ? (string) ( $data['description'] ?? ( $data['error_message'] ?? ( $data['error']['message'] ?? ( $data['message'] ?? ( $data['error_code'] ?? ( $data['code'] ?? '' ) ) ) ) ) ) : '';
			$reason = '' !== $reason ? $reason : (string) $refused['action'];
			/* translators: 1: date, 2: what was refused (e.g. oauth:token), 3: the reason recorded */
			$detail .= ' ' . sprintf( __( 'Last refused request: %1$s, %2$s: %3$s', 'royal-mcp' ), $when( $refused['timestamp'] ), (string) $refused['action'], wp_html_excerpt( wp_strip_all_tags( $reason ), 200, '...' ) );
		}
		return self::step( 'activity', __( 'Real clients seen', 'royal-mcp' ), $call ? 'ok' : 'info', $detail, admin_url( 'admin.php?page=royal-mcp-logs' ), __( 'Activity Log', 'royal-mcp' ) );
	}

	private static function from_health( $key, array $r ) {
		$map    = [ 'good' => 'ok', 'recommended' => 'warn', 'critical' => 'problem' ];
		$link   = '';
		$text   = '';
		if ( preg_match( '/<a href="([^"]+)"[^>]*>([^<]+)<\/a>/', (string) ( $r['actions'] ?? '' ), $m ) ) {
			$link = html_entity_decode( $m[1] );
			$text = html_entity_decode( $m[2] );
		}
		return self::step( $key, wp_strip_all_tags( (string) $r['label'] ), $map[ $r['status'] ?? 'good' ] ?? 'warn', trim( wp_strip_all_tags( (string) ( $r['description'] ?? '' ) ) ), $link, $text );
	}

	/**
	 * Settings of All-In-One Security that stop an AI app before it reaches Royal MCP. Read from
	 * that plugin's saved settings; nothing is changed. Null when the plugin is not active.
	 */
	private static function security_plugin_step() {
		if ( ! class_exists( 'AIO_WP_Security' ) && ! defined( 'AIO_WP_SECURITY_VERSION' ) ) {
			return null;
		}
		$label = __( 'All-In-One Security settings', 'royal-mcp' );
		$conf  = get_option( 'aio_wp_security_configs', [] );
		$conf  = is_array( $conf ) ? $conf : [];
		$on    = static function ( $key ) use ( $conf ) {
			return isset( $conf[ $key ] ) && '1' === (string) $conf[ $key ];
		};
		$found = [];
		if ( $on( 'aiowps_disallow_unauthorized_rest_requests' ) ) {
			$allowed = isset( $conf['aios_whitelisted_rest_routes'] ) && is_array( $conf['aios_whitelisted_rest_routes'] ) ? array_map( 'strval', $conf['aios_whitelisted_rest_routes'] ) : [];
			if ( ! in_array( 'royal-mcp', $allowed, true ) ) {
				$found[] = __( '"Disallow unauthorized REST requests" is on and the royal-mcp route is not on its allowed list, so every request from an AI app is refused before it can sign in. Add royal-mcp to the allowed REST routes.', 'royal-mcp' );
			}
		}
		if ( $on( 'aiowps_enable_6g_firewall' ) && $on( 'aiowps_6g_block_agents' ) ) {
			$found[] = __( 'The 6G rule that blocks user agents is on. It refuses the programs some AI apps sign in with, so connecting can fail with a 403.', 'royal-mcp' );
		}
		if ( $on( 'aiowps_enable_6g_firewall' ) && $on( 'aiowps_6g_block_query' ) ) {
			$found[] = __( 'The 6G rule that blocks query strings is on. It refuses a sign-in that returns to an app on the same computer (an address with 127.0.0.1 in it).', 'royal-mcp' );
		}
		if ( $on( 'aiowps_ban_post_blank_headers' ) ) {
			$found[] = __( '"Ban POST requests that have a blank user-agent and referer" is on. An AI app that sends neither gets its address blocked.', 'royal-mcp' );
		}
		if ( $on( 'aiowps_http_authentication_frontend' ) ) {
			$found[] = __( 'HTTP authentication for the front of the site is on. An AI app cannot send that password together with its own sign-in, so it cannot connect.', 'royal-mcp' );
		}
		if ( $on( 'aiowps_enable_rename_login_page' ) || $on( 'aiowps_enable_brute_force_attack_prevention' ) ) {
			$found[] = __( 'The login page is renamed or protected by a cookie. The approval step of connecting an AI app goes through the login page, so approve while already signed in to WordPress in the same browser.', 'royal-mcp' );
		}
		if ( ! $found ) {
			return self::step( 'security_plugin', $label, 'ok', __( 'None of the settings that block AI apps are on.', 'royal-mcp' ) );
		}
		return self::step( 'security_plugin', $label, 'warn', implode( ' ', $found ) );
	}

	/**
	 * Warns when wp-config.php does not define AUTH_KEY and AUTH_SALT. WordPress then keeps
	 * generated keys in the options table, so secrets Royal MCP derives from them are guarded
	 * only by the database. Null when both are defined.
	 */
	private static function salts_step() {
		$missing = [];
		foreach ( [ 'AUTH_KEY', 'AUTH_SALT' ] as $name ) {
			$value = defined( $name ) ? (string) constant( $name ) : '';
			if ( '' === $value || 'put your unique phrase here' === $value ) {
				$missing[] = $name;
			}
		}
		if ( ! $missing ) {
			return null;
		}
		return self::step(
			'salts',
			__( 'Security keys in wp-config.php', 'royal-mcp' ),
			'warn',
			sprintf(
				/* translators: %s: names of the missing constants */
				__( '%s is not set in wp-config.php, so WordPress keeps its own generated key in the database. Royal MCP protects stored sign-in secrets with these keys, so on this site the database alone holds everything needed to read them. Add fresh keys from the WordPress secret-key generator to wp-config.php. Everyone is signed out once when the keys change.', 'royal-mcp' ),
				implode( ' / ', $missing )
			)
		);
	}

	private static function step( $key, $label, $status, $detail = '', $link = '', $link_text = '' ) {
		return [ 'key' => (string) $key, 'label' => (string) $label, 'status' => (string) $status, 'detail' => (string) $detail, 'link' => (string) $link, 'link_text' => (string) $link_text ];
	}

	/** Dashboard card. */
	public static function render_card() {
		$last = self::last();
		$fmt  = trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		echo '<div class="royal-mcp-dash-card royal-mcp-dash-doctor" id="royal-mcp-doctor">';
		echo '<h2>' . esc_html__( 'Connection Doctor', 'royal-mcp' ) . '</h2>';
		echo '<p class="royal-mcp-dash-sub">' . esc_html__( 'Walks the path an AI app takes to connect, from inside this site, and names the first step that blocks it.', 'royal-mcp' ) . '</p>';
		if ( null === $last ) {
			echo '<p>' . esc_html__( 'Not run yet.', 'royal-mcp' ) . '</p>';
		} else {
			if ( $last['ok'] ) {
				echo '<p class="royal-mcp-dash-ok">' . esc_html__( 'Every step passed. If an AI app still cannot connect, its own network or a rule in front of this site (a CDN or the host) may block it; the steps below are what this site sees.', 'royal-mcp' ) . '</p>';
			} else {
				/* translators: %s: name of the step that blocks */
				echo '<p class="royal-mcp-doctor-first"><strong>' . esc_html( sprintf( __( 'Blocked at: %s', 'royal-mcp' ), $last['first_problem']['label'] ) ) . '</strong></p>';
			}
			$icons = [ 'ok' => '&#10003;', 'problem' => '&#10007;', 'warn' => '!', 'skipped' => '&ndash;', 'info' => 'i' ];
			echo '<ol class="royal-mcp-doctor-steps">';
			foreach ( $last['steps'] as $s ) {
				echo '<li class="is-' . esc_attr( $s['status'] ) . '"><span class="royal-mcp-doctor-mark" aria-hidden="true">' . wp_kses( $icons[ $s['status'] ] ?? '?', [] ) . '</span><span><strong>' . esc_html( $s['label'] ) . '</strong>';
				if ( '' !== $s['detail'] && 'ok' !== $s['status'] || ( 'activity' === $s['key'] ) ) {
					echo '<span class="royal-mcp-doctor-detail">' . esc_html( $s['detail'] ) . '</span>';
				}
				if ( '' !== $s['link'] && 'ok' !== $s['status'] ) {
					echo ' <a href="' . esc_url( $s['link'] ) . '"' . ( 0 === strpos( $s['link'], 'https://royalplugins.com/' ) ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( '' !== $s['link_text'] ? $s['link_text'] : __( 'How to fix', 'royal-mcp' ) ) . '</a>';
				}
				echo '</span></li>';
			}
			echo '</ol>';
			/* translators: %s: date and time */
			echo '<p class="royal-mcp-dash-sub">' . esc_html( sprintf( __( 'Checked %s.', 'royal-mcp' ), wp_date( $fmt, (int) $last['checked_at'] ) ) ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RUN_ACTION ) . '">';
		wp_nonce_field( self::RUN_ACTION );
		echo '<button type="submit" class="button">' . esc_html( null === $last ? __( 'Run the check', 'royal-mcp' ) : __( 'Run it again', 'royal-mcp' ) ) . '</button>';
		echo '</form>';
		echo '</div>';
	}
}
