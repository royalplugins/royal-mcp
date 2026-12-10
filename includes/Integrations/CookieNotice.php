<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Undo_Store;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie Notice & Compliance MCP integration: read the notice setup and edit
 * the classic notice's texts with dry run and undo.
 *
 * Texts are saved through the plugin's own settings writer (the one its admin
 * uses), which merges only the changed keys and tells caching plugins. In
 * Compliance mode the banner is configured in the vendor's designer, so the
 * local texts are not shown to visitors: everything is read-only there, and
 * the categories come from the plugin's read-only local copy.
 *
 * Not offered: the refuse and revoke switches, implied consent (scroll, click,
 * redirect), conditional display rules, consent lifetime, script blocking and
 * scripts run after consent, the Compliance connection, and consent logs.
 * The app key, app ID and API token are never returned.
 */
class CookieNotice {

	const PLUGIN = 'Cookie Notice';

	/** Text fields: argument => [ stored key path, kind ]. */
	const TEXT_FIELDS = [
		'message_text'        => [ 'message_text', 'message' ],
		'accept_text'         => [ 'accept_text', 'button' ],
		'refuse_text'         => [ 'refuse_text', 'button' ],
		'revoke_message_text' => [ 'revoke_message_text', 'message' ],
		'revoke_text'         => [ 'revoke_text', 'button' ],
		'privacy_link_text'   => [ 'see_more_opt.text', 'link' ],
	];

	const TOOL_ARGS = [
		'cookie_notice_status'             => [],
		'cookie_notice_get_banner'         => [],
		'cookie_notice_list_categories'    => [],
		'cookie_notice_update_banner_text' => [ 'dry_run', 'message_text', 'accept_text', 'refuse_text', 'revoke_message_text', 'revoke_text', 'privacy_link_text' ],
	];

	public static function is_available() {
		return function_exists( 'Cookie_Notice' ) && defined( 'COOKIE_NOTICE_PATH' ) && class_exists( 'Cookie_Notice_Store' );
	}

	/** The capability Cookie Notice itself requires (manage_options unless filtered). */
	public static function cap() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Cookie Notice
		$cap = apply_filters( 'cn_manage_cookie_notice_cap', 'manage_options' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'manage_options';
	}

	/** classic (local notice), pending (Compliance set up, classic notice still shown) or compliance. */
	public static function mode() {
		$status = (string) Cookie_Notice()->get_status();
		return 'active' === $status ? 'compliance' : ( 'pending' === $status ? 'pending' : 'classic' );
	}

