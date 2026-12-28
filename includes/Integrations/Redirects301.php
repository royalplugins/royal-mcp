<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Secret_Scrubber;
use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Undo_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- 301 Redirects keeps its data in its own table; the table name is built from $wpdb->prefix.

/**
 * 301 Redirects (WebFactory) MCP integration.
 *
 * The plugin compares the whole requested address, query string included, with each stored source.
 * It decodes the stored source and target once more when it serves them, so every check here reads
 * the decoded form.
 */
class Redirects301 {

	/** Columns that define a redirect (the hit counter is left out). */
	const ROW_FIELDS = array( 'url_from', 'url_to', 'status', 'type' );

	/** Longest source or target the table holds. */
	const MAX_LENGTH = 1024;

	public static function is_available() {
		return class_exists( '\EPS_Redirects' );
	}

	public static function get_tools() {
		$guards = array(
			'allow_external_destination' => array( 'type' => 'boolean', 'description' => 'Allow a target on another site (a full URL with another host). Default false.' ),
			'allow_protected_source'     => array( 'type' => 'boolean', 'description' => 'Allow a source that is the home page, wp-login.php, wp-admin, the REST API, xmlrpc.php, wp-cron.php or an address AI apps connect through. Redirecting those can lock everyone out of the site. Only counts together with confirm_protected_source: true. Default false.' ),
			'confirm_protected_source'   => array( 'type' => 'boolean', 'description' => 'Second switch for allow_protected_source; both must be true. Default false.' ),
		);
		return array(
			array(
				'name'        => 'eps301_list_redirects',
				'description' => 'List redirects from the 301 Redirects plugin (WebFactory), newest first: id, source_url, target_url, status_code, enabled and hits. Filter by a part of the source or target. Requires manage_options.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit'  => array( 'type' => 'integer', 'description' => 'Max redirects to return (default 50, max 200)' ),
						'offset' => array( 'type' => 'integer', 'description' => 'Redirects to skip, for the next page. Default 0.' ),
						'search' => array( 'type' => 'string', 'description' => 'Case-insensitive text to find in the source or target' ),
					),
				),
			),
			array(
				'name'        => 'eps301_create_redirect',
				'description' => 'Create a redirect in the 301 Redirects plugin (WebFactory). source_url is one exact address on this site: no wildcards or patterns, and an address with a query string only matches with that same query string, which the plugin then adds to the target in lower case (so the target cannot have one of its own). Refused when the source already has a redirect, when visitors would loop, or when the plugin would send visitors to another address than target_url. Returns an undo token (undo deletes the redirect). Pass dry_run: true to check it without creating it. Requires manage_options.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'source_url'  => array( 'type' => 'string', 'description' => 'Old path on this site (e.g. /old-page/) or its full URL' ),
						'target_url'  => array( 'type' => 'string', 'description' => 'Destination path or full URL. The exact address of a post or page on this site follows that post if its address changes.' ),
						'status_code' => array( 'type' => 'integer', 'enum' => array( 301, 302, 307 ), 'description' => '301 permanent (default), 302 temporary, 307 temporary keeping the request method' ),
					) + $guards + array(
						'dry_run' => array( 'type' => 'boolean', 'description' => 'Check the redirect and report what would be created, without creating it. Default false.' ),
					),
					'required'   => array( 'source_url', 'target_url' ),
				),
			),
			array(
				'name'        => 'eps301_update_redirect',
				'description' => 'Change the target, status code or on/off state of a redirect in the 301 Redirects plugin (WebFactory). Pass only what changes. The plugin forgets the status code of a redirect that is turned off, so turning it on again uses status_code, or 301. Returns an undo token (undo restores the redirect as it was). Pass dry_run: true to see the change without making it. Requires manage_options.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer', 'description' => 'Redirect ID from eps301_list_redirects' ),
						'target_url'  => array( 'type' => 'string', 'description' => 'New destination path or full URL' ),
						'status_code' => array( 'type' => 'integer', 'enum' => array( 301, 302, 307 ) ),
						'enabled'     => array( 'type' => 'boolean', 'description' => 'Turn the redirect on (true) or off (false)' ),
					) + $guards + array(
						'dry_run' => array( 'type' => 'boolean', 'description' => 'Report what would change, without changing it. Default false.' ),
					),
					'required'   => array( 'id' ),
				),
			),
			array(
				'name'        => 'eps301_list_404s',
				'description' => 'List the addresses visitors asked for that do not exist, from the 404 log of the 301 Redirects plugin (WebFactory), most requested first. The plugin keeps the latest requests only (50 unless the site changes it). Values in query strings and browser details are left out, and parts of an address that look like an email address, a phone number or a key show as (hidden). redirect_id names a redirect that already covers the address. Requires manage_options.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array( 'type' => 'integer', 'description' => 'Max addresses to return (default 50, max 200)' ),
					),
				),
			),
		);
	}

	public static function execute_tool( $name, $args ) {
		if ( ! self::allowed() ) {
			throw new \Exception( 'You do not have permission to use 301 Redirects tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( '301 Redirects plugin is not active' );
		}
		$args = is_array( $args ) ? $args : array();
		if ( 'eps301_list_404s' !== $name && ! self::has_table() ) {
			throw new \Exception( 'The table of 301 Redirects is missing. Turn the plugin off and on again to create it.' );
		}
		switch ( $name ) {
			case 'eps301_list_redirects':
				return self::list_redirects( $args );
			case 'eps301_create_redirect':
				return self::create_redirect( $args );
			case 'eps301_update_redirect':
				return self::update_redirect( $args );
			case 'eps301_list_404s':
				return self::list_404s( $args );
			default:
				throw new \Exception( 'Unknown 301 Redirects tool: ' . esc_html( $name ) );
		}
	}

	/** Administrators only, and only those the plugin itself lets in. */
	private static function allowed() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 301 Redirects' own filter for who may manage redirects
		return current_user_can( 'manage_options' ) && current_user_can( (string) apply_filters( 'eps_301_redirects_capability', 'manage_options' ) );
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'redirects';
	}

	private static function has_table() {
		global $wpdb;
		return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
	}

	/** The path the site itself lives under, without a slash at the end: '' or '/blog'. */
	private static function home_path() {
		return rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	}

	private static function list_redirects( array $args ) {
		global $wpdb;
		$table  = self::table();
		$limit  = isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( (int) $args['limit'], 200 ) ) : 50;
		$offset = isset( $args['offset'] ) && is_numeric( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$where  = "status <> '404'";
		$params = array();
		if ( isset( $args['search'] ) && is_string( $args['search'] ) && '' !== trim( $args['search'] ) ) {
			$like   = '%' . $wpdb->esc_like( ltrim( sanitize_text_field( $args['search'] ), '/' ) ) . '%';
			$where .= ' AND ( url_from LIKE %s OR url_to LIKE %s )';
			$params = array( $like, $like );
		}
		$count = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total = $wpdb->get_var( $params ? $wpdb->prepare( $count, $params ) : $count ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL; values bound by prepare()
		if ( null === $total ) {
			throw new \Exception( 'The table of 301 Redirects could not be read. Turn the plugin off and on again to create it.' );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed SQL; values bound by prepare()
		return array(
			'redirects' => array_map( array( __CLASS__, 'shape' ), (array) $rows ),
			'total'     => (int) $total,
		);
	}

	/** A stored row as the tools report it. */
	private static function shape( array $row ) {
		$post = is_numeric( $row['url_to'] ) || 'url' !== $row['type'] ? (int) $row['url_to'] : 0;
		$out  = array(
			'id'          => (int) $row['id'],
			'source_url'  => self::home_path() . '/' . ltrim( (string) $row['url_from'], '/' ),
			'target_url'  => $post ? (string) get_permalink( $post ) : (string) $row['url_to'],
			'status_code' => 'inactive' === $row['status'] ? null : (int) $row['status'],
			'enabled'     => 'inactive' !== $row['status'],
			'hits'        => (int) ( $row['count'] ?? 0 ),
		);
		if ( $post ) {
			$out['target_post_id'] = $post;
			if ( '' === $out['target_url'] ) {
				$out['note'] = 'The post this redirect points to no longer exists.';
			}
		}
		return $out;
	}

	/** Text as the plugin reads it when it serves a stored address. */
	private static function served( $stored ) {
		return trim( urldecode( html_entity_decode( trim( (string) $stored ) ) ) );
	}

	/** The request a stored source answers, as the plugin compares it: with the site's own path, lower-case, no slash at the end. */
	private static function match_key( $stored ) {
		return strtolower( rtrim( self::home_path() . '/' . self::served( $stored ), '/' ) );
	}

	/** The same key for an address a browser asks for. */
	private static function request_key( $url ) {
		$path = (string) preg_replace( '#^https?://[^/?\#]+#i', '', explode( '#', (string) $url, 2 )[0] );
		return strtolower( rtrim( trim( sanitize_text_field( urldecode( $path ) ) ), '/' ) );
	}

	/** A source argument as the plugin stores it: relative to the site address, decoded, without the slash in front. */
	private static function checked_source( $raw ) {
		$source = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $source ) {
			throw new \Exception( 'source_url must be a path on this site (for example /old-page/) or its full URL. Nothing was changed.' );
		}
		if ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)?//#i', $source ) ) {
			if ( Redirection::target_is_external( $source ) ) {
				throw new \Exception( 'source_url is on another site. A redirect can only start from an address on this site. Nothing was changed.' );
			}
			$source = (string) preg_replace( '#^(?:[a-z][a-z0-9+.-]*:)?//[^/?\#]*#i', '', $source );
			if ( '' !== self::home_path() && 1 !== preg_match( '#^' . preg_quote( self::home_path(), '#' ) . '(?=[/?]|$)#i', urldecode( $source ) ) ) {
				throw new \Exception( sprintf( 'source_url is outside this site, which lives under %s/. Nothing was changed.', esc_html( self::home_path() ) ) );
			}
		}
		$given  = trim( urldecode( $source ) );
		$source = sanitize_text_field( $given );
		$whole  = $source === $given;
		$home   = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$source = ltrim( $source, '/' );
		if ( '' !== $home && 1 === preg_match( '#^' . preg_quote( $home, '#' ) . '(?=[/?]|$)#i', $source ) ) {
			$source = ltrim( substr( $source, strlen( $home ) ), '/' );
		}
		$source = trim( $source );
		// What is checked is what the plugin will compare, so nothing may be left that it would still decode.
		if ( ! $whole || self::served( $source ) !== $source || preg_match( '/[\x00-\x1f\x7f]|[^\PC\s]/u', $source ) || false !== strpos( $source, chr( 92 ) ) ) {
			throw new \Exception( 'source_url holds characters that 301 Redirects would read as another address (encoded twice, HTML tags or entities, repeated spaces, backslashes or invisible characters). Nothing was changed.' );
		}
		if ( false !== strpbrk( $source, '#*' ) ) {
			throw new \Exception( 'source_url must be one exact address: 301 Redirects has no wildcards, and the part after # never reaches the site. Nothing was changed.' );
		}
		if ( strlen( $source ) > self::MAX_LENGTH ) {
			throw new \Exception( sprintf( 'source_url is longer than the %d characters 301 Redirects can store. Nothing was changed.', self::MAX_LENGTH ) );
		}
		return $source;
	}

	/**
	 * A destination is a path on this site that starts with one "/", or a full http(s) address that names
	 * its host. Anything else can be read by a browser as another site without naming it, so it is refused.
	 */
	private static function plain_target( $raw ) {
		$t     = is_string( $raw ) ? trim( $raw ) : '';
		$ok    = '' !== $t && false === strpos( $t, chr( 92 ) ) && ! preg_match( '/[\x00-\x20\x7f]/', $t )
			&& ( '/' === $t[0] ? '/' !== ( $t[1] ?? '' ) : preg_match( '#^https?://[^/?\#@]+(?:[/?\#]|$)#i', $t ) && '' !== (string) wp_parse_url( $t, PHP_URL_HOST ) );
		$clean = $ok ? esc_url_raw( $t ) : '';
		if ( '' === $clean ) {
			throw new \Exception( 'target_url must be a path on this site starting with one "/" (for example /new-page/) or a full address starting with https:// or http:// and naming its host. Nothing was changed.' );
		}
		return $clean;
	}

	/**
	 * A target argument. The plugin decodes the stored address and sends the result to browsers as it
	 * is, so an address that decoding would turn into another one is refused.
	 */
	private static function checked_target( $raw, array $args ) {
		$target  = self::plain_target( $raw );
		$served  = self::served( $target );
		$changes = html_entity_decode( $target ) !== $target || false !== strpos( $target, '+' );
		if ( preg_match_all( '/%([0-9a-f]{2})/i', $target, $m ) ) {
			foreach ( $m[1] as $hex ) {
				$changes = $changes || ( hexdec( $hex ) < 128 && 1 !== preg_match( '/[A-Za-z0-9._~-]/', chr( (int) hexdec( $hex ) ) ) );
			}
		}
		if ( $changes ) {
			throw new \Exception( 'target_url cannot be used: 301 Redirects decodes the address before sending visitors there, and this one would become another address (encoded spaces, signs such as %26, %2F or %3F, or a + sign). Nothing was changed.' );
		}
		self::plain_target( $served );
		if ( true !== ( $args['allow_external_destination'] ?? false ) && ( Redirection::target_is_external( $target ) || Redirection::target_is_external( $served ) ) ) {
			throw new \Exception( 'Refused: target_url is on another site. Pass allow_external_destination: true only if the site owner asked to send visitors there. Nothing was changed.' );
		}
		if ( strlen( $target ) > self::MAX_LENGTH ) {
			throw new \Exception( sprintf( 'target_url is longer than the %d characters 301 Redirects can store. Nothing was changed.', self::MAX_LENGTH ) );
		}
		return $target;
	}

	/** An address on this site with its host. */
	private static function full_url( $url ) {
		return '/' === substr( (string) $url, 0, 1 ) ? (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', home_url( '/' ) ) . $url : (string) $url;
	}

	/** The columns for a target: the post itself when the address is exactly that post's, else the address. */
	private static function target_columns( $target ) {
		if ( ! Redirection::target_is_external( $target ) ) {
			$url = self::full_url( $target );
			$id  = (int) url_to_postid( $url );
			if ( $id > 0 && 'publish' === get_post_status( $id ) && get_permalink( $id ) === $url ) {
				return array( 'url_to' => (string) $id, 'type' => 'post' );
			}
		}
		return array( 'url_to' => $target, 'type' => 'url' );
	}

	/** Where a stored redirect sends a request, as the plugin builds it. */
	private static function location( array $row, $key ) {
		$to    = is_numeric( $row['url_to'] ) || 'url' !== $row['type'] ? (string) get_permalink( (int) $row['url_to'] ) : self::served( $row['url_to'] );
		$query = explode( '?', $key )[1] ?? '';
		return '' === $query ? $to : $to . '?' . $query;
	}

	/** Refuse a source that WordPress, or the connection of AI apps, needs. */
	private static function check_source( $source, array $args ) {
		// An old address of one post or archive is not the home page.
		if ( 1 === preg_match( '#^(?:index\.php)?/?\?(?:p|page_id|attachment_id|cat|tag|author|m)=[^&?]+$#i', $source ) ) {
			return;
		}
		$rest = (string) preg_replace( '#^index\.php/+(?=[^?/])#i', '', $source );
		if ( ! ( true === ( $args['allow_protected_source'] ?? false ) && true === ( $args['confirm_protected_source'] ?? false ) ) ) {
			$own = array( '\.well-known(?:/.*)?', 'mcp', 'authorize', 'token', 'register', preg_quote( trim( (string) rest_get_url_prefix(), '/' ), '#' ) . '(?:/.*)?' );
			if ( 1 === preg_match( '#^(?:' . implode( '|', $own ) . ')/*(?:\?.*)?$#is', $rest ) ) {
				throw new \Exception( 'Refused: the REST API of WordPress or the connection of AI apps uses this address, and a redirect there can break it. Pass allow_protected_source: true and confirm_protected_source: true only if the site owner asked for exactly this. Nothing was changed.' );
			}
		}
		$key = self::match_key( $rest );
		Redirection::refuse_protected_source( '' === $key ? '/' : $key, false, $args );
	}

	/** Every redirect's id, match key, target and state, in the order the plugin tries them. */
	private static function all_rows() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, url_from, url_to, type, status FROM ' . self::table() . " WHERE status <> '404' ORDER BY id DESC", ARRAY_A ) as $row ) {
			$out[] = array( 'id' => (int) $row['id'], 'key' => self::match_key( $row['url_from'] ), 'row' => $row );
		}
		return $out;
	}

	/**
	 * Where WordPress itself sends a visitor who asks for this address: the tidy form of the path, the
	 * address of the post it stands for, a renamed post, or the post it guesses from the start of its
	 * name. Empty when WordPress answers the address as it is.
	 */
	private static function wordpress_sends_to( $at ) {
		global $wpdb, $wp_rewrite;
		list( $path, $query ) = array_pad( explode( '?', $at, 2 ), 2, '' );
		$tail  = '' === $query ? '' : '?' . $query;
		$parts = array();
		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part ) {
				array_pop( $parts );
			} elseif ( '' !== $part && '.' !== $part ) {
				$parts[] = $part;
			}
		}
		$tidy = ( $parts ? '/' . implode( '/', $parts ) : '' ) . ( '/' === substr( $path, -1 ) ? '/' : '' );
		$home = strtolower( self::home_path() );
		if ( ! $wp_rewrite->using_index_permalinks() && 1 === preg_match( '#^' . preg_quote( $home, '#' ) . '/index\.php(?=/|$)#', $tidy ) ) {
			$tidy = $home . substr( $tidy, strlen( $home ) + 10 );
		}
		if ( $tidy !== $path ) {
			return $tidy . $tail;
		}
		$path  = rtrim( $path, '/' );
		$by_id = 1 === preg_match( '/(?:^|&)(?:p|page_id|attachment_id)=(\d+)/', $query, $m );
		$id    = $by_id ? (int) $m[1] : (int) url_to_postid( self::full_url( '' === $path ? '/' : $path . '/' ) );
		if ( $id > 0 ) {
			$link = self::request_key( (string) get_permalink( $id ) );
			if ( $by_id ) {
				if ( $link === $at || false !== strpos( $link, '?' ) ) {
					return '';
				}
				$query = trim( (string) preg_replace( '/(^|&)(?:p|page_id|attachment_id)=\d+(?=&|$)/', '', $query ), '&' );
				$tail  = '' === $query ? '' : '?' . $query;
			}
			// With a query string the slash in front of it counts, and WordPress puts it where the permalinks have it.
			$whole = $link . ( '' !== $tail && ( '' === $link || $wp_rewrite->use_trailing_slashes ) ? '/' : '' ) . $tail;
			if ( $by_id || $path === $link ) {
				return $whole === $at ? '' : $whole;
			}
			if ( 0 === strpos( $path . '/', $link . '/' ) ) {
				// Page 3 of a post that has two pages goes back to the post; feeds and the like are served.
				$rest  = substr( $path, strlen( $link ) + 1 );
				$pages = 1 + substr_count( (string) get_post_field( 'post_content', $id ), '<!--nextpage-->' );
				return ctype_digit( (string) $rest ) && ( (int) $rest < 2 || (int) $rest > $pages ) ? $whole : '';
			}
			return $whole;
		}
		$vars = self::post_name_vars( ltrim( substr( $path, strlen( $home ) ), '/' ) );
		$name = sanitize_title( (string) ( $vars['name'] ?? '' ) );
		if ( '' === $name ) {
			return '';
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'post' AND p.post_status = 'publish' AND m.meta_key = '_wp_old_slug' AND m.meta_value = %s LIMIT 1", $name ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own switch for its guessing, read here.
		if ( $id <= 0 && false !== apply_filters( 'do_redirect_guess_404_permalink', true ) ) {
			$types = array_values( array_filter( get_post_types( array( 'exclude_from_search' => false ) ), 'is_post_type_viewable' ) );
			$where = '';
			foreach ( array( 'year' => 'YEAR', 'monthnum' => 'MONTH', 'day' => 'DAYOFMONTH' ) as $var => $part ) {
				$where .= empty( $vars[ $var ] ) ? '' : $wpdb->prepare( " AND {$part}(post_date) = %d", (int) $vars[ $var ] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one of the three names above.
			}
			$id = $types ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name LIKE %s AND post_status = 'publish' AND post_type IN (" . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ')', array_merge( array( $wpdb->esc_like( $name ) . '%' ), $types ) ) . $where ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders match $types; $where is prepared above.
		}
		return $id > 0 ? self::request_key( (string) get_permalink( $id ) ) : '';
	}

	/** The query a path stands for when WordPress reads it as the name of a post, else an empty list. */
	private static function post_name_vars( $request ) {
		global $wp_rewrite;
		foreach ( '' === $request ? array() : (array) $wp_rewrite->wp_rewrite_rules() as $match => $query ) {
			if ( 1 !== preg_match( "#^$match#", $request, $m ) ) {
				continue;
			}
			if ( 1 === preg_match( '/pagename=\$matches\[(\d+)\]/', $query, $v ) && ! get_page_by_path( $m[ (int) $v[1] ] ?? '' ) ) {
				continue;
			}
			parse_str( (string) preg_replace_callback(
				'/\$matches\[(\d+)\]/',
				static function ( $n ) use ( $m ) {
					return rawurlencode( $m[ (int) $n[1] ] ?? '' );
				},
				(string) preg_replace( '/^.*?\?/', '', $query )
			), $vars );
			return $vars;
		}
		return array();
	}

	/**
	 * Refuse a redirect that would send visitors round in a circle, on its own or through others.
	 * Follows the redirects the way a browser would, each request's query string included.
	 *
	 * @param string $key    Match key of the source.
	 * @param array  $row    The redirect's columns as they will be stored.
	 * @param array  $rows   all_rows().
	 * @param int    $own_id The redirect being changed, 0 for a new one.
	 * @return string A note when the target is itself redirected, else ''.
	 */
	private static function check_loop( $key, array $row, array $rows, $own_id = 0 ) {
		$to = self::location( $row, '' );
		if ( '' === $to ) {
			throw new \Exception( 'The post this redirect points to does not exist, so visitors would get an empty page. Nothing was changed.' );
		}
		if ( false !== strpos( $key, '?' ) && false !== strpbrk( $to, '?#' ) ) {
			throw new \Exception( 'source_url has a query string, which 301 Redirects adds to the end of the target, so a target with its own query string or # part would break. Use a target without one. Nothing was changed.' );
		}
		$active = array( $key => array( 'id' => $own_id, 'row' => $row ) );
		foreach ( $rows as $r ) {
			if ( $r['id'] !== $own_id && 'inactive' !== $r['row']['status'] && ! isset( $active[ $r['key'] ] ) ) {
				$active[ $r['key'] ] = $r;
			}
		}
		$at     = $key;
		$seen   = array();
		$passed = array();
		$first  = 0;
		for ( $hop = 0; $hop < 50; $hop++ ) {
			if ( isset( $seen[ $at ] ) ) {
				throw new \Exception( $first ? sprintf( 'Visitors would loop: redirect %d sends the target back. Nothing was changed.', $first ) : 'Visitors would loop: the target leads back to source_url. Nothing was changed.' );
			}
			if ( ! isset( $active[ $at ] ) ) {
				$sent = isset( $passed[ $at ] ) ? '' : self::wordpress_sends_to( $at );
				if ( '' === $sent ) {
					break;
				}
				$passed[ $at ] = true;
				$at            = $sent;
				continue;
			}
			$seen[ $at ] = true;
			$first       = $first || $active[ $at ]['id'] === $own_id ? $first : $active[ $at ]['id'];
			$next        = self::location( $active[ $at ]['row'], $at );
			if ( '' === $next || Redirection::target_is_external( $next ) ) {
				break;
			}
			$at = self::request_key( $next );
		}
		if ( 50 === $hop ) {
			throw new \Exception( 'Visitors would be sent on more than 50 times. Nothing was changed.' );
		}
		return $first ? sprintf( ' The target is itself redirected by redirect %d; pointing straight at the final address is faster.', $first ) : '';
	}

	private static function create_redirect( array $args ) {
		global $wpdb;
		$source = self::checked_source( $args['source_url'] ?? null );
		$key    = self::match_key( $source );
		self::check_source( $source, $args );
		$target = self::checked_target( $args['target_url'] ?? null, $args );
		$code   = isset( $args['status_code'] ) ? self::status_code_arg( $args['status_code'] ) : 301;

		$rows = self::all_rows();
		foreach ( $rows as $r ) {
			if ( $r['key'] === $key ) {
				throw new Tool_Refusal( 'already_exists', sprintf( 'Redirect %d already covers this address%s. Change that one with eps301_update_redirect instead. Nothing was changed.', $r['id'], 'inactive' === $r['row']['status'] ? ' (it is turned off)' : '' ), array( 'redirect_id' => $r['id'] ) );
			}
		}
		$new    = array( 'url_from' => $source ) + self::target_columns( $target ) + array( 'status' => (string) $code );
		$note   = self::check_loop( $key, $new, $rows );
		$struct = array( 'source_url' => self::home_path() . '/' . $source, 'target_url' => $target, 'status_code' => $code );
		if ( self::wants_dry_run( $args ) ) {
			return Envelope::success( 'Dry run: nothing was created. This redirect would be created.' . $note, array( 'dry_run' => true, 'would_create' => $struct, 'message' => 'Dry run: nothing was created.' . $note ) );
		}

		// Stored directly: the plugin's own save turns any address with a post ID in it into that post and drops the rest.
		$id  = $wpdb->insert( self::table(), $new ) ? (int) $wpdb->insert_id : 0;
		$row = $id > 0 ? self::read_row( $id ) : null;
		if ( ! $row || array_diff_assoc( $new, $row ) ) {
			if ( $id > 0 ) {
				self::delete( $id );
			}
			throw new \Exception( 'The redirect could not be stored as asked, so it was not kept.' );
		}
		$undo = Undo_Store::store( array(
			'op'           => 'eps301_create_redirect',
			'summary'      => sprintf( 'Delete redirect %d (/%s)', $id, $source ),
			'target'       => array( 'redirect_id' => $id ),
			'pre_op_state' => array( 'created_fingerprint' => self::fingerprint( $id ) ),
		) );
		return Envelope::success( sprintf( 'Redirect %d created.', $id ) . $note, self::shape( $row + array( 'id' => $id ) ) + array( 'message' => 'Redirect created.' . $note ), $undo );
	}

	private static function update_redirect( array $args ) {
		global $wpdb;
		$raw_id = $args['id'] ?? null;
		$id     = is_int( $raw_id ) || ( is_string( $raw_id ) && preg_match( '/^\s*[1-9][0-9]{0,8}\s*$/', $raw_id ) ) ? (int) $raw_id : 0;
		if ( $id <= 0 ) {
			throw new \Exception( 'id must be a positive whole number.' );
		}
		$before = self::read_row( $id );
		if ( ! $before ) {
			throw new \Exception( 'Redirect not found: ' . $id );
		}
		$was_on = 'inactive' !== $before['status'];
		$enable = null;
		if ( array_key_exists( 'enabled', $args ) ) {
			$enable = is_scalar( $args['enabled'] ) && '' !== trim( (string) $args['enabled'] ) || is_bool( $args['enabled'] ) ? filter_var( $args['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) : null;
			if ( null === $enable ) {
				throw new \Exception( 'enabled must be true or false.' );
			}
		}
		$on   = null === $enable ? $was_on : $enable;
		$code = isset( $args['status_code'] ) ? self::status_code_arg( $args['status_code'] ) : null;
		if ( null !== $code && ! $on ) {
			throw new \Exception( '301 Redirects keeps no status code for a redirect that is turned off. Pass enabled: true with it, or leave status_code out. Nothing was changed.' );
		}
		$new = array();
		if ( isset( $args['target_url'] ) ) {
			$new = self::target_columns( self::checked_target( $args['target_url'], $args ) );
		}
		if ( ! $on ) {
			$new['status'] = 'inactive';
		} elseif ( null !== $code || ! $was_on ) {
			$new['status'] = (string) ( null !== $code ? $code : 301 );
		}
		if ( ! $new && null === $enable ) {
			throw new \Exception( 'No updatable fields provided (target_url, status_code, or enabled)' );
		}

		$note  = '';
		$after = array_merge( $before, $new );
		// A redirect that will be live after this call is checked like a new one.
		if ( $on && $after !== $before ) {
			$key = self::match_key( $before['url_from'] );
			self::check_source( ltrim( self::served( $before['url_from'] ), '/' ), $args );
			if ( ! $was_on && ! isset( $new['url_to'] ) && 'url' === $before['type'] && ! is_numeric( $before['url_to'] ) ) {
				self::checked_target( $before['url_to'], $args );
			}
			$note = self::check_loop( $key, $after, self::all_rows(), $id );
		}
		$old     = self::shape( $before + array( 'id' => $id ) );
		$now     = self::shape( $after + array( 'id' => $id ) );
		$changes = array();
		foreach ( array( 'target_url', 'status_code', 'enabled' ) as $field ) {
			if ( $old[ $field ] !== $now[ $field ] ) {
				$changes[ $field ] = array( 'from' => $old[ $field ], 'to' => $now[ $field ] );
			}
		}
		if ( self::wants_dry_run( $args ) ) {
			return Envelope::success( sprintf( 'Dry run: redirect %d was not changed.', $id ) . $note, array( 'id' => $id, 'dry_run' => true, 'would_change' => $changes, 'message' => 'Dry run: nothing was changed.' . $note ) );
		}
		if ( $after === $before ) {
			return Envelope::success( sprintf( 'Redirect %d already is as asked; nothing was changed.', $id ), array( 'id' => $id, 'updated' => array(), 'changes' => (object) array(), 'message' => 'Nothing to change.' ) );
		}
		if ( false === $wpdb->update( self::table(), $new, array( 'id' => $id ) ) || self::read_row( $id ) !== $after ) {
			$wpdb->update( self::table(), $before, array( 'id' => $id ) );
			throw new \Exception( sprintf( 'Redirect %d could not be changed.', $id ) );
		}
		$undo = Undo_Store::store( array(
			'op'           => 'eps301_update_redirect',
			'summary'      => sprintf( 'Restore redirect %d as it was', $id ),
			'target'       => array( 'redirect_id' => $id ),
			'pre_op_state' => array( 'prior_row' => $before, 'written_fingerprint' => self::fingerprint( $id ) ),
		) );
		return Envelope::success( sprintf( 'Redirect %d updated.', $id ) . $note, array( 'id' => $id, 'updated' => array_keys( $changes ), 'changes' => $changes, 'message' => 'Redirect updated.' . $note ), $undo );
	}

	private static function list_404s( array $args ) {
		$limit = isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( (int) $args['limit'], 200 ) ) : 50;
		$log   = get_option( 'eps_redirects_404_log', array() );
		$log   = is_array( $log ) ? $log : array();
		$covered = array();
		foreach ( $log && self::has_table() ? self::all_rows() : array() as $r ) {
			if ( 'inactive' !== $r['row']['status'] && ! isset( $covered[ $r['key'] ] ) ) {
				$covered[ $r['key'] ] = $r['id'];
			}
		}
		$found = array();
		foreach ( $log as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['url'] ?? null ) || '' === $entry['url'] ) {
				continue;
			}
			list( $path, $query ) = self::masked_address( $entry['url'] );
			$id    = $covered[ self::request_key( $entry['url'] ) ] ?? null;
			$time  = is_numeric( $entry['timestamp'] ?? null ) ? (int) $entry['timestamp'] : 0;
			$group = $path . '?' . implode( '&', $query ) . '#' . $id;
			if ( ! isset( $found[ $group ] ) ) {
				$found[ $group ] = array( 'path' => $path, 'query_fields' => $query, 'requests' => 0, 'last' => 0, 'redirect_id' => $id );
			}
			++$found[ $group ]['requests'];
			$found[ $group ]['last'] = max( $found[ $group ]['last'], $time );
		}
		uasort( $found, static function ( $a, $b ) {
			return array( $b['requests'], $b['last'] ) <=> array( $a['requests'], $a['last'] );
		} );
		$out = array();
		foreach ( array_slice( $found, 0, $limit ) as $f ) {
			$out[] = array(
				'path'         => $f['path'],
				'query_fields' => $f['query_fields'],
				'requests'     => $f['requests'],
				// The plugin logs in the site's own time.
				'last_seen'    => $f['last'] > 0 ? gmdate( 'Y-m-d H:i:s', $f['last'] ) : null,
				'redirect_id'  => $f['redirect_id'],
			);
		}
		return array( 'addresses' => $out, 'total' => count( $found ), 'requests_logged' => count( $log ) );
	}

	/**
	 * A requested address without its values: the path, with parts that look like an email address, a
	 * phone number or a key hidden, and the names of its query fields.
	 *
	 * @return array{0: string, 1: string[]}
	 */
	private static function masked_address( $url ) {
		$url = mb_substr( (string) $url, 0, 2000 );
		for ( $i = 0; $i < 5 && rawurldecode( $url ) !== $url; $i++ ) {
			$url = rawurldecode( $url );
		}
		$url   = (string) preg_replace( '/[\x00-\x1f\x7f]+/', ' ', wp_strip_all_tags( wp_check_invalid_utf8( html_entity_decode( $url ), true ) ) );
		$parts = preg_split( '/[?&;=#]/', $url, 2 );
		$path  = (string) preg_replace_callback(
			'#[^/\\\\]+#',
			static function ( $m ) {
				return self::looks_private( $m[0] ) ? '(hidden)' : $m[0];
			},
			mb_substr( $parts[0], 0, 500 )
		);
		$fields = array();
		if ( strlen( $url ) > strlen( $parts[0] ) ) {
			$query = '?' === $url[ strlen( $parts[0] ) ] ? $parts[1] : '';
			foreach ( array_slice( explode( '&', $query ), 0, 20 ) as $pair ) {
				$name     = explode( '=', $pair, 2 );
				// Without a "=" it can be a value typed on its own.
				$fields[] = isset( $name[1] ) && 1 === preg_match( '/^[A-Za-z][A-Za-z0-9_\[\]-]{0,30}$/', $name[0] ) && ! self::looks_private( $name[0] ) ? $name[0] : '(other)';
			}
			$fields = array_values( array_unique( $fields ) );
			sort( $fields );
		}
		return array( $path, $fields );
	}

	/** Whether one part of an address looks like an email address, a phone number or a key. */
	private static function looks_private( $part ) {
		if ( 1 === preg_match( '/[@\x{FF20}\x{FE6B}]/u', $part ) || preg_match_all( '/\d/', $part ) >= 9 || Secret_Scrubber::is_secret_value( $part ) ) {
			return true;
		}
		if ( false !== filter_var( trim( $part, '[]' ), FILTER_VALIDATE_IP ) || 1 === preg_match( '/^(?:wc_order_|(?:sk|pk|rk)_(?:live|test)_|whsec_)./i', $part ) ) {
			return true;
		}
		foreach ( preg_split( '/[-_. ~:,]+/', $part ) as $word ) {
			$mixed = preg_match( '/\d/', $word ) && preg_match( '/[A-Za-z]/', $word );
			// Letters and digits taking turns, as in a reset code, count from 8 characters.
			$code = $mixed && strlen( $word ) >= 8 && preg_match_all( '/(?<=\d)(?=[A-Za-z])|(?<=[A-Za-z])(?=\d)/', $word ) >= 3;
			if ( ( $code || strlen( $word ) >= ( $mixed ? 12 : 20 ) ) && 1 === preg_match( '/^[\x21-\x7e]+$/', $word ) ) {
				return true;
			}
		}
		return false;
	}

	/** A redirect's stored definition, or null when it does not exist. */
	private static function read_row( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', self::ROW_FIELDS ) . ' FROM ' . self::table() . " WHERE id = %d AND status <> '404'", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed column names and table
		return is_array( $row ) ? array_map( 'strval', $row ) : null;
	}

	private static function delete( $id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/** Fingerprint of a redirect's definition; '' when it does not exist. */
	private static function fingerprint( $id ) {
		$row = self::read_row( $id );
		return $row ? md5( (string) wp_json_encode( $row ) ) : '';
	}

	/** The redirect as eps301_list_redirects shows it, or null; for the check on hidden values. */
	public static function reply_for( $id ) {
		$row = current_user_can( 'manage_options' ) && self::is_available() ? self::read_row( $id ) : null;
		return $row ? array( 'redirects' => array( self::shape( $row + array( 'id' => (int) $id ) ) ) ) : null;
	}

	/** Undo of a create or update. Refuses when the redirect changed after the tracked write, unless $force. */
	public static function undo( array $snapshot, $force = false ) {
		global $wpdb;
		if ( ! self::allowed() ) {
			throw new \Exception( 'manage_options capability required to undo this operation.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( '301 Redirects is no longer active, so this change cannot be undone.' );
		}
		$op     = (string) ( $snapshot['op'] ?? '' );
		$id     = (int) ( $snapshot['target']['redirect_id'] ?? 0 );
		$pre    = (array) ( $snapshot['pre_op_state'] ?? array() );
		$create = 'eps301_create_redirect' === $op;
		$reply  = array( 'undone' => true, 'op' => $op, 'target' => array( 'redirect_id' => $id ) );
		if ( $id <= 0 || ( ! $create && 'eps301_update_redirect' !== $op ) ) {
			throw new \Exception( 'Unsupported 301 Redirects undo operation.' );
		}
		$now = self::fingerprint( $id );
		if ( '' === $now ) {
			if ( $create ) {
				return Envelope::success( sprintf( 'No-op: redirect %d was already removed.', $id ), $reply + array( 'restored' => false, 'reason' => 'row_already_gone' ) );
			}
			throw new \Exception( sprintf( 'Redirect %d no longer exists, so there is nothing to restore.', $id ) );
		}
		$written = (string) ( $pre[ $create ? 'created_fingerprint' : 'written_fingerprint' ] ?? '' );
		if ( ! $force && '' !== $written && $now !== $written ) {
			throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: redirect %d was edited after this change, and undo would remove those edits. The undo token stays valid: undo again with force: true to do it anyway.', $id ) );
		}
		if ( $create ) {
			if ( ! self::delete( $id ) ) {
				throw new \Exception( sprintf( 'Redirect %d could not be deleted.', $id ) );
			}
			return Envelope::success( sprintf( 'Deleted redirect %d.', $id ), $reply + array( 'restored' => true ) );
		}
		$prior = is_array( $pre['prior_row'] ?? null ) ? array_intersect_key( $pre['prior_row'], array_flip( self::ROW_FIELDS ) ) : array();
		if ( count( $prior ) !== count( self::ROW_FIELDS ) ) {
			throw new \Exception( 'Undo snapshot has no prior redirect to restore.' );
		}
		if ( ! $force && 'inactive' !== $prior['status'] ) {
			try {
				self::check_loop( self::match_key( $prior['url_from'] ), $prior, self::all_rows(), $id );
			} catch ( \Exception $e ) {
				throw new Tool_Refusal( 'would_loop', sprintf( 'Cannot undo: with the redirects there are now, the earlier version of redirect %d would not work. ', $id ) . $e->getMessage() . ' The undo token stays valid: undo again with force: true to do it anyway.' );
			}
		}
		if ( false === $wpdb->update( self::table(), $prior, array( 'id' => $id ) ) ) {
			throw new \Exception( sprintf( 'Redirect %d could not be restored.', $id ) );
		}
		return Envelope::success( sprintf( 'Restored redirect %d.', $id ), $reply + array( 'restored' => true ) );
	}

	/** A status code the plugin can serve; anything else is refused. */
	private static function status_code_arg( $value ) {
		$code = is_int( $value ) || ( is_string( $value ) && preg_match( '/^\s*\d{3}\s*$/', $value ) ) ? (int) $value : 0;
		if ( ! in_array( $code, array( 301, 302, 307 ), true ) ) {
			throw new \Exception( 'status_code must be 301, 302 or 307.' );
		}
		return $code;
	}

	/** Whether a dry run was asked for; a value that is neither yes nor no counts as one, so nothing is written by mistake. */
	private static function wants_dry_run( array $args ) {
		return isset( $args['dry_run'] ) && false !== filter_var( $args['dry_run'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	}
}
