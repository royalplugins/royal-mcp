<?php
/**
 * Jobs worth doing on this site, found with real queries: pages without an SEO
 * description, images without alt text, forgotten drafts, waiting comments and
 * updates, and leftovers of a fresh install.
 *
 * Read-only. Every check is bounded, shows an account only what it may edit,
 * and says so when it could not run.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Site_Suggestions {

	/** Suggestion id => time until which an administrator put it off. */
	const HIDDEN_OPTION = 'royal_mcp_suggestions_hidden';
	const HIDE_ACTION   = 'royal_mcp_suggestion_not_now';
	const CHECK_ACTION  = 'royal_mcp_suggestions_check';
	const HIDE_FOR      = 30 * DAY_IN_SECONDS;
	const CACHE_PREFIX  = 'royal_mcp_suggestions_';
	const CACHE_TTL     = 15 * MINUTE_IN_SECONDS;

	/** Newest items one check looks at. */
	const MAX_SCAN = 5000;
	/** Highest number a check counts to. */
	const MAX_COUNT = 200;
	const MAX_ITEMS = 10;
	const MAX_LISTED = 10;
	const ON_DASHBOARD = 3;
	const OLD_DRAFT_DAYS = 90;

	public static function register() {
		add_action( 'admin_post_' . self::HIDE_ACTION, [ __CLASS__, 'handle_hide' ] );
		add_action( 'admin_post_' . self::CHECK_ACTION, [ __CLASS__, 'handle_check' ] );
	}

	/**
	 * The checks, by id: how useful the job is, what is checked, and the callable.
	 *
	 * A callable returns null when the check does not apply or found nothing;
	 * [ 'not_checked' => reason ] when it could not run; or count, more (there
	 * may be more than count), items, title, why, tool, ask and prompt.
	 *
	 * @return array<string, array{0:int, 1:string, 2:callable}>
	 */
	private static function checks() {
		$checks = [
			'search_engines_blocked' => [ 100, 'search engine visibility', [ __CLASS__, 'search_engines' ] ],
			'sample_content'         => [ 80, 'sample content', [ __CLASS__, 'sample_content' ] ],
			'updates_waiting'        => [ 70, 'updates', [ __CLASS__, 'updates' ] ],
			'missing_descriptions'   => [ 60, 'SEO descriptions', [ __CLASS__, 'descriptions' ] ],
			'empty_titles'           => [ 58, 'empty titles', [ __CLASS__, 'empty_titles' ] ],
			'comments_waiting'       => [ 45, 'waiting comments', [ __CLASS__, 'comments' ] ],
			'images_without_alt'     => [ 40, 'image alt text', [ __CLASS__, 'alt_text' ] ],
			'old_drafts'             => [ 20, 'old drafts', [ __CLASS__, 'old_drafts' ] ],
		];
		/**
		 * Filters the site suggestion checks. See checks() for the shape.
		 *
		 * @param array $checks Checks by id.
		 */
		$checks = apply_filters( 'royal_mcp_site_suggestion_checks', $checks );
		return array_filter( is_array( $checks ) ? $checks : [], static function ( $c, $id ) {
			return is_string( $id ) && sanitize_key( $id ) === $id && is_array( $c ) && isset( $c[0], $c[1], $c[2] ) && is_callable( $c[2] );
		}, ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * What was found for the current user, most useful first, kept 15 minutes.
	 *
	 * @param bool $refresh Look again now.
	 * @return array{suggestions: array[], not_checked: array[], checked_at: string}
	 */
	public static function found( $refresh = false ) {
		$user = wp_get_current_user();
		$key  = self::CACHE_PREFIX . (int) $user->ID;
		// A changed role, plugin set or language means a new look.
		$mark = md5( (string) wp_json_encode( [ $user->allcaps, get_option( 'active_plugins' ), Seo_Plugin::detect(), determine_locale(), ROYAL_MCP_VERSION ] ) );
		$kept = $refresh ? false : get_transient( $key );
		if ( is_array( $kept ) && ( $kept['mark'] ?? '' ) === $mark && isset( $kept['found'] ) ) {
			return $kept['found'];
		}
		$out = [ 'suggestions' => [], 'not_checked' => [], 'checked_at' => gmdate( 'c' ) ];
		foreach ( self::checks() as $id => $check ) {
			try {
				$r = call_user_func( $check[2] );
				if ( ! is_array( $r ) ) {
					continue;
				}
				if ( isset( $r['not_checked'] ) ) {
					$out['not_checked'][] = [ 'what' => (string) $check[1], 'why' => (string) $r['not_checked'] ];
					continue;
				}
				if ( (int) ( $r['count'] ?? 0 ) < 1 ) {
					continue;
				}
				$out['suggestions'][] = [
					'id'       => $id,
					'title'    => (string) ( $r['title'] ?? '' ),
					'count'    => (int) $r['count'],
					'at_least' => ! empty( $r['more'] ),
					// Plain values only: the list is stored.
					'items'    => (array) json_decode( (string) wp_json_encode( array_slice( array_values( (array) ( $r['items'] ?? [] ) ), 0, self::MAX_ITEMS ) ), true ),
					'why'      => (string) ( $r['why'] ?? '' ),
					'tool'     => isset( $r['tool'] ) ? (string) $r['tool'] : null,
					'ask'      => (string) ( $r['ask'] ?? '' ),
					'prompt'   => (string) ( $r['prompt'] ?? '' ),
					'weight'   => (int) $check[0],
				];
			} catch ( \Throwable $e ) {
				$out['not_checked'][] = [ 'what' => is_scalar( $check[1] ) ? (string) $check[1] : $id, 'why' => 'The check stopped with an error.' ];
			}
		}
		usort( $out['suggestions'], static function ( $a, $b ) { return $b['weight'] <=> $a['weight']; } );
		foreach ( $out['suggestions'] as &$s ) {
			unset( $s['weight'] );
		}
		unset( $s );
		set_transient( $key, [ 'mark' => $mark, 'found' => $out ], self::CACHE_TTL ); // audit:transient-ttl-only -- 15 minutes on purpose; Check again and the refresh argument look anew
		return $out;
	}

	/** Ids an administrator put off, each with the time it comes back. */
	private static function hidden() {
		$stored = get_option( self::HIDDEN_OPTION, [] );
		return array_filter( is_array( $stored ) ? $stored : [], static function ( $until ) { return is_numeric( $until ) && (int) $until > time(); } );
	}

	/**
	 * The tool's reply.
	 *
	 * @param array  $args   refresh.
	 * @param string $access The connection's access level: full, drafts-only or read-only.
	 */
	public static function reply( array $args, $access ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Envelope::error( 'forbidden', 'This account cannot edit content on this site, so there is nothing to suggest.' );
		}
		$found  = self::found( in_array( $args['refresh'] ?? false, [ true, 1, '1', 'true' ], true ) );
		$hidden = self::hidden();
		$list   = array_values( array_filter( $found['suggestions'], static function ( $s ) use ( $hidden ) { return ! isset( $hidden[ $s['id'] ] ); } ) );
		$shown  = array_slice( $list, 0, self::MAX_LISTED );
		$notes  = [ 'Offer these; start one only when the person says yes.' ];
		if ( 'read-only' === $access ) {
			$notes[] = 'This connection is read-only: say so, and that an administrator has to allow changes before any of these can be done.';
		} elseif ( 'drafts-only' === $access ) {
			$notes[] = 'This connection may only write drafts: say so before offering a job that changes something already published.';
		}
		$struct = [
			'suggestions' => $shown,
			'not_listed'  => count( $list ) - count( $shown ),
			'not_checked' => $found['not_checked'],
			'put_off'     => array_values( array_intersect( array_column( $found['suggestions'], 'id' ), array_map( 'strval', array_keys( $hidden ) ) ) ),
			'access'      => $access,
			'note'        => implode( ' ', $notes ),
			'checked_at'  => $found['checked_at'],
		];
		$text = $shown ? implode( "\n", array_map( static function ( $s ) { return '- ' . $s['title']; }, $shown ) ) : self::nothing_text( $found['suggestions'], $found['not_checked'] );
		if ( $found['not_checked'] ) {
			$text .= "\nNot checked: " . implode( ', ', array_column( $found['not_checked'], 'what' ) ) . '.';
		}
		return Envelope::success( $text . "\n" . $struct['note'], $struct );
	}

	/** Why the list is empty. */
	private static function nothing_text( array $found, array $not_checked ) {
		if ( $found ) {
			return __( 'Everything found was put off for now.', 'royal-mcp' );
		}
		return $not_checked ? __( 'Nothing found by the checks that could run.', 'royal-mcp' ) : __( 'Nothing found that needs doing.', 'royal-mcp' );
	}

	/** One line for a connecting client, or '' for an account that cannot edit. */
	public static function connect_line( $access ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return 'If the person has not said what they want to do, call wp_get_site_suggestions (through execute_tool when it is not in your tool list) and offer what it finds. Do not start any of it unasked.'
			. ( 'read-only' === $access ? ' This connection is read-only: say so when you offer something.' : '' );
	}

	/* ------------------------------------------------------------------
	 * Checks
	 * ---------------------------------------------------------------- */

	/** A counted number as text, with + when there may be more. */
	public static function number( array $r ) {
		return number_format_i18n( $r['count'] ) . ( empty( $r['more'] ) ? '' : '+' );
	}

	/** One listed post, page or image. */
	public static function item( $post_id, $title = null ) {
		$title = Change_View::clean_label( null === $title ? (string) get_post_field( 'post_title', $post_id, 'raw' ) : $title, 120 );
		return [ 'id' => (int) $post_id, 'title' => '' !== $title ? $title : '(no title)', 'link' => (string) get_edit_post_link( $post_id, 'raw' ) ];
	}

	/**
	 * Items of these types this user may edit, out of the newest MAX_SCAN.
	 *
	 * @param string[]      $types  Post types.
	 * @param string        $status Post status.
	 * @param string        $where  SQL on posts n, or ''. Only text from this file.
	 * @param string        $having SQL on the scanned posts p, or ''. Only text from this file.
	 * @param array         $values Values for the placeholders in $where, then in $having.
	 * @param callable|null $keep   Whether to keep a post ID.
	 * @return array{count:int, more:bool, items:array[]}|array{not_checked:string}|null
	 */
	private static function posts( array $types, $status, $where, $having, array $values = [], $keep = null ) {
		global $wpdb;
		$found = [];
		$more  = false;
		$asked = false;
		$in    = substr_count( $where, '%s' );
		foreach ( $types as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! current_user_can( $object->cap->edit_posts ) ) {
				continue;
			}
			$asked = true;
			$all   = current_user_can( $object->cap->edit_others_posts );
			$inner = "FROM {$wpdb->posts} n WHERE n.post_type = %s AND n.post_status = %s" . ( $all ? '' : ' AND n.post_author = %d' ) . ( '' !== $where ? " AND {$where}" : '' ) . ' ORDER BY n.post_date DESC LIMIT ';
			$first = array_merge( $all ? [ $type, $status ] : [ $type, $status, get_current_user_id() ], array_slice( $values, 0, $in ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the SQL parts are fixed text from this file with placeholders; every value is prepared.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT p.ID, p.post_date FROM ( SELECT n.ID, n.post_date {$inner}" . self::MAX_SCAN . ' ) p' . ( '' !== $having ? " WHERE {$having}" : '' ) . ' ORDER BY p.post_date DESC LIMIT ' . ( self::MAX_COUNT + 1 ),
				array_merge( $first, array_slice( $values, $in ) )
			) );
			$failed  = '' !== $wpdb->last_error;
			$scanned = $failed || '' === $having ? 0 : (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( SELECT n.ID {$inner}" . ( self::MAX_SCAN + 1 ) . ' ) p', $first ) );
			// phpcs:enable
			if ( $failed || '' !== $wpdb->last_error ) {
				return [ 'not_checked' => 'The database did not answer this check.' ];
			}
			$more = $more || $scanned > self::MAX_SCAN;
			foreach ( (array) $rows as $row ) {
				$found[ (int) $row->ID ] = $row->post_date;
			}
		}
		if ( ! $asked ) {
			return null;
		}
		arsort( $found );
		$more = $more || count( $found ) > self::MAX_COUNT;
		$ids  = array_slice( array_keys( $found ), 0, self::MAX_COUNT );
		_prime_post_caches( $ids, true, true );
		$ids = array_values( array_filter( $ids, static function ( $id ) use ( $keep ) {
			return current_user_can( 'edit_post', $id ) && ( null === $keep || $keep( $id ) );
		} ) );
		if ( ! $ids ) {
			return $more ? [ 'not_checked' => 'Only the newest items were looked at, and nothing was found among them.' ] : null;
		}
		return [ 'count' => count( $ids ), 'more' => $more, 'items' => array_map( [ __CLASS__, 'item' ], array_slice( $ids, 0, self::MAX_ITEMS ) ) ];
	}

	private static function descriptions() {
		global $wpdb;
		$plugin = Seo_Plugin::detect();
		if ( 'none' === $plugin ) {
			return null;
		}
		if ( 'aioseo' === $plugin && Seo_Plugin::aioseo_model_available() ) {
			$missing = "NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}aioseo_posts a WHERE a.post_id = p.ID AND a.description <> '' )";
			$values  = [];
		} elseif ( 'surerank' === $plugin ) {
			// SureRank keeps the description inside a stored list.
			$missing = "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value REGEXP %s )";
			$values  = [ 'surerank_settings_general', '"page_description";s:[1-9]' ];
		} else {
			$missing = "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '' )";
			$values  = [ Seo_Plugin::field_maps()[ $plugin ]['description'] ];
		}
		$shop = function_exists( 'wc_get_page_id' ) ? array_map( 'wc_get_page_id', [ 'cart', 'checkout', 'myaccount' ] ) : [];
		$r    = self::posts( [ 'page', 'post' ], 'publish', "n.post_password = ''", $missing, $values, static function ( $id ) use ( $shop ) {
			return ! in_array( $id, $shop, true ) && ! Seo_Plugin::is_noindex( $id );
		} );
		if ( null === $r || isset( $r['not_checked'] ) ) {
			return $r;
		}
		$n = self::number( $r );
		return $r + [
			/* translators: %s: number of pages and posts */
			'title'  => sprintf( _n( '%s published page or post has no SEO description of its own', '%s published pages and posts have no SEO description of their own', $r['count'], 'royal-mcp' ), $n ),
			'why'    => __( 'Search engines then choose the text under your link themselves.', 'royal-mcp' ),
			'tool'   => 'wp_update_seo_meta',
			'ask'    => sprintf( 'Published pages and posts without an SEO description of their own: %s. Shall I write them and show you before saving?', $n ),
			'prompt' => __( 'Write SEO descriptions for my published pages and posts that have none. Show them to me before you save anything.', 'royal-mcp' ),
		];
	}

	private static function alt_text() {
		global $wpdb;
		if ( ! current_user_can( 'upload_files' ) ) {
			return null;
		}
		$r = self::posts( [ 'attachment' ], 'inherit', "n.post_mime_type LIKE 'image/%%'", "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' AND m.meta_value <> '' )" );
		if ( null === $r || isset( $r['not_checked'] ) ) {
			return $r;
		}
		$n = self::number( $r );
		return $r + [
			/* translators: %s: number of images */
			'title'  => sprintf( _n( '%s image has no alt text', '%s images have no alt text', $r['count'], 'royal-mcp' ), $n ),
			'why'    => __( 'Alt text tells people who cannot see an image, and search engines, what it shows. Purely decorative images do not need it.', 'royal-mcp' ),
			'tool'   => 'wp_update_media',
			'ask'    => sprintf( 'Images in the media library without alt text: %s. Shall I look at them and suggest some?', $n ),
			'prompt' => __( 'Suggest alt text for the images in my media library that have none. Show me the list before you save anything.', 'royal-mcp' ),
		];
	}

	private static function old_drafts() {
		$r = self::posts( [ 'page', 'post' ], 'draft', 'n.post_modified < %s', '', [ wp_date( 'Y-m-d H:i:s', time() - self::OLD_DRAFT_DAYS * DAY_IN_SECONDS ) ] );
		if ( null === $r || isset( $r['not_checked'] ) ) {
			return $r;
		}
		$n = self::number( $r );
		return $r + [
			/* translators: %s: number of drafts */
			'title'  => sprintf( _n( '%s draft has not been touched for 90 days', '%s drafts have not been touched for 90 days', $r['count'], 'royal-mcp' ), $n ),
			'why'    => __( 'Some may be nearly ready to publish; others only clutter the list.', 'royal-mcp' ),
			'tool'   => 'wp_get_post',
			'ask'    => sprintf( 'Drafts waiting for more than 90 days: %s. Shall I read them and say which are worth finishing?', $n ),
			'prompt' => __( 'Read my drafts that have not been touched for 90 days and tell me which are worth finishing. Do not change anything yet.', 'royal-mcp' ),
		];
	}

	private static function empty_titles() {
		// Asides, statuses and the like are published without a title on purpose.
		$r = self::posts( [ 'page', 'post' ], 'publish', "n.post_title = ''", '', [], static function ( $id ) {
			return ! in_array( get_post_format( $id ), [ 'aside', 'status', 'quote', 'link', 'image' ], true );
		} );
		if ( null === $r || isset( $r['not_checked'] ) ) {
			return $r;
		}
		$n = self::number( $r );
		return $r + [
			/* translators: %s: number of pages and posts */
			'title'  => sprintf( _n( '%s published page or post has no title', '%s published pages and posts have no title', $r['count'], 'royal-mcp' ), $n ),
			'why'    => __( 'Visitors and search engines see an unnamed page.', 'royal-mcp' ),
			'tool'   => 'wp_update_post',
			'ask'    => sprintf( 'Published pages and posts with an empty title: %s. Shall I read them and suggest titles?', $n ),
			'prompt' => __( 'Find my published pages and posts without a title, read them and suggest titles. Do not save anything before I agree.', 'royal-mcp' ),
		];
	}

	private static function sample_content() {
		// Still exactly as WordPress made them: never edited, and not the front page.
		$front = (int) get_option( 'page_on_front' );
		$r     = self::posts( [ 'page', 'post' ], 'publish', "n.post_name IN ( 'hello-world', 'sample-page' ) AND n.post_modified = n.post_date", '', [], static function ( $id ) use ( $front ) { return $id !== $front; } );
		if ( isset( $r['not_checked'] ) ) {
			return $r;
		}
		$r = $r ? $r : [ 'count' => 0, 'more' => false, 'items' => [] ];
		if ( current_user_can( 'manage_options' ) && 'Just another WordPress site' === get_option( 'blogdescription' ) ) {
			++$r['count'];
			$r['items'][] = [ 'id' => 'tagline', 'title' => 'Tagline: Just another WordPress site', 'link' => admin_url( 'options-general.php' ) ];
		}
		return $r['count'] < 1 ? null : $r + [
			'title'  => __( 'Sample content from the WordPress installation is still online', 'royal-mcp' ),
			'why'    => __( 'It makes a site look unfinished, and search engines list it.', 'royal-mcp' ),
			'tool'   => 'tagline' === $r['items'][0]['id'] ? 'wp_update_option' : ( 'page' === get_post_type( $r['items'][0]['id'] ) ? 'wp_delete_page' : 'wp_delete_post' ),
			'ask'    => 'The sample content WordPress puts on a new site is still there. Shall I remove it?',
			'prompt' => __( 'Show me the WordPress sample content that is still on my site and remove it once I agree.', 'royal-mcp' ),
		];
	}

	private static function search_engines() {
		if ( ! current_user_can( 'manage_options' ) || '0' !== (string) get_option( 'blog_public', '1' ) || 'production' !== wp_get_environment_type() ) {
			return null;
		}
		return [
			'count'  => 1,
			'items'  => [ [ 'id' => 'blog_public', 'title' => 'Settings > Reading', 'link' => admin_url( 'options-reading.php' ) ] ],
			'title'  => __( 'Search engines are asked to stay away from this site', 'royal-mcp' ),
			'why'    => __( 'The setting "Discourage search engines" is on, so the site can disappear from search results. That is right for a site still being built, and only then.', 'royal-mcp' ),
			'ask'    => 'This site asks search engines not to list it. Is that on purpose? The setting is under Settings > Reading.',
			'prompt' => __( 'My site asks search engines not to list it. Explain what that means for me and how to change it.', 'royal-mcp' ),
		];
	}

	private static function comments() {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return null;
		}
		$all  = get_comments( [ 'status' => 'hold', 'number' => self::MAX_COUNT + 1, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' ] );
		$mine = array_values( array_filter( array_slice( $all, 0, self::MAX_COUNT ), static function ( $c ) { return current_user_can( 'edit_comment', (int) $c->comment_ID ); } ) );
		if ( ! $mine ) {
			return count( $all ) > self::MAX_COUNT ? [ 'not_checked' => 'Only the newest waiting comments were looked at, and none of them is yours to decide.' ] : null;
		}
		$r = [ 'count' => count( $mine ), 'more' => count( $all ) > self::MAX_COUNT, 'items' => [] ];
		foreach ( array_slice( $mine, 0, self::MAX_ITEMS ) as $c ) {
			$r['items'][] = [ 'id' => (int) $c->comment_ID, 'title' => 'On: ' . Change_View::clean_label( get_post_field( 'post_title', (int) $c->comment_post_ID, 'raw' ), 120 ), 'link' => admin_url( 'comment.php?action=editcomment&c=' . (int) $c->comment_ID ) ];
		}
		$n = self::number( $r );
		return $r + [
			/* translators: %s: number of comments */
			'title'  => sprintf( _n( '%s comment is waiting for approval', '%s comments are waiting for approval', $r['count'], 'royal-mcp' ), $n ),
			'why'    => __( 'People who comment see nothing until someone decides.', 'royal-mcp' ),
			'tool'   => 'wp_get_pending_comments',
			'ask'    => sprintf( 'Comments waiting for approval: %s. Shall I go through them with you?', $n ),
			'prompt' => __( 'Go through the comments waiting for approval and tell me which look real and which look like spam. Do not approve or delete anything yet.', 'royal-mcp' ),
		];
	}

	private static function updates() {
		$items   = [];
		$unknown = current_user_can( 'manage_options' ) && ! is_multisite() && ! ( current_user_can( 'update_plugins' ) && current_user_can( 'update_themes' ) && current_user_can( 'update_core' ) ) ? 'This account may not install every kind of update on this site.' : '';
		foreach ( [ 'plugin' => 'update_plugins', 'theme' => 'update_themes', 'core' => 'update_core' ] as $kind => $cap ) {
			if ( ! current_user_can( $cap ) ) {
				continue;
			}
			$stored = get_site_transient( $cap );
			if ( ! is_object( $stored ) || empty( $stored->last_checked ) || ! is_numeric( $stored->last_checked ) ) {
				$unknown = 'WordPress has not looked for updates yet.';
				continue;
			}
			if ( (int) $stored->last_checked < time() - WEEK_IN_SECONDS ) {
				$unknown = 'WordPress has not looked for updates for more than a week.';
			}
			if ( 'core' === $kind ) {
				foreach ( (array) ( $stored->updates ?? [] ) as $u ) {
					if ( is_object( $u ) && 'upgrade' === ( $u->response ?? '' ) && is_scalar( $u->version ?? null ) && version_compare( (string) $u->version, get_bloginfo( 'version' ), '>' ) ) {
						$items[] = [ 'id' => 'wordpress', 'kind' => 'core', 'title' => 'WordPress ' . get_bloginfo( 'version' ) . ' to ' . sanitize_text_field( (string) $u->version ) ];
						break;
					}
				}
				continue;
			}
			if ( 'plugin' === $kind && ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = 'plugin' === $kind ? get_plugins() : [];
			foreach ( (array) ( $stored->response ?? [] ) as $file => $u ) {
				$new = is_object( $u ) ? ( $u->new_version ?? '' ) : ( is_array( $u ) ? ( $u['new_version'] ?? '' ) : '' );
				$new = is_scalar( $new ) ? (string) $new : '';
				if ( 'plugin' === $kind ) {
					$name = (string) ( $plugins[ $file ]['Name'] ?? '' );
					$old  = (string) ( $plugins[ $file ]['Version'] ?? '' );
				} else {
					$theme = wp_get_theme( (string) $file );
					$name  = $theme->exists() ? (string) $theme->get( 'Name' ) : '';
					$old   = (string) $theme->get( 'Version' );
				}
				if ( '' !== $name && '' !== $new && version_compare( $new, $old, '>' ) ) {
					$items[] = [ 'id' => (string) $file, 'kind' => $kind, 'title' => Change_View::clean_label( $name . ' ' . $old . ' to ' . $new, 120 ) ];
				}
			}
		}
		if ( ! $items ) {
			return '' !== $unknown ? [ 'not_checked' => $unknown ] : null;
		}
		$tool  = [ 'plugin' => 'wp_update_plugin', 'theme' => 'wp_update_theme', 'core' => defined( 'ROYAL_MCP_PRO_VERSION' ) ? 'wp_update_core' : null ][ $items[0]['kind'] ];
		$items = array_map( static function ( $i ) { return $i + [ 'link' => self_admin_url( 'update-core.php' ) ]; }, array_values( $items ) );
		$n     = number_format_i18n( count( $items ) );
		return [
			'count'  => count( $items ),
			'items'  => $items,
			/* translators: %s: number of updates */
			'title'  => sprintf( _n( '%s update is waiting', '%s updates are waiting', count( $items ), 'royal-mcp' ), $n ),
			'why'    => __( 'Updates often close security holes. Take a backup first.', 'royal-mcp' ),
			'tool'   => $tool,
			'ask'    => sprintf( 'Updates waiting: %s. Shall I list them, so you can choose? A backup first is wise.', $n ),
			'prompt' => __( 'Which updates are waiting on my site? Tell me which matter most, and check that there is a recent backup before we update anything.', 'royal-mcp' ),
		];
	}

	/* ------------------------------------------------------------------
	 * Dashboard
	 * ---------------------------------------------------------------- */

	/** What the dashboard card shows. */
	public static function for_dashboard() {
		$found  = self::found();
		$hidden = self::hidden();
		$list   = array_values( array_filter( $found['suggestions'], static function ( $s ) use ( $hidden ) { return ! isset( $hidden[ $s['id'] ] ); } ) );
		return [ 'top' => array_slice( $list, 0, self::ON_DASHBOARD ), 'more' => max( 0, count( $list ) - self::ON_DASHBOARD ), 'not_checked' => $found['not_checked'], 'nothing' => $list ? '' : self::nothing_text( $found['suggestions'], $found['not_checked'] ) ];
	}

	/** Address of a card button. */
	public static function action_url( $action, $id = '' ) {
		return wp_nonce_url( add_query_arg( array_filter( [ 'action' => $action, 'suggestion' => $id ] ), admin_url( 'admin-post.php' ) ), $action . $id );
	}

	/** Card for the Dashboard: the top jobs, each with a sentence to paste into an AI chat. */
	public static function render_card() {
		$d = self::for_dashboard();
		echo '<div class="royal-mcp-dash-card" id="royal-mcp-suggestions">';
		echo '<h2>' . esc_html__( 'What your AI could do next', 'royal-mcp' ) . '</h2>';
		if ( ! $d['top'] ) {
			echo '<p class="royal-mcp-dash-ok">' . esc_html( $d['nothing'] ) . '</p>';
		} else {
			echo '<p class="royal-mcp-dash-sub">' . esc_html__( 'Found on your site. Click a sentence to copy it, then paste it into your AI chat.', 'royal-mcp' ) . '</p>';
			echo '<ul class="royal-mcp-dash-starters">';
			foreach ( $d['top'] as $s ) {
				echo '<li><div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin:0 0 6px;"><strong>' . esc_html( $s['title'] ) . '</strong>';
				/* translators: %s: the suggestion */
				echo '<a style="flex-shrink:0;" href="' . esc_url( self::action_url( self::HIDE_ACTION, $s['id'] ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Not now: %s', 'royal-mcp' ), $s['title'] ) ) . '">' . esc_html__( 'Not now', 'royal-mcp' ) . '</a></div>';
				echo '<p class="royal-mcp-dash-sub" style="margin:0 0 6px;">' . esc_html( $s['why'] ) . '</p>';
				echo '<button type="button" class="royal-mcp-dash-starter" data-copy="' . esc_attr( $s['prompt'] ) . '">' . esc_html( $s['prompt'] ) . '</button></li>';
			}
			echo '</ul>';
		}
		self::render_footer( $d, 'royal-mcp-dash-sub' );
		echo '</div>';
	}

	/** What was left out of the card, and the button to look again. */
	public static function render_footer( array $d, $class ) {
		$lines = [];
		if ( $d['more'] > 0 ) {
			/* translators: %s: number of suggestions */
			$lines[] = sprintf( _n( '%s more: ask your AI what it suggests for this site.', '%s more: ask your AI what it suggests for this site.', $d['more'], 'royal-mcp' ), number_format_i18n( $d['more'] ) );
		}
		if ( $d['not_checked'] ) {
			/* translators: %s: names of checks */
			$lines[] = sprintf( __( 'Could not check: %s.', 'royal-mcp' ), implode( ', ', array_column( $d['not_checked'], 'what' ) ) );
		}
		if ( $lines ) {
			echo '<p class="' . esc_attr( $class ) . '">' . esc_html( implode( ' ', $lines ) ) . '</p>';
		}
		echo '<p><a class="button" href="' . esc_url( self::action_url( self::CHECK_ACTION ) ) . '">' . esc_html__( 'Check again', 'royal-mcp' ) . '</a></p>';
	}

	/** An administrator with a valid link for this action, or the request ends. */
	private static function guard( $nonce ) {
		if ( ! current_user_can( \Royal_MCP\Admin\Settings_Page::admin_capability() ) ) { // audit:multisite-manage-options-safe -- capability from Settings_Page::admin_capability(); per-site option only
			wp_die( esc_html__( 'You do not have permission.', 'royal-mcp' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( $nonce );
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=' . ( defined( 'ROYAL_MCP_PRO_VERSION' ) ? 'royal-mcp-pro' : 'royal-mcp' ) . '#royal-mcp-suggestions' ) );
		exit;
	}

	public static function handle_hide() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the id is part of the nonce checked on the next line.
		$id = isset( $_GET['suggestion'] ) && is_string( $_GET['suggestion'] ) ? sanitize_key( wp_unslash( $_GET['suggestion'] ) ) : '';
		self::guard( self::HIDE_ACTION . $id );
		self::put_off( $id );
		self::back();
	}

	/** Leave one suggestion out for 30 days. False for an unknown one. */
	public static function put_off( $id ) {
		if ( ! isset( self::checks()[ $id ] ) ) {
			return false;
		}
		update_option( self::HIDDEN_OPTION, [ $id => time() + self::HIDE_FOR ] + self::hidden(), false );
		return true;
	}

	public static function handle_check() {
		self::guard( self::CHECK_ACTION );
		self::found( true );
		self::back();
	}
}