	public static function get_tools() {
		$text = static function ( $what ) {
			return [ 'type' => 'string', 'description' => $what . ' (plain text; cannot be empty).' ];
		};
		return [
			[
				'name'        => 'cookie_notice_status',
				'description' => 'Cookie Notice setup at a glance: classic notice or Compliance (cloud) mode, whether the notice shows to visitors, the refuse and revoke buttons, implied consent (scroll, click), consent lifetime, conditional display rules and bot detection; in Compliance mode the plan, regulations, consent regime, autoblocking and cached daily consent counts. The app key, app ID and API token are never returned. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'cookie_notice_get_banner',
				'description' => 'Read the Cookie Notice texts visitors see in classic mode: message, accept and refuse buttons, revoke message and button, privacy policy link text, plus which buttons show and where. The field names are the ones cookie_notice_update_banner_text takes. In Compliance mode the banner is edited in the vendor\'s designer; the reply says so and gives the banner style from the local copy. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'cookie_notice_list_categories',
				'description' => 'List the cookie categories and providers Cookie Notice\'s Compliance mode uses, from the plugin\'s read-only local copy of the cloud setup, with how many cookie patterns it knows and when it last synced. The classic notice has no categories (empty list with the reason). Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ],
			],
			[
				'name'        => 'cookie_notice_update_banner_text',
				'description' => 'Change the classic Cookie Notice texts: message_text and revoke_message_text (links, bold and italic kept; other HTML removed), accept_text, refuse_text, revoke_text and privacy_link_text. Pass only the fields to change; empty text is refused. Which buttons show, behaviour, colours and consent settings are not changed. Refused in Compliance mode (the banner is edited in the vendor\'s designer) and on a network site whose settings are managed network-wide. dry_run true previews. Returns an undo token; the undo is refused when the texts changed again since.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => [
						'message_text'        => [ 'type' => 'string', 'description' => 'The notice message.' ],
						'accept_text'         => $text( 'Label of the accept button' ),
						'refuse_text'         => $text( 'Label of the refuse button' ),
						'revoke_message_text' => [ 'type' => 'string', 'description' => 'The message shown with the revoke (update consent) button.' ],
						'revoke_text'         => $text( 'Label of the revoke (update consent) button' ),
						'privacy_link_text'   => [ 'type' => 'string', 'description' => 'Text of the privacy policy link.' ],
						'dry_run'             => [ 'type' => 'boolean', 'description' => 'true returns the planned before and after and changes nothing (no undo token). Default false.' ],
					],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// The capability check comes first, so callers who could never use these
		// tools are not told whether Cookie Notice is installed.
		if ( ! current_user_can( self::cap() ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to use Cookie Notice tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Cookie Notice is not active' );
		}
		if ( ! isset( self::TOOL_ARGS[ $name ] ) ) {
			throw new \Exception( 'Unknown Cookie Notice tool: ' . esc_html( (string) $name ) );
		}
		$args = is_array( $args ) ? $args : [];
		CachePlugins::check_args( $args, self::TOOL_ARGS[ $name ] );
		switch ( $name ) {
			case 'cookie_notice_status':
				return self::status();
			case 'cookie_notice_get_banner':
				return self::get_banner();
			case 'cookie_notice_list_categories':
				return self::list_categories();
			default:
				return self::update_banner_text( $args );
		}
	}

	// ============ Reads ============

	private static function status() {
		$cn      = Cookie_Notice();
		$mode    = self::mode();
		$g       = self::stored();
		$rules   = ! empty( $g['conditional_active'] ) && ! empty( $g['conditional_rules'] );
		$out     = [
			'mode'                    => $mode,
			'plugin_version'          => defined( 'COOKIE_NOTICE_VERSION' ) ? (string) COOKIE_NOTICE_VERSION : (string) ( $cn->defaults['version'] ?? '' ),
			'banner_shown'            => 'compliance' === $mode ? true : ( $rules ? null : true ),
			'conditional_rules_active' => $rules,
			'bot_detection'           => ! empty( $g['bot_detection'] ),
			'refuse_button'           => ! empty( $g['refuse_opt'] ),
			'revoke_button'           => ! empty( $g['revoke_cookies'] ),
			'implied_consent'         => [ 'on_scroll' => ! empty( $g['on_scroll'] ), 'on_click' => ! empty( $g['on_click'] ) ],
			'consent_expiry'          => [ 'accepted' => (string) ( $g['time'] ?? '' ), 'rejected' => (string) ( $g['time_rejected'] ?? '' ) ],
			'network_managed'         => self::network_managed(),
		];
		if ( $rules && 'compliance' !== $mode ) {
			$out['banner_shown_note'] = 'Conditional display rules decide per page whether the notice shows.';
		}
		if ( 'classic' === $mode ) {
			$out['compliance']     = null;
			$out['consent_counts'] = null;
			$out['consent_counts_reason'] = 'The classic notice does not count consents; Compliance mode does.';
			return $out;
		}
		$network = (bool) $cn->is_network_options();
		$data    = (array) $cn->get_status_data();
		$out['compliance'] = [
			'status'             => $mode,
			'subscription'       => sanitize_key( (string) $cn->get_subscription() ),
			'regulations'        => array_values( array_map( 'sanitize_key', array_filter( (array) \Cookie_Notice_Store::get( 'cookie_notice_app_regulations', [], $network ), 'is_string' ) ) ),
			'consent_regime'     => (string) $cn->get_consent_regime(),
			'autoblocking'       => (bool) $cn->blocking_is_active(),
			'banner_engine'      => (string) ( $cn->get_banner_summary()['engine'] ?? '' ),
			'threshold_exceeded' => ! empty( $data['threshold_exceeded'] ),
		];
		$analytics = \Cookie_Notice_Store::get( 'cookie_notice_app_analytics', [], $network );
		$counts    = null;
		if ( is_array( $analytics ) ) {
			$by_level = [];
			foreach ( (array) ( $analytics['consentActivities'] ?? [] ) as $entry ) {
				$entry = (array) $entry;
				$level = (int) ( $entry['consentlevel'] ?? 0 );
				if ( $level > 0 ) {
					$by_level[ 'level_' . $level ] = ( $by_level[ 'level_' . $level ] ?? 0 ) + (int) ( $entry['totalrecd'] ?? 0 );
				}
			}
			ksort( $by_level );
			$usage  = isset( $analytics['cycleUsage'] ) ? (array) $analytics['cycleUsage'] : [];
			$counts = [
				'by_consent_level' => $by_level,
				'visits_this_cycle' => isset( $usage['visits'] ) ? (int) $usage['visits'] : null,
				'as_of'            => isset( $analytics['lastUpdated'] ) && is_string( $analytics['lastUpdated'] ) ? sanitize_text_field( $analytics['lastUpdated'] ) : null,
				'note'             => 'Daily totals cached from the Compliance service (about the last 30 days); no per-visitor records.',
			];
		}
		$out['consent_counts'] = $counts;
		return $out;
	}

	private static function get_banner() {
		$mode = self::mode();
		$g    = self::stored();
		if ( 'compliance' === $mode ) {
			$summary = (array) Cookie_Notice()->get_banner_summary();
			return [
				'mode'       => $mode,
				'managed_in' => 'compliance',
				'banner'     => [ 'engine' => (string) ( $summary['engine'] ?? '' ), 'style' => (string) ( $summary['style'] ?? '' ) ],
				'note'       => 'In Compliance mode the banner texts are edited in the vendor\'s designer; the classic texts on this site are not shown to visitors.',
			];
		}
		return [
			'mode'               => $mode,
			'texts'              => self::effective_texts( $g ),
			'default_texts'      => array_values( array_keys( array_filter( self::stored_texts( $g ), static function ( $v ) { return '' === $v; } ) ) ),
			'refuse_button_shown' => ! empty( $g['refuse_opt'] ),
			'revoke_shown'       => ! empty( $g['revoke_cookies'] ),
			'privacy_link_shown' => ! empty( $g['see_more'] ),
			'position'           => (string) ( $g['position'] ?? '' ),
			'link_position'      => (string) ( $g['link_position'] ?? '' ),
			'network_managed'    => self::network_managed(),
		];
	}

	private static function list_categories() {
		$mode = self::mode();
		if ( 'classic' === $mode ) {
			return [ 'mode' => $mode, 'categories' => [], 'providers' => [], 'reason' => 'The classic notice has no cookie categories; they exist only in Compliance mode.' ];
		}
		$blocking = \Cookie_Notice_Store::get( 'cookie_notice_app_blocking', [], (bool) Cookie_Notice()->is_network_options() );
		$blocking = is_array( $blocking ) ? $blocking : [];
		$cats     = [];
		foreach ( (array) ( $blocking['categories'] ?? [] ) as $c ) {
			$c = (array) $c;
			$cats[] = [
				'id'          => self::first_scalar( $c, [ 'CategoryID', 'categoryID', 'id', 'ID' ] ),
				'name'        => self::first_scalar( $c, [ 'CategoryName', 'categoryName', 'Name', 'name' ] ),
				'description' => self::first_scalar( $c, [ 'CategoryDescription', 'Description', 'description' ] ),
			];
		}
		$providers = [];
		foreach ( (array) ( $blocking['providers'] ?? [] ) as $p ) {
			$p = (array) $p;
			$providers[] = [
				'name'        => sanitize_text_field( (string) ( $p['ProviderName'] ?? '' ) ),
				'category_id' => isset( $p['CategoryID'] ) ? (int) $p['CategoryID'] : null,
			];
		}
		return [
			'mode'                  => $mode,
			'categories'            => $cats,
			'providers'             => $providers,
			'cookie_patterns_count' => count( (array) ( $blocking['patterns'] ?? [] ) ),
			'last_synced'           => isset( $blocking['lastUpdated'] ) && is_string( $blocking['lastUpdated'] ) && '' !== $blocking['lastUpdated'] ? sanitize_text_field( $blocking['lastUpdated'] ) : null,
		];
	}

	// ============ Writes ============

	private static function update_banner_text( array $args ) {
		self::require_editable();
		$fields = [];
		foreach ( self::TEXT_FIELDS as $arg => $def ) {
			if ( array_key_exists( $arg, $args ) ) {
				$fields[ $arg ] = self::clean( $arg, $args[ $arg ] );
			}
		}
		if ( [] === $fields ) {
			throw new Tool_Refusal( 'missing_argument', 'Pass at least one text field, for example message_text or accept_text (see cookie_notice_get_banner).' );
		}
		$g       = self::stored();
		$before  = array_intersect_key( self::stored_texts( $g ), $fields );
		$changes = self::changes_for( $g, $fields );
		$planned = array_intersect_key( self::stored_texts( self::merge( $g, $changes ) ), $fields );
		if ( self::dry_run( $args ) ) {
			return Envelope::success(
				sprintf( '[dry-run] %d Cookie Notice text field(s) would change. Nothing was changed.', count( array_diff_assoc( $planned, $before ) ) ),
				[ 'dry_run' => true, 'changed' => $planned !== $before, 'before' => $before, 'after' => $planned ]
			);
		}
		$existed = null !== get_option( 'cookie_notice_options', null );
		self::write( $changes );
		$after = array_intersect_key( self::stored_texts( self::stored() ), $fields );
		if ( $after === $before ) {
			return Envelope::success( 'The Cookie Notice texts were already set this way; nothing changed.', [ 'dry_run' => false, 'changed' => false, 'texts' => $after ] );
		}
		$undo = Undo_Store::store( [
			'op'           => 'cookie_notice_update_banner_text',
			'summary'      => 'Restore the Cookie Notice texts',
			'target'       => [],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after, 'option_existed' => $existed, 'row_after' => md5( (string) wp_json_encode( self::stored() ) ) ],
		] );
		return Envelope::success(
			sprintf( 'Updated %d Cookie Notice text field(s). Visitors see the change on their next page load; a CDN may need clearing first.', count( array_diff_assoc( $after, $before ) ) ),
			[ 'dry_run' => false, 'changed' => true, 'before' => $before, 'after' => $after ],
			$undo ?: null
		);
	}

	/** Undo of a text change; refused when the texts changed again since, or the mode changed. */
	public static function undo( array $snapshot ) {
		if ( ! self::is_available() ) {
			throw new \Exception( 'Cookie Notice is no longer active, so this change cannot be undone.' );
		}
		if ( ! current_user_can( self::cap() ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to change Cookie Notice settings.' );
		}
		if ( 'cookie_notice_update_banner_text' !== (string) ( $snapshot['op'] ?? '' ) ) {
			throw new \Exception( 'Unsupported Cookie Notice undo.' );
		}
		self::require_editable();
		$pre     = (array) ( $snapshot['pre_op_state'] ?? [] );
		$prior   = array_intersect_key( (array) ( $pre['prior_values'] ?? [] ), self::TEXT_FIELDS );
		$applied = array_intersect_key( (array) ( $pre['applied_values'] ?? [] ), self::TEXT_FIELDS );
		$g       = self::stored();
		if ( array_intersect_key( self::stored_texts( $g ), $applied ) !== $applied ) {
			throw new Tool_Refusal( 'edited_since_write', 'Cannot undo: the Cookie Notice texts changed after the tracked change. Nothing was changed.' );
		}
		// The settings did not exist before the tracked write and nothing else changed since: remove them again.
		if ( false === ( $pre['option_existed'] ?? true ) && md5( (string) wp_json_encode( $g ) ) === (string) ( $pre['row_after'] ?? '' ) ) {
			delete_option( 'cookie_notice_options' );
			$cn = Cookie_Notice();
			if ( method_exists( $cn->settings, 'configuration_updated' ) ) {
				$cn->settings->configuration_updated( (array) $cn->defaults['general'] );
			}
			return Envelope::success( 'Restored the Cookie Notice texts (its settings are back to the defaults).', [ 'undone' => true, 'op' => 'cookie_notice_update_banner_text' ] );
		}
		$changes = [];
		foreach ( $prior as $arg => $value ) {
			self::set_leaf( $changes, self::TEXT_FIELDS[ $arg ][0], (string) $value );
		}
		self::write( $changes );
		return Envelope::success( 'Restored the Cookie Notice texts.', [ 'undone' => true, 'op' => 'cookie_notice_update_banner_text' ] );
	}

	// ============ Helpers ============

	private static function require_editable() {
		if ( 'compliance' === self::mode() ) {
			throw new Tool_Refusal( 'cookie_notice_managed_in_compliance', 'This site uses Cookie Notice\'s Compliance mode: the banner is edited in the vendor\'s designer and the classic texts here are not shown to visitors. Nothing was changed.' );
		}
		if ( self::network_managed() ) {
			throw new Tool_Refusal( 'cookie_notice_network_managed', 'Cookie Notice settings on this site are managed network-wide by the network administrator. Nothing was changed.' );
		}
	}

	private static function network_managed() {
		$settings = Cookie_Notice()->settings ?? null;
		return is_object( $settings ) && method_exists( $settings, 'network_managed' ) && (bool) $settings->network_managed();
	}

	/** The stored general settings row, read fresh (not the in-request copy). */
	private static function stored() {
		wp_cache_delete( 'cookie_notice_options', 'options' );
		$row = \Cookie_Notice_Store::get( 'cookie_notice_options', null, (bool) Cookie_Notice()->is_network_options() );
		if ( ! is_array( $row ) || [] === $row ) {
			$row = (array) Cookie_Notice()->defaults['general'];
		}
		return isset( $row['general'] ) && is_array( $row['general'] ) ? $row['general'] : $row;
	}

	/** Stored texts by argument name ('' = the plugin's default text is used). */
	private static function stored_texts( array $g ) {
		$out = [];
		foreach ( self::TEXT_FIELDS as $arg => $def ) {
			$v           = self::get_leaf( $g, $def[0] );
			$out[ $arg ] = is_scalar( $v ) ? (string) $v : '';
		}
		return $out;
	}

	/** Texts as visitors see them: the stored text, or the plugin's default when none is stored. */
	private static function effective_texts( array $g ) {
		$defaults = (array) Cookie_Notice()->defaults['general'];
		$out      = [];
		foreach ( self::stored_texts( $g ) as $arg => $v ) {
			$d           = self::get_leaf( $defaults, self::TEXT_FIELDS[ $arg ][0] );
			$out[ $arg ] = '' !== $v ? $v : ( is_scalar( $d ) ? (string) $d : '' );
		}
		return $out;
	}

	private static function clean( $arg, $value ) {
		$kind = self::TEXT_FIELDS[ $arg ][1];
		$max  = 'message' === $kind ? 5000 : 500;
		if ( ! is_string( $value ) || strlen( $value ) > $max ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be text of at most %d characters.', esc_html( $arg ), (int) $max ) );
		}
		$settings = Cookie_Notice()->settings;
		if ( 'message' === $kind ) {
			$value = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $value );
			$clean = trim( wp_kses( $value, [
				'a'      => [ 'href' => true, 'target' => true, 'rel' => true ],
				'strong' => [],
				'b'      => [],
				'em'     => [],
				'i'      => [],
				'br'     => [],
				'p'      => [],
			] ) );
			// Then the plugin's own message cleaning, so the stored text is what its admin would store.
			$clean = '' === $clean ? '' : (string) $settings->sanitize_message_text( $arg, $clean );
		} elseif ( 'button' === $kind ) {
			$clean = '' === trim( sanitize_text_field( $value ) ) ? '' : (string) $settings->sanitize_button_text( $arg, $value );
		} else {
			$clean = sanitize_text_field( $value );
		}
		if ( '' === trim( wp_strip_all_tags( $clean ) ) ) {
			throw new Tool_Refusal( 'empty_text', sprintf( '%s cannot be empty: pass the text to show (Cookie Notice would otherwise fall back to its default text). Nothing was changed.', esc_html( $arg ) ) );
		}
		return $clean;
	}

	/** The option keys to write, with the policy link shortcode kept in the message as the plugin keeps it. */
	private static function changes_for( array $g, array $fields ) {
		$changes = [];
		foreach ( $fields as $arg => $value ) {
			self::set_leaf( $changes, self::TEXT_FIELDS[ $arg ][0], $value );
		}
		if ( isset( $changes['message_text'] ) ) {
			$merged = self::merge( array_replace_recursive( (array) Cookie_Notice()->defaults['general'], $g ), $changes );
			$merged = (array) Cookie_Notice()->settings->append_policy_link_shortcode( $merged );
			$changes['message_text'] = (string) $merged['message_text'];
		}
		return $changes;
	}

	private static function write( array $changes ) {
		$cn = Cookie_Notice();
		$cn->settings->store_option_keys( $changes, false );
		if ( method_exists( $cn->settings, 'register_wpml_option_strings' ) ) {
			$cn->settings->register_wpml_option_strings( array_replace_recursive( (array) $cn->defaults['general'], self::stored() ) );
		}
	}

	private static function merge( array $g, array $changes ) {
		return array_replace_recursive( $g, $changes );
	}

	private static function get_leaf( array $data, $path ) {
		foreach ( explode( '.', $path ) as $k ) {
			if ( ! is_array( $data ) || ! array_key_exists( $k, $data ) ) {
				return null;
			}
			$data = $data[ $k ];
		}
		return $data;
	}

	private static function set_leaf( array &$data, $path, $value ) {
		$parts = explode( '.', $path );
		if ( 1 === count( $parts ) ) {
			$data[ $path ] = $value;
			return;
		}
		$data[ $parts[0] ]              = isset( $data[ $parts[0] ] ) && is_array( $data[ $parts[0] ] ) ? $data[ $parts[0] ] : [];
		$data[ $parts[0] ][ $parts[1] ] = $value;
	}

	private static function first_scalar( array $row, array $keys ) {
		foreach ( $keys as $k ) {
			if ( isset( $row[ $k ] ) && is_scalar( $row[ $k ] ) ) {
				return is_int( $row[ $k ] ) ? $row[ $k ] : sanitize_text_field( (string) $row[ $k ] );
			}
		}
		return null;
	}

	private static function dry_run( array $args ) {
		return array_key_exists( 'dry_run', $args ) && CachePlugins::flag( $args, 'dry_run' );
	}
}
