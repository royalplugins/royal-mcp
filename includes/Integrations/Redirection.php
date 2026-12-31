<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Undo_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Redirection MCP Integration.
 *
 * Registers MCP tools for the Redirection plugin (John Godley, ~2M+ installs).
 * Only loaded when Redirection is active.
 *
 * Redirection's PHP API is documented as "subject to change" upstream, so every
 * class_exists / method_exists is defensive by design — a missing method returns
 * a clean tool error rather than a fatal.
 */
class Redirection {

	/**
	 * Check if Redirection is available.
	 */
	public static function is_available() {
		return class_exists( '\Red_Item' ) && class_exists( '\Red_Group' );
	}

	/**
	 * Get tool definitions for MCP tools/list response.
	 */
	public static function get_tools() {
		// Always register so tools appear in MCP tools/list regardless of the
		// underlying plugin activation state. execute_tool gates at call time
		// with a clean 'not active' throw. Prevents ghost-tools UX where
		// activating a plugin post-MCP-connection requires the client to
		// reconnect before the tools become discoverable.
		return array(
			array(
				'name'        => 'redirection_list_redirects',
				'description' => 'List redirects from the Redirection plugin. Direct read from the wp_redirection_items table. Filter by group_id or a URL substring; default limit 50, max 200.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit'    => array( 'type' => 'integer', 'description' => 'Max redirects to return (default 50, max 200)' ),
						'group_id' => array( 'type' => 'integer', 'description' => 'Only return redirects in this group (use redirection_list_groups to discover IDs)' ),
						'search'   => array( 'type' => 'string', 'description' => 'Case-insensitive substring match against source URL' ),
					),
				),
			),
			array(
				'name'        => 'redirection_create_redirect',
				'description' => 'Create a redirect using the Redirection plugin. Wraps Red_Item::create. status_code defaults to 301 (permanent). Returns an undo token (undo deletes the redirect). Pass dry_run: true to check the redirect without creating it. A regex source that can match more than one address needs confirm: true.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'source_url'  => array( 'type' => 'string', 'description' => 'Source path (e.g. /old-page/) or full URL' ),
						'target_url'  => array( 'type' => 'string', 'description' => 'Destination path or full URL. An address that leads back to source_url is refused, also as ?p=, ?page_id= or ?attachment_id=.' ),
						'status_code' => array( 'type' => 'integer', 'enum' => array( 301, 302, 307 ), 'description' => 'HTTP status code (301 permanent, 302 temp, 307 preserved-method)' ),
						'group_id'    => array( 'type' => 'integer', 'description' => 'Group to file this redirect under. Defaults to the first enabled Redirection group; the reply says which.' ),
						'regex'       => array( 'type' => 'boolean', 'description' => 'Treat source_url as a regex pattern. Default false. Regex sources are limited to 250 characters, may not nest repeats such as (a+)+, and may not name wp-admin, wp-login, xmlrpc, wp-json, wp-cron or .well-known, or match an address AI apps connect through.' ),
						'title'       => array( 'type' => 'string', 'description' => 'Optional human-readable title for admin display.' ),
						'allow_protected_source' => array( 'type' => 'boolean', 'description' => 'Allow a source that matches the home page, wp-login.php, wp-admin, the REST API, xmlrpc.php, wp-cron.php, /.well-known/ or an address AI apps connect through (/mcp, /authorize, /token, /register, /revoke). Redirecting those can lock everyone out of the site or break the connection of AI apps. Only counts together with confirm_protected_source: true. Default false.' ),
						'confirm_protected_source' => array( 'type' => 'boolean', 'description' => 'Second switch for allow_protected_source; both must be true. Default false.' ),
						'allow_external_destination' => array( 'type' => 'boolean', 'description' => 'Allow a target on another site (a full URL with another host). Default false.' ),
						'confirm'     => array( 'type' => 'boolean', 'description' => 'Required as true for a regex source that can match more than one address (anything but ^/one/literal/path$), after the user agreed to the pattern.' ),
						'dry_run'     => array( 'type' => 'boolean', 'description' => 'Check the redirect and report what would be created, without creating it. Default false.' ),
					),
					'required'   => array( 'source_url', 'target_url' ),
				),
			),
			array(
				'name'        => 'redirection_update_redirect',
				'description' => 'Update an existing Redirection entry by ID. Pass only the fields you want to change. Returns an undo token (undo restores the redirect as it was). Pass dry_run: true to see the change without making it. Changing or enabling a redirect whose regex source can match more than one address needs confirm: true.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer', 'description' => 'Redirect ID (use redirection_list_redirects to discover)' ),
						'target_url'  => array( 'type' => 'string', 'description' => 'New destination path or full URL. An address that leads back to the source is refused, also as ?p=, ?page_id= or ?attachment_id=.' ),
						'status_code' => array( 'type' => 'integer', 'enum' => array( 301, 302, 307 ) ),
						'enabled'     => array( 'type' => 'boolean', 'description' => 'Enable (true) or disable (false) the redirect' ),
						'allow_protected_source' => array( 'type' => 'boolean', 'description' => 'Allow a source that matches the home page, wp-login.php, wp-admin, the REST API, xmlrpc.php, wp-cron.php, /.well-known/ or an address AI apps connect through (/mcp, /authorize, /token, /register, /revoke). Redirecting those can lock everyone out of the site or break the connection of AI apps. Only counts together with confirm_protected_source: true. Default false.' ),
						'confirm_protected_source' => array( 'type' => 'boolean', 'description' => 'Second switch for allow_protected_source; both must be true. Default false.' ),
						'allow_external_destination' => array( 'type' => 'boolean', 'description' => 'Allow a target on another site (a full URL with another host). Default false.' ),
						'confirm'     => array( 'type' => 'boolean', 'description' => 'Required as true for a regex source that can match more than one address (anything but ^/one/literal/path$), after the user agreed to the pattern.' ),
						'dry_run'     => array( 'type' => 'boolean', 'description' => 'Report what would change, without changing it. Default false.' ),
					),
					'required'   => array( 'id' ),
				),
			),
			array(
				'name'        => 'redirection_list_groups',
				'description' => 'List the Redirection group registry. Direct read from wp_redirection_groups. Use group IDs to file new redirects into the correct category.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
		);
	}

	/**
	 * Execute a Redirection MCP tool.
	 */
	public static function execute_tool( $name, $args ) {
		// umbrella cap check BEFORE the active-check. Without this order a Subscriber
		// receives "Redirection is not active" and learns whether the plugin is installed.
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use Redirection tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Redirection plugin is not active' );
		}

		switch ( $name ) {
			case 'redirection_list_redirects':
				return self::list_redirects( $args );
			case 'redirection_create_redirect':
				return self::create_redirect( $args );
			case 'redirection_update_redirect':
				return self::update_redirect( $args );
			case 'redirection_list_groups':
				return self::list_groups();
			default:
				throw new \Exception( 'Unknown Redirection tool: ' . esc_html( $name ) );
		}
	}

	private static function list_redirects( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_items';
		$limit = isset( $args['limit'] ) ? max( 1, min( intval( $args['limit'] ), 200 ) ) : 50;

		$where  = array( '1=1' );
		$params = array();
		if ( isset( $args['group_id'] ) ) {
			$where[]  = 'group_id = %d';
			$params[] = intval( $args['group_id'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'url LIKE %s';
			$params[] = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
		}

		$sql = "SELECT id, url, match_url, action_data, action_type, action_code, regex, position, status, group_id FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
		$params[] = $limit;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- table name built from $wpdb->prefix; $sql is fixed SQL with placeholders; values bound by prepare()
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map( function ( $r ) {
			return array(
				'id'          => (int) $r['id'],
				'source_url'  => (string) $r['url'],
				'target_url'  => (string) $r['action_data'],
				'status_code' => (int) $r['action_code'],
				'regex'       => ! empty( $r['regex'] ),
				'enabled'     => 'enabled' === $r['status'],
				'group_id'    => (int) $r['group_id'],
				'position'    => (int) $r['position'],
			);
		}, $rows );
	}

	/**
	 * A destination is a path on this site that starts with one "/", or a full http(s) address
	 * that names its host. Anything else (a scheme with no host such as "http:example.com",
	 * "//host", backslashes, a bare name) can be read by a browser as another site without
	 * naming it, so it is refused rather than guessed.
	 *
	 * @param mixed $raw Requested destination.
	 * @return string The destination as stored.
	 */
	public static function checked_target( $raw ) {
		$t = is_string( $raw ) ? trim( $raw ) : '';
		$refuse = 'target_url must be a path on this site starting with one "/" (for example /new-page/) or a full address starting with https:// or http:// and naming its host. Nothing was changed.';
		if ( '' === $t || false !== strpos( $t, chr( 92 ) ) || preg_match( '/[\x00-\x20\x7f]/', $t ) ) {
			throw new \Exception( esc_html( $refuse ) );
		}
		if ( '/' === $t[0] ) {
			if ( isset( $t[1] ) && '/' === $t[1] ) {
				throw new \Exception( esc_html( $refuse ) );
			}
			return esc_url_raw( $t );
		}
		if ( ! preg_match( '#^https?://[^/?\#@]+#i', $t ) || '' === (string) wp_parse_url( $t, PHP_URL_HOST ) ) {
			throw new \Exception( esc_html( $refuse ) );
		}
		$clean = esc_url_raw( $t );
		if ( '' === $clean ) {
			throw new \Exception( esc_html( $refuse ) );
		}
		return $clean;
	}

	/** A path as two redirect addresses are compared: decoded, lower-case, without query or trailing slash. */
	private static function compared_path( $path ) {
		// The query is left out: with Redirection's "ignore query" matching the same path still loops.
		$path = strtolower( rawurldecode( (string) strtok( (string) $path, '?#' ) ) );
		$path = '/' . ltrim( (string) preg_replace( '#/+#', '/', $path ), '/' );
		$path = rtrim( $path, '/' );
		return '' === $path ? '/' : $path;
	}

	/**
	 * The addresses on this site a visitor passes when sent to a target: the target itself, then
	 * wherever WordPress sends that request on (the permalink behind ?p=, ?page_id= or
	 * ?attachment_id=, a renamed post, the tidy form of a path).
	 *
	 * @param string $target Destination as stored.
	 * @return string[] Path and query of each; empty when the target is on another site.
	 */
	public static function addresses_reached( $target ) {
		global $wp_rewrite;
		$t = trim( (string) $target );
		if ( '' === $t || self::target_is_external( $t ) ) {
			return array();
		}
		$t = explode( '#', $t, 2 )[0];
		if ( '/' !== substr( $t, 0, 1 ) ) {
			$t = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/?]*#i', '', $t );
			$t = '/' === substr( $t, 0, 1 ) ? $t : '/' . $t;
		}
		$out = array( $t );
		if ( 1 === preg_match( '/\$\{?\d/', $t ) ) {
			return $out; // Part of the address is only known per request.
		}
		$at   = Redirects301::request_key( $t );
		$seen = array( $at => true );
		for ( $hop = 0; $hop < 5; $hop++ ) {
			$at = Redirects301::request_key( Redirects301::wordpress_sends_to( $at ) );
			if ( '' === $at || isset( $seen[ $at ] ) ) {
				break;
			}
			$seen[ $at ] = true;
			$out[]       = false === strpos( $at, '?' ) && $wp_rewrite->use_trailing_slashes ? $at . '/' : $at;
		}
		return $out;
	}

	/**
	 * Refuse a redirect whose destination leads back to its own source on this site: visitors
	 * would loop. Paths are compared decoded, lower-case, without query or trailing slash; a
	 * regex source is matched against each address the visitor would reach.
	 *
	 * @param string $source   Source as stored.
	 * @param bool   $is_regex Whether the source is a regex.
	 * @param string $target   Destination as stored.
	 */
	public static function refuse_self_target( $source, $is_regex, $target ) {
		$s = trim( (string) $source );
		if ( ! $is_regex && '/' !== substr( $s, 0, 1 ) && '' !== (string) wp_parse_url( $s, PHP_URL_HOST ) ) {
			$s = (string) wp_parse_url( $s, PHP_URL_PATH );
		}
		foreach ( self::addresses_reached( $target ) as $n => $address ) {
			if ( $is_regex ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern is refused by validate_regex_source()
				$loops = 1 === @preg_match( '@' . str_replace( '@', '\\@', rawurldecode( $s ) ) . '@', $address );
			} else {
				$loops = self::compared_path( $s ) === self::compared_path( $address );
			}
			if ( ! $loops ) {
				continue;
			}
			if ( $n > 0 ) {
				throw new \Exception( sprintf( 'target_url leads back to source_url: WordPress sends visitors from it to %s, so they would loop. Nothing was changed.', esc_html( $address ) ) );
			}
			throw new \Exception( $is_regex ? 'target_url is an address this regex source matches, so visitors would loop. Nothing was changed.' : 'target_url is the same address as source_url, so visitors would loop. Nothing was changed.' );
		}
	}

	private static function create_redirect( $args ) {
		if ( empty( $args['source_url'] ) || empty( $args['target_url'] ) || ! is_string( $args['source_url'] ) || ! is_string( $args['target_url'] ) ) {
			throw new \Exception( 'source_url and target_url are required strings' );
		}
		if ( ! method_exists( '\Red_Item', 'create' ) ) {
			throw new \Exception( 'Red_Item::create not available in this Redirection version.' );
		}

		$is_regex = self::flag( $args, 'regex' );
		$source   = self::as_stored_source( self::source_text( $args['source_url'] ), $is_regex );
		if ( '' === $source ) {
			throw new \Exception( 'source_url is empty once characters that cannot be kept are removed.' );
		}
		if ( $is_regex ) {
			self::validate_regex_source( $source );
		}
		self::refuse_protected_source( $source, $is_regex, $args );

		$status_code = isset( $args['status_code'] ) ? self::status_code_arg( $args['status_code'] ) : 301;

		$group_note = '';
		if ( isset( $args['group_id'] ) && 0 !== $args['group_id'] && '0' !== $args['group_id'] ) {
			$group_id = self::positive_int_arg( $args['group_id'], 'group_id' );
		} else {
			$group = self::default_group();
			if ( ! $group ) {
				throw new \Exception( 'No enabled Redirection group exists. Create or enable a group in Redirection, or pass group_id.' );
			}
			$group_id   = (int) $group['id'];
			$group_note = sprintf( ' Filed under group %d (%s), the first enabled group, because no group_id was given.', $group_id, (string) $group['name'] );
		}

		$data = array(
			'url'         => $source,
			'action_data' => array( 'url' => self::checked_target( $args['target_url'] ) ),
			'action_type' => 'url',
			'action_code' => $status_code,
			'match_type'  => 'url',
			'group_id'    => $group_id,
			'regex'       => $is_regex,
			'title'       => isset( $args['title'] ) && is_scalar( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '',
		);

		self::refuse_external_target( $data['action_data']['url'], $args );
		self::refuse_self_target( $source, $is_regex, $data['action_data']['url'] );

		$struct = array(
			'source_url'  => $data['url'],
			'target_url'  => $data['action_data']['url'],
			'status_code' => $data['action_code'],
			'regex'       => $is_regex,
			'group_id'    => $group_id,
		);

		$needs_confirm = $is_regex && ! self::regex_is_single_path( $source );
		if ( self::flag( $args, 'dry_run' ) ) {
			self::check_with_sanitizer( $data );
			return Envelope::success(
				'Dry run: nothing was created. This redirect would be created.' . $group_note . ( $needs_confirm ? ' The regex can match more than one address, so creating it needs confirm: true.' : '' ),
				array( 'dry_run' => true, 'would_create' => $struct, 'confirm_required' => $needs_confirm, 'message' => 'Dry run: nothing was created.' . $group_note )
			);
		}
		if ( $is_regex ) {
			self::require_regex_confirm( $source, $args );
		}

		$result = \Red_Item::create( $data );
		if ( is_wp_error( $result ) ) {
			throw new \Exception( 'Failed to create redirect: ' . esc_html( $result->get_error_message() ) );
		}
		$id = is_object( $result ) && method_exists( $result, 'get_id' ) ? (int) $result->get_id() : 0;

		$undo = null;
		if ( $id > 0 ) {
			$undo = Undo_Store::store( array(
				'op'           => 'redirection_create_redirect',
				'summary'      => sprintf( 'Delete redirect %d (%s)', $id, $data['url'] ),
				'target'       => array( 'redirect_id' => $id ),
				'pre_op_state' => array( 'created_fingerprint' => self::fingerprint( $id ) ),
			) );
		}
		return Envelope::success(
			sprintf( 'Redirect %d created.', $id ) . $group_note,
			array_merge( array( 'id' => $id ), $struct, array( 'message' => 'Redirect created.' . $group_note ) ),
			$undo
		);
	}

	private static function update_redirect( $args ) {
		if ( empty( $args['id'] ) ) {
			throw new \Exception( 'id is required' );
		}
		if ( ! method_exists( '\Red_Item', 'get_by_id' ) ) {
			throw new \Exception( 'Red_Item::get_by_id not available in this Redirection version.' );
		}

		$id   = self::positive_int_arg( $args['id'], 'id' );
		$item = \Red_Item::get_by_id( $id );
		if ( ! $item ) {
			throw new \Exception( 'Redirect not found: ' . intval( $id ) );
		}
		if ( ! method_exists( $item, 'update' ) || ! method_exists( $item, 'to_json' ) ) {
			throw new \Exception( 'Red_Item::update not available in this Redirection version.' );
		}

		$changes = array();
		if ( isset( $args['target_url'] ) ) {
			if ( ! is_string( $args['target_url'] ) || '' === trim( $args['target_url'] ) ) {
				throw new \Exception( 'target_url must be a non-empty string.' );
			}
			$changes['target_url'] = self::checked_target( $args['target_url'] );
			self::refuse_external_target( $changes['target_url'], $args );
		}
		if ( isset( $args['status_code'] ) ) {
			$changes['status_code'] = self::status_code_arg( $args['status_code'] );
		}
		$enable = null;
		if ( array_key_exists( 'enabled', $args ) ) {
			$raw_enabled = $args['enabled'];
			if ( is_bool( $raw_enabled ) ) {
				$enable = $raw_enabled;
			} elseif ( ( is_int( $raw_enabled ) || is_string( $raw_enabled ) ) && '' !== trim( (string) $raw_enabled ) ) {
				$enable = filter_var( $raw_enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			}
			if ( null === $enable ) {
				throw new \Exception( 'enabled must be true or false.' );
			}
		}
		if ( empty( $changes ) && null === $enable ) {
			throw new \Exception( 'No updatable fields provided (target_url, status_code, or enabled)' );
		}

		$before = self::read_row( $id );
		if ( ! $before ) {
			throw new \Exception( 'Redirect not found: ' . intval( $id ) );
		}
		$json = $item->to_json();
		if ( isset( $changes['target_url'] ) ) {
			self::refuse_self_target( (string) $json['url'], ! empty( $json['regex'] ), $changes['target_url'] );
		}

		// The full current redirect with the requested changes applied:
		// Redirection validates every field on update, not only the changed ones.
		$details = array(
			'url'         => (string) $json['url'],
			'regex'       => ! empty( $json['regex'] ),
			'match_type'  => (string) $json['match_type'],
			'action_type' => (string) $json['action_type'],
			'action_code' => (int) $json['action_code'],
			'action_data' => is_array( $json['action_data'] ) ? $json['action_data'] : array(),
			'group_id'    => (int) $json['group_id'],
			'title'       => (string) $json['title'],
			'match_data'  => $json['match_data'],
			'position'    => (int) $json['position'],
		);
		if ( ( isset( $changes['target_url'] ) || isset( $changes['status_code'] ) )
			&& ( 'url' !== $details['match_type'] || 'url' !== $details['action_type'] ) ) {
			throw new \Exception( sprintf( 'Redirect %d uses the %s match and the %s action, so its target and status code are set in Redirection itself. Only enabled can be changed here.', $id, esc_html( $details['match_type'] ), esc_html( $details['action_type'] ) ) );
		}
		if ( isset( $changes['target_url'] ) ) {
			$details['action_data']['url'] = $changes['target_url'];
		}
		if ( isset( $changes['status_code'] ) ) {
			$details['action_code'] = $changes['status_code'];
		}

		$is_enabled = 'enabled' === (string) $before['status'];
		$will_be_on = null === $enable ? $is_enabled : $enable;
		// A redirect that will be live after this call is checked like a new one.
		if ( $will_be_on && ( ! empty( $changes ) || ( true === $enable && ! $is_enabled ) ) ) {
			self::refuse_protected_source( $details['url'], ! empty( $details['regex'] ), $args );
			if ( empty( $changes ) && 'url' === $details['match_type'] && 'url' === $details['action_type'] && isset( $details['action_data']['url'] ) && is_string( $details['action_data']['url'] ) ) {
				self::refuse_self_target( $details['url'], ! empty( $details['regex'] ), $details['action_data']['url'] );
			}
		}

		$would = array();
		if ( isset( $changes['target_url'] ) ) {
			$would['target_url'] = array( 'from' => isset( $json['action_data']['url'] ) ? (string) $json['action_data']['url'] : '', 'to' => $changes['target_url'] );
		}
		if ( isset( $changes['status_code'] ) ) {
			$would['status_code'] = array( 'from' => (int) $json['action_code'], 'to' => $changes['status_code'] );
		}
		if ( null !== $enable ) {
			$would['enabled'] = array( 'from' => $is_enabled, 'to' => $enable );
		}

		$needs_confirm = $will_be_on && ( ! empty( $changes ) || ( true === $enable && ! $is_enabled ) ) && ! empty( $details['regex'] ) && ! self::regex_is_single_path( $details['url'] );
		if ( self::flag( $args, 'dry_run' ) ) {
			if ( ! empty( $changes ) ) {
				self::check_with_sanitizer( $details );
			}
			return Envelope::success(
				sprintf( 'Dry run: redirect %d was not changed.', $id ) . ( $needs_confirm ? ' Its regex source can match more than one address, so this change needs confirm: true.' : '' ),
				array( 'id' => $id, 'dry_run' => true, 'would_change' => $would, 'confirm_required' => $needs_confirm, 'message' => 'Dry run: nothing was changed.' )
			);
		}
		if ( $needs_confirm ) {
			self::require_regex_confirm( $details['url'], $args );
		}

		if ( ! empty( $changes ) ) {
			$result = $item->update( $details );
			if ( is_wp_error( $result ) ) {
				throw new \Exception( 'Failed to update redirect: ' . esc_html( $result->get_error_message() ) );
			}
		}
		if ( null !== $enable && $enable !== $is_enabled ) {
			if ( $enable ) {
				$item->enable();
			} else {
				$item->disable();
			}
		}

		$undo = Undo_Store::store( array(
			'op'           => 'redirection_update_redirect',
			'summary'      => sprintf( 'Restore redirect %d as it was', $id ),
			'target'       => array( 'redirect_id' => $id ),
			'pre_op_state' => array(
				'prior_row'           => $before,
				'written_fingerprint' => self::fingerprint( $id ),
			),
		) );
		return Envelope::success(
			sprintf( 'Redirect %d updated.', $id ),
			array( 'id' => $id, 'updated' => array_keys( $would ), 'changes' => $would, 'message' => 'Redirect updated.' ),
			$undo
		);
	}

	/** Columns that define a redirect (hit counters are left out). */
	const ROW_FIELDS = array( 'url', 'match_url', 'match_data', 'regex', 'position', 'group_id', 'status', 'action_type', 'action_code', 'action_data', 'match_type', 'title' );

	/** A redirect's stored definition, or null when it does not exist. */
	private static function read_row( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', self::ROW_FIELDS ) . " FROM {$wpdb->prefix}redirection_items WHERE id = %d", (int) $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/** Fingerprint of a redirect's definition; '' when it does not exist. */
	public static function fingerprint( $id ) {
		$row = self::read_row( $id );
		if ( ! $row ) {
			return '';
		}
		foreach ( $row as $k => $v ) {
			$row[ $k ] = null === $v ? '' : (string) $v;
		}
		return md5( (string) wp_json_encode( $row ) );
	}

	/**
	 * Undo of a create or update. Refuses with edited_since_write when the
	 * redirect changed after the tracked write, unless $force.
	 */
	public static function undo( array $snapshot, $force = false ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'manage_options capability required to undo this operation.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Redirection is no longer active, so this change cannot be undone.' );
		}
		$op     = (string) ( $snapshot['op'] ?? '' );
		$id     = (int) ( $snapshot['target']['redirect_id'] ?? 0 );
		$pre    = (array) ( $snapshot['pre_op_state'] ?? array() );
		$target = array( 'redirect_id' => $id );
		if ( $id <= 0 ) {
			throw new \Exception( 'Undo snapshot missing redirect_id.' );
		}
		$now = self::fingerprint( $id );

		if ( 'redirection_create_redirect' === $op ) {
			if ( '' === $now ) {
				return Envelope::success(
					sprintf( 'No-op: redirect %d was already removed.', $id ),
					array( 'undone' => true, 'op' => $op, 'target' => $target, 'restored' => false, 'reason' => 'row_already_gone' )
				);
			}
			$written = (string) ( $pre['created_fingerprint'] ?? '' );
			if ( ! $force && '' !== $written && $now !== $written ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: redirect %d was edited after it was created, and undo would delete it with those edits. The undo token stays valid: undo again with force: true to delete it anyway.', $id ) );
			}
			$item = \Red_Item::get_by_id( $id );
			if ( $item ) {
				$item->delete();
			}
			return Envelope::success(
				sprintf( 'Deleted redirect %d.', $id ),
				array( 'undone' => true, 'op' => $op, 'target' => $target, 'restored' => true )
			);
		}

		if ( 'redirection_update_redirect' === $op ) {
			$prior = isset( $pre['prior_row'] ) && is_array( $pre['prior_row'] ) ? array_intersect_key( $pre['prior_row'], array_flip( self::ROW_FIELDS ) ) : array();
			if ( count( $prior ) !== count( self::ROW_FIELDS ) ) {
				throw new \Exception( 'Undo snapshot has no prior redirect to restore.' );
			}
			if ( '' === $now ) {
				throw new \Exception( sprintf( 'Redirect %d no longer exists, so there is nothing to restore.', $id ) );
			}
			$written = (string) ( $pre['written_fingerprint'] ?? '' );
			if ( ! $force && '' !== $written && $now !== $written ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: redirect %d was edited after this change, and undo would remove those edits. The undo token stays valid: undo again with force: true to restore the earlier version anyway.', $id ) );
			}
			global $wpdb;
			$current   = self::read_row( $id );
			$old_group = (int) ( $current['group_id'] ?? 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->update( $wpdb->prefix . 'redirection_items', $prior, array( 'id' => $id ) );
			if ( false === $ok ) {
				throw new \Exception( sprintf( 'Redirect %d could not be restored.', $id ) );
			}
			if ( class_exists( '\Red_Module' ) && method_exists( '\Red_Module', 'flush' ) ) {
				\Red_Module::flush( (int) $prior['group_id'] );
				if ( $old_group !== (int) $prior['group_id'] ) {
					\Red_Module::flush( $old_group );
				}
			}
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Redirection
			do_action( 'redirection_redirect_updated', $id, \Red_Item::get_by_id( $id ) );
			return Envelope::success(
				sprintf( 'Restored redirect %d.', $id ),
				array( 'undone' => true, 'op' => $op, 'target' => $target, 'restored' => true )
			);
		}

		throw new \Exception( 'Unsupported Redirection undo operation.' );
	}

	/** Status codes a redirect may use. */
	const STATUS_CODES = array( 301, 302, 307 );

	/** A positive whole number given as an integer or a string of digits; anything else is refused. */
	private static function positive_int_arg( $value, $name ) {
		if ( is_int( $value ) && $value > 0 ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^\s*[1-9][0-9]{0,9}\s*$/', $value ) ) {
			return (int) $value;
		}
		throw new \Exception( sprintf( '%s must be a positive whole number.', esc_html( $name ) ) );
	}

	/** A status code from STATUS_CODES; anything else is refused. */
	private static function status_code_arg( $value ) {
		$code = ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^\s*\d{3}\s*$/', $value ) ) ) ? (int) $value : 0;
		if ( ! in_array( $code, self::STATUS_CODES, true ) ) {
			throw new \Exception( 'status_code must be 301, 302 or 307.' );
		}
		return $code;
	}

	/** A boolean argument, read the way FILTER_VALIDATE_BOOLEAN reads it. */
	private static function flag( array $args, $key ) {
		return isset( $args[ $key ] ) && filter_var( $args[ $key ], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Whether a regex source can match only one path: anchored at both ends with nothing but
	 * literal characters (escaped ones included) in between. Anything else can match many
	 * addresses at once.
	 */
	public static function regex_is_single_path( $source ) {
		$p = rawurldecode( (string) $source );
		if ( '^' !== substr( $p, 0, 1 ) || '$' !== substr( $p, -1 ) || '\\$' === substr( $p, -2 ) ) {
			return false;
		}
		$body = substr( $p, 1, -1 );
		// Escaped punctuation is literal; an escaped letter or digit (\d, \w, \s, \1) is a class or reference.
		$body = (string) preg_replace( '/\\\\[^A-Za-z0-9]/', 'x', $body );
		return '' !== $body && 0 === preg_match( '/[\\\\.^$|?*+()\[\]{}]/', $body );
	}

	/** Refuse a regex source that can match more than one path unless the caller confirmed it. */
	private static function require_regex_confirm( $source, array $args ) {
		if ( self::regex_is_single_path( $source ) ) {
			return;
		}
		if ( array_key_exists( 'confirm', $args ) && true === $args['confirm'] ) {
			return;
		}
		throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'confirm_required', 'This regex source can match more than one address, so every page whose address fits it would be redirected. Show the user the pattern and call again with confirm: true once they agree, or use a plain source for one page. Nothing was changed.' );
	}

	/** Run Redirection's own validation on a redirect without saving it. */
	private static function check_with_sanitizer( array $data ) {
		if ( ! class_exists( '\Red_Item_Sanitize' ) ) {
			return;
		}
		$checked = ( new \Red_Item_Sanitize() )->get( $data );
		if ( is_wp_error( $checked ) ) {
			throw new \Exception( 'Redirection would refuse this redirect: ' . esc_html( $checked->get_error_message() ) );
		}
	}

	/** The first enabled group, preferring the WordPress module; null when there is none. */
	private static function default_group() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( "SELECT id, name FROM {$wpdb->prefix}redirection_groups WHERE status = 'enabled' ORDER BY ( module_id = 1 ) DESC, position, id LIMIT 1", ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/** Longest regex source accepted. */
	const MAX_REGEX_LENGTH = 250;

	/** Backtracking steps one test match may use in the slow-pattern check. */
	const REGEX_STEP_BUDGET = 100000;

	/** Seconds one test match may take in the slow-pattern check. */
	const REGEX_TIME_BUDGET = 0.005;

	/**
	 * Refuse a regex source that is too long, does not compile, or takes very
	 * long to match some addresses. Every page request is matched against it.
	 */
	public static function validate_regex_source( $source ) {
		$pattern = rawurldecode( self::as_stored_source( $source, true ) );
		if ( strlen( $pattern ) > self::MAX_REGEX_LENGTH ) {
			throw new \Exception( sprintf( 'Refused: regex sources are limited to %d characters.', self::MAX_REGEX_LENGTH ) );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern is refused below
		if ( false === @preg_match( '@' . str_replace( '@', '\\@', $pattern ) . '@i', '' ) ) {
			throw new \Exception( 'source_url is not a valid regular expression.' );
		}
		if ( self::is_slow_regex( $pattern ) ) {
			throw new \Exception( 'Refused: this regex can take very long to match some addresses (for example a repeated group whose parts overlap, such as (a+)+ or (a|a)*), and every page request is matched against it. Rewrite it more specifically.' );
		}
	}

	/**
	 * Whether the pattern runs out of its step or time budget on any test
	 * subject. Subjects are long runs of the pattern's own literal text and of
	 * common characters, ending in a character that forces a failed match.
	 */
	private static function is_slow_regex( $pattern ) {
		$compiled = '@' . str_replace( '@', '\\@', $pattern ) . '@i';
		$old_bt   = ini_get( 'pcre.backtrack_limit' );
		$old_rc   = ini_get( 'pcre.recursion_limit' );
		ini_set( 'pcre.backtrack_limit', (string) self::REGEX_STEP_BUDGET ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		ini_set( 'pcre.recursion_limit', '20000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$slow = false;
		try {
			foreach ( self::slow_regex_subjects( $pattern ) as $subject ) {
				for ( $try = 0; $try < 2; $try++ ) {
					$start = microtime( true );
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed match is the signal
					$result = @preg_match( $compiled, $subject );
					if ( false === $result ) {
						$slow = true;
						break 2;
					}
					if ( microtime( true ) - $start <= self::REGEX_TIME_BUDGET ) {
						continue 2;
					}
				}
				// Over the time budget twice in a row.
				$slow = true;
				break;
			}
		} finally {
			if ( false !== $old_bt ) {
				ini_set( 'pcre.backtrack_limit', $old_bt ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			}
			if ( false !== $old_rc ) {
				ini_set( 'pcre.recursion_limit', $old_rc ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			}
		}
		return $slow;
	}

	/** Test subjects for is_slow_regex(). */
	private static function slow_regex_subjects( $pattern ) {
		$prefix = '';
		if ( preg_match( '#^\^?((?:[A-Za-z0-9/_~-]|\\\\[./-])*)#', $pattern, $m ) ) {
			$prefix = str_replace( '\\', '', $m[1] );
		}
		$plain = (string) preg_replace( '/\\\\[dDwWsSbBhHvV]/', ' ', $pattern );
		$plain = (string) preg_replace( '/\\\\(.)/s', '$1', $plain );
		preg_match_all( '#[A-Za-z0-9_,./-]+#', $plain, $mm );
		$words = array();
		foreach ( $mm[0] as $word ) {
			$words[] = $word;
			foreach ( str_split( $word ) as $char ) {
				$words[] = $char;
			}
		}
		$words = array_merge( $words, array( 'a', '1', 'ab', 'a-', 'a/', 'a.', ',', 'foo', ' ', '-' ) );
		$words = array_slice( array_values( array_unique( $words ) ), 0, 40 );
		$subjects = array();
		foreach ( $words as $word ) {
			foreach ( array( 16, 30, 48 ) as $length ) {
				$run = str_repeat( $word, (int) max( 2, ceil( $length / strlen( $word ) ) ) );
				foreach ( array_unique( array( '', '/', $prefix ) ) as $lead ) {
					$subjects[] = $lead . $run . '!';
				}
				$subjects[] = '/' . $run;
			}
		}
		// The engine gives up at once when a character the pattern needs is missing, so
		// also end failing runs with the pattern's own literal characters.
		$tails = array();
		foreach ( $mm[0] as $word ) {
			$tails[] = $word;
			foreach ( str_split( $word ) as $char ) {
				$tails[] = $char;
			}
		}
		$tails = array_slice( array_values( array_unique( $tails ) ), 0, 12 );
		foreach ( array_slice( $words, 0, 20 ) as $word ) {
			$run = str_repeat( $word, (int) max( 2, ceil( 30 / strlen( $word ) ) ) );
			foreach ( $tails as $tail ) {
				foreach ( array_unique( array( '/', $prefix ) ) as $lead ) {
					$subjects[] = $lead . $run . '!' . $tail;
				}
			}
		}
		return array_values( array_unique( $subjects ) );
	}

	/** Paths below each WordPress base path whose redirect would lock people out or break WordPress itself. */
	const SYSTEM_PATHS = array( 'wp-login.php', 'wp-admin', 'wp-json', 'xmlrpc.php', 'wp-cron.php', 'index.php' );

	/** Requests (relative to each base path) a regex source is tested against. */
	const REGEX_PROBES = array(
		'', 'index.php', '?p=1',
		'wp-admin', 'wp-admin/', 'wp-admin/index.php', 'wp-admin/x.php', 'wp-admin/plugins.php', 'wp-admin/tools.php',
		'wp-admin/options-general.php', 'wp-admin/admin-ajax.php', 'wp-admin/post.php?post=1&action=edit', 'wp-admin/admin.php?page=x',
		'wp-login.php', 'wp-login.php?x=1', 'wp-login.php?action=lostpassword', 'wp-login.php?action=logout',
		'wp-login.php?action=rp&key=x&login=y', 'wp-login.php?action=resetpass', 'wp-login.php?action=register',
		'wp-login.php?interim-login=1', 'wp-login.php?loggedout=true', 'wp-login.php?checkemail=confirm',
		'wp-login.php?redirect_to=%2Fwp-admin%2F&reauth=1', 'wp-login.php?redirect_to=/wp-admin/&reauth=1',
		'xmlrpc.php', 'wp-json', 'wp-json/', 'wp-json/wp/v2/posts', '?rest_route=/', '?rest_route=/wp/v2/', '?rest_route=/wp/v2/posts',
		'wp-cron.php', 'wp-cron.php?doing_wp_cron=1',
		'wp-admin/users.php', 'wp-admin/user-new.php', 'wp-admin/profile.php', 'wp-admin/edit.php', 'wp-admin/post-new.php', 'wp-admin/upload.php',
		'wp-admin/themes.php', 'wp-admin/customize.php', 'wp-admin/site-editor.php', 'wp-admin/update-core.php', 'wp-admin/plugin-install.php',
		'wp-admin/options.php', 'wp-admin/options-permalink.php', 'wp-admin/site-health.php', 'wp-admin/admin-post.php', 'wp-admin/async-upload.php',
		'wp-admin/network/', 'wp-admin/install.php', 'wp-admin/upgrade.php', 'wp-admin/load-scripts.php', 'wp-admin/load-styles.php',
		'wp-login.php?action=login', 'wp-login.php?action=postpass', 'wp-login.php?action=retrievepassword', 'wp-login.php?action=confirm_admin_email',
		'wp-login.php?action=confirmaction', 'wp-login.php?action=entered_recovery_mode', 'wp-login.php?wp_lang=en_US',
		'wp-json/wp/v2/users/me', 'wp-json/wp/v2/pages', 'wp-json/wp/v2/media', 'wp-json/wp/v2/settings', 'wp-json/batch/v1', 'wp-json/wp-abilities/v1/abilities',
		'wp-json/royal-mcp/v1/mcp', 'wp-json/royal-mcp/v1/oauth/token', 'wp-json/wc/v3/orders', 'wp-json/wc/store/v1/cart', 'wp-json/oembed/1.0/embed',
		'mcp', 'authorize', 'token', 'register', 'wp-signup.php', 'wp-activate.php', 'wp-comments-post.php', 'wp-trackback.php',
	);

	/** The paths WordPress answers under: the root, the site address path and the WordPress address path. */
	private static function base_paths() {
		$bases = array( '/' );
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
			$path    = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
			$bases[] = '' === $path ? '/' : '/' . strtolower( $path ) . '/';
		}
		return array_values( array_unique( $bases ) );
	}

	/** Every probe under every base path, plus trailing-slash, query-string, no-leading-slash and upper-case variants. */
	private static function regex_probes() {
		$relative = array_merge( self::REGEX_PROBES, self::connection_probes() );
		$host     = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		foreach ( array( admin_url( '/' ), 'http://' . $host . '/wp-admin/', 'https://' . $host . '/wp-admin/' ) as $back ) {
			$relative[] = 'wp-login.php?redirect_to=' . $back . '&reauth=1';
			$relative[] = 'wp-login.php?redirect_to=' . rawurlencode( $back ) . '&reauth=1';
		}
		$out = array();
		foreach ( self::base_paths() as $base ) {
			foreach ( $relative as $rel ) {
				$probe = $base . $rel;
				$out[] = $probe;
				$out[] = strtoupper( $probe );
				if ( false === strpos( $probe, '?' ) ) {
					$out[] = rtrim( $probe, '/' ) . '/';
					$out[] = $probe . '?a=1';
					$out[] = ltrim( $probe, '/' );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Addresses AI apps use to sign in to this site and reach its tools, relative to each base path. */
	private static function connection_paths() {
		$paths = array( 'mcp', 'mcp/server-card', 'authorize', 'token', 'register', 'revoke' );
		if ( class_exists( '\Royal_MCP_Plugin' ) && method_exists( '\Royal_MCP_Plugin', 'get_oauth_rewrite_paths' ) ) {
			$paths = array_merge( $paths, array_values( (array) \Royal_MCP_Plugin::get_oauth_rewrite_paths() ) );
			if ( method_exists( '\Royal_MCP_Plugin', 'namespace_authorize_slug' ) ) {
				$paths[] = \Royal_MCP_Plugin::namespace_authorize_slug();
			}
		}
		if ( method_exists( '\Royal_MCP\OAuth\Server', 'mcp_resource_paths' ) ) {
			$paths = array_merge( $paths, \Royal_MCP\OAuth\Server::mcp_resource_paths() );
		}
		$out = array();
		foreach ( $paths as $path ) {
			$path = is_scalar( $path ) ? strtolower( trim( trim( (string) $path ), '/' ) ) : '';
			if ( '' !== $path ) {
				$out[ $path ] = $path;
			}
		}
		return array_values( $out );
	}

	/** The REST API's path as this site has it, lower-case and without slashes around it. */
	private static function rest_prefix() {
		return strtolower( trim( (string) rest_get_url_prefix(), '/' ) );
	}

	/** Requests of the REST API and of AI apps a regex source is tested against, next to REGEX_PROBES. */
	private static function connection_probes() {
		$out  = self::connection_paths();
		$rest = self::rest_prefix();
		if ( '' !== $rest && 'wp-json' !== $rest ) {
			foreach ( self::REGEX_PROBES as $probe ) {
				if ( 0 === strpos( $probe, 'wp-json' ) ) {
					$out[] = $rest . substr( $probe, 7 );
				}
			}
		}
		foreach ( array( 'oauth-protected-resource', 'oauth-authorization-server', 'openid-configuration' ) as $document ) {
			$out[] = '.well-known/' . $document;
			$out[] = '.well-known/' . $document . '/mcp';
			$out[] = '.well-known/' . $document . '/' . ( '' === $rest ? 'wp-json' : $rest ) . '/royal-mcp/v1/mcp';
		}
		$out[] = '.well-known/acme-challenge/k3J-x9_Qe';
		$out[] = 'authorize?response_type=code&client_id=x&redirect_uri=https%3A%2F%2Fexample.com%2F&code_challenge=x&code_challenge_method=S256&state=x';
		return $out;
	}

	/**
	 * The REST API or AI app address a regex source is written for, '' when it names none. This
	 * finds patterns for one address below /.well-known/ or the REST API, or for a sign-in address
	 * with a query string, which no fixed list of test requests can hold. Text in a negative
	 * lookahead is left out: it says what the pattern does not match.
	 */
	private static function regex_names_connection_path( $decoded ) {
		$mark = chr( 1 );
		$text = (string) preg_replace( '/\(\?!(?:\\\\.|[^()\\\\])*\)/', '', (string) $decoded );
		$text = self::pattern_text( str_replace( array( '\\?', '[?]' ), $mark, $text ) );
		if ( 1 === preg_match( '#\.[^a-z0-9/]{0,3}well[^a-z0-9/]{0,3}known(?![a-z0-9-])#', $text ) ) {
			return '/.well-known/';
		}
		if ( 1 === preg_match( '/(?<![a-z])rest[_.]route/', $text ) ) {
			return '?rest_route=';
		}
		$text  = str_replace( array( '(?:', '(', ')', '^', '?' ), '', $text );
		$rest  = self::rest_prefix();
		$names = '' === $rest ? array() : array( $rest => '(?![a-z0-9_-])' );
		foreach ( self::connection_paths() as $path ) {
			$names[ $path ] = isset( $names[ $path ] ) ? $names[ $path ] : '/*' . $mark;
		}
		foreach ( self::base_paths() as $base ) {
			$lead = '/' === $base ? '' : '(?:' . preg_quote( trim( $base, '/' ), '#' ) . '/+)';
			foreach ( $names as $name => $after ) {
				// At the start of the pattern, of a later alternative, or as an alternative for the first part of the path.
				if ( 1 === preg_match( '#(?:^/*' . $lead . '|\|/+' . $lead . '|^/*' . $lead . '[^/|]*(?:\|[^/|]*)*\|)' . preg_quote( (string) $name, '#' ) . $after . '#', $text ) ) {
					return $base . $name;
				}
			}
		}
		return '';
	}

	/**
	 * Regex text as it reads once escapes, single-character classes ([w], [-],
	 * [Pp]) and case are taken out, so the name check sees the path it matches.
	 */
	private static function pattern_text( $decoded ) {
		$text = (string) preg_replace_callback(
			'/\\\\x\{?([0-9a-fA-F]{2})\}?/',
			function ( $m ) {
				return chr( hexdec( $m[1] ) );
			},
			(string) $decoded
		);
		$text = (string) preg_replace_callback(
			'/\[(?!\^)((?:\\\\.|[^\]\\\\])+)\]/',
			function ( $m ) {
				$chars = array_unique( str_split( strtolower( str_replace( '\\', '', $m[1] ) ) ) );
				return 1 === count( $chars ) ? reset( $chars ) : $m[0];
			},
			$text
		);
		return strtolower( str_replace( '\\', '', $text ) );
	}

	/**
	 * A source as plain text with its encoded letters kept: /caf%C3%A9/ stays that address.
	 * Encoded control characters and angle brackets are dropped like plain ones, and the scheme
	 * and host of a full URL are put in lower case.
	 *
	 * @param string $raw Source from the call.
	 */
	public static function source_text( $raw ) {
		$mark = "\u{E000}";
		$text = str_replace( $mark, '', (string) $raw );
		do {
			$before = $text;
			$text   = (string) preg_replace( '/%(?:25)*(?:[01][0-9a-f]|7f|3c|3e)/i', '', $before );
		} while ( $text !== $before );
		$text = str_replace( $mark, '%', sanitize_text_field( str_replace( '%', $mark, $text ) ) );
		return (string) preg_replace_callback(
			'#^https?://[^/?\#]*#i',
			static function ( $m ) {
				return strtolower( $m[0] );
			},
			$text
		);
	}

	/**
	 * A source as Redirection keeps it. Redirection drops invisible and control
	 * characters when it saves a redirect, so they are dropped here first and
	 * every check reads the value that will be matched against requests.
	 *
	 * @param mixed $source   Source path, URL or pattern.
	 * @param bool  $is_regex Whether the source is a regular expression.
	 * @return string '' when nothing usable is left.
	 */
	public static function as_stored_source( $source, $is_regex ) {
		if ( ! is_string( $source ) ) {
			return '';
		}
		$strip = static function ( $text ) {
			$out = preg_replace( '/[^\PC\s]/u', '', (string) $text );
			return is_string( $out ) ? $out : '';
		};
		$clean = $strip( $source );
		if ( '' === trim( $clean ) ) {
			return '';
		}
		if ( ! class_exists( '\Red_Item_Sanitize' ) || ! method_exists( '\Red_Item_Sanitize', 'sanitize_url' ) ) {
			return $clean;
		}
		// Redirection also decodes the source, which can uncover more to drop or decode.
		// Repeat until saving would change nothing, so the checked value is the kept value.
		$sanitizer = new \Red_Item_Sanitize();
		for ( $round = 0; $round < 6; $round++ ) {
			$next = $strip( (string) $sanitizer->sanitize_url( $clean, (bool) $is_regex ) );
			if ( $next === $clean ) {
				return $clean;
			}
			$clean = $next;
		}
		return '';
	}

	/**
	 * Whether a redirect target points at another site: a full address whose host is not
	 * this site's (with or without www.). A path on this site is not external.
	 */
	public static function target_is_external( $target ) {
		$t = str_replace( chr( 92 ), '/', trim( (string) $target ) );
		if ( 0 === strpos( $t, '//' ) ) {
			$t = 'https:' . $t;
		}
		if ( 0 === strpos( $t, '/' ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( $t, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return true;
		}
		$home = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return ! ( $host === $home || 'www.' . $host === $home || 'www.' . $home === $host );
	}

	/** Refuse a target on another site unless allow_external_destination is a real true. */
	private static function refuse_external_target( $target, array $args ) {
		// A target built from a regex capture ($1, ${1}) decides its host at request time ("/$1" can become "//evil.example"),
		// so it counts as another site unless it starts with a fixed path segment on this site.
		$fixed    = is_string( $target ) && strlen( $target ) > 1 && '/' === $target[0] && ! in_array( $target[1], [ '/', chr( 92 ), '$' ], true ) && ! ctype_space( $target[1] );
		$captured = is_string( $target ) && 1 === preg_match( '/\$\{?\d/', $target ) && ! $fixed;
		if ( true !== ( $args['allow_external_destination'] ?? false ) && ( $captured || self::target_is_external( $target ) ) ) {
			throw new \Exception( 'Refused: target_url is on another site. Pass allow_external_destination: true only if the site owner asked to send visitors there. Nothing was changed.' );
		}
	}

	/**
	 * Refuse a redirect source that matches a protected path, unless the call
	 * passes allow_protected_source: true and confirm_protected_source: true. Protected paths sit under the root
	 * and under the site and WordPress address paths. Plain sources are
	 * compared after decoding, lower-casing and dropping the host, query and
	 * duplicate slashes; one that carries a rest_route query is refused at any path.
	 * Protected are the WordPress system paths, the REST API at its configured
	 * prefix, /.well-known/ and the addresses AI apps connect through. Regex sources
	 * are refused when their text names one of these or when they match any probe request.
	 */
	public static function refuse_protected_source( $source, $is_regex, array $args ) {
		// Both switches, as real booleans, lift the guard; either one alone does not.
		if ( true === ( $args['allow_protected_source'] ?? false ) && true === ( $args['confirm_protected_source'] ?? false ) ) {
			return;
		}
		$hit        = '';
		$connection = false;
		$source     = self::as_stored_source( $source, (bool) $is_regex );
		if ( $is_regex ) {
			$decoded = rawurldecode( (string) $source );
			$named   = self::regex_names_connection_path( $decoded );
			if ( preg_match( '/wp[^a-z0-9]{0,6}(admin|login|json|cron)|xmlrpc/', self::pattern_text( $decoded ), $m ) ) {
				$hit = 'a WordPress system path (' . $m[0] . ')';
			} elseif ( '' !== $named ) {
				$hit        = $named;
				$connection = true;
			} else {
				$pattern = '@' . str_replace( '@', '\\@', $decoded ) . '@i';
				foreach ( self::regex_probes() as $path ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern is refused below
					$matched = @preg_match( $pattern, $path );
					if ( false === $matched ) {
						throw new \Exception( 'source_url is not a valid regular expression.' );
					}
					if ( 1 === $matched ) {
						$hit = $path;
						break;
					}
				}
			}
		} else {
			$path = strtolower( rawurldecode( rawurldecode( (string) $source ) ) );
			// WordPress answers a REST request at any path that carries rest_route; PHP reads a dot, a space or "[" in the name as "_".
			if ( 1 === preg_match( '/[?&][\s+]*rest[_.\s+\[]route(?=[=&\[]|$)/', $path ) ) {
				$hit        = '?rest_route=';
				$connection = true;
			}
			// Redirection ends the path at an escaped question mark as well as a plain one.
			$escaped = strpos( $path, '\\?' );
			if ( false !== $escaped ) {
				$path = substr( $path, 0, $escaped );
			}
			$own_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			if ( 1 === preg_match( '#^//(?:www\.)?' . preg_quote( (string) preg_replace( '/^www\./', '', $own_host ), '#' ) . '(?::\d+)?(?=[/?\#]|$)#', $path ) ) {
				$path = 'https:' . $path;
			}
			// Only a source with a scheme, or "//" and this site's host, is a full URL; any other "//x" is a path.
			if ( preg_match( '#^[a-z][a-z0-9+.-]*://#', $path ) ) {
				$parsed = wp_parse_url( $path );
				$path   = isset( $parsed['path'] ) ? (string) $parsed['path'] : '/';
			} else {
				$path = (string) strtok( $path, '?#' );
			}
			$path = '/' . ltrim( (string) preg_replace( '#/+#', '/', $path ), '/' );
			$path = rtrim( $path, '/' );
			$path = '' === $path ? '/' : $path;
			foreach ( $connection ? array() : self::base_paths() as $base ) {
				$home = rtrim( $base, '/' );
				$home = '' === $home ? '/' : $home;
				if ( $path === $home ) {
					$hit = $home;
					break;
				}
				foreach ( self::SYSTEM_PATHS as $system ) {
					$protected = $base . $system;
					if ( $path === $protected || 0 === strpos( $path, $protected . '/' ) ) {
						$hit = $protected;
						break 2;
					}
				}
				foreach ( array_filter( array( '.well-known', self::rest_prefix() ) ) as $folder ) {
					if ( $path === $base . $folder || 0 === strpos( $path, $base . $folder . '/' ) ) {
						$hit        = $base . $folder;
						$connection = true;
						break 2;
					}
				}
				foreach ( self::connection_paths() as $exact ) {
					if ( $path === $base . $exact ) {
						$hit        = $path;
						$connection = true;
						break 2;
					}
				}
			}
		}
		if ( $connection ) {
			throw new \Exception( sprintf( 'Refused: this source matches %s, which the REST API of WordPress or the connection of AI apps uses, and a redirect there can break it. Pass allow_protected_source: true and confirm_protected_source: true only if the site owner asked for exactly this.', $hit ) );
		}
		if ( '' !== $hit ) {
			throw new \Exception( sprintf( 'Refused: this source matches %s, and redirecting it can lock everyone out of the site. Pass allow_protected_source: true and confirm_protected_source: true only if the site owner asked for exactly this.', $hit ) );
		}
	}

	private static function list_groups() {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_groups';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from $wpdb->prefix; no caller values in this query
		$rows  = $wpdb->get_results( "SELECT id, name, tracking, status, position, module_id FROM {$table} ORDER BY position, id", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_map( function ( $r ) {
			return array(
				'id'        => (int) $r['id'],
				'name'      => (string) $r['name'],
				'tracking'  => ! empty( $r['tracking'] ),
				'enabled'   => 'enabled' === $r['status'],
				'position'  => (int) $r['position'],
				'module_id' => (int) $r['module_id'],
			);
		}, $rows );
	}
}
