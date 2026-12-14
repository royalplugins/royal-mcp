<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Undo_Store;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Disable Comments: where comments are switched off, the plugin's settings,
 * and one write: the comment mode (everywhere, chosen post types, or off),
 * with dry run and undo.
 *
 * Reads use the plugin's own getters. Writes go through the plugin's own
 * settings import (export, diff, merge onto the stored row, page cache purge),
 * so a change is stored exactly as the plugin's own screen would store it.
 * While the plugin is network-activated on a multisite network the settings
 * live in the network admin, and changes here are refused.
 */
class DisableComments {

	const TOOL_ARGS = [
		'disable_comments_status'   => [],
		'disable_comments_get_settings' => [],
		'disable_comments_set_mode'     => [ 'mode', 'post_types', 'dry_run' ],
	];

	/** Settings the comment mode writes. */
	const MODE_KEYS = [ 'remove_everywhere', 'disabled_post_types', 'extra_post_types' ];

	public static function is_available() {
		return defined( 'DC_VERSION' ) && class_exists( '\Disable_Comments' ) && method_exists( '\Disable_Comments', 'get_instance' );
	}

	/** The plugin's running instance. */
	public static function instance() {
		return \Disable_Comments::get_instance();
	}

	public static function get_tools() {
		$no_args = [ 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false ];
		return [
			[
				'name'        => 'disable_comments_status',
				'description' => 'Where Disable Comments switches comments off: the mode (all, some post types, none), whether comments are off everywhere (an "enable" rule or an open post type makes this false), the post types closed and the ones that exist, comment types kept open (allowlist) or closed on their own, whether the REST API and XML-RPC comment routes are blocked, role exclusions, conditional rules, auto-close days, WooCommerce review state and network activation. Read-only.',
				'inputSchema' => $no_args,
			],
			[
				'name'        => 'disable_comments_get_settings',
				'description' => 'Disable Comments settings as the plugin exports them (the same fields as its own export file), plus the count of blocked comment attempts by route since counting began. Read-only.',
				'inputSchema' => $no_args,
			],
			[
				'name'        => 'disable_comments_set_mode',
				'description' => 'Switch comments off everywhere, only on chosen post types, or back on, through Disable Comments\' own settings (stored as its settings screen stores them; page caches are cleared). mode everywhere closes comments on every post type, including ones registered later; post_types closes them only on the post_types given (the list replaces the current one); off reopens comments on every post type. Other settings (comment type lists, role exclusions, REST and XML-RPC blocking, rules) are not touched. Existing comments are not deleted. dry_run true shows the planned change and changes nothing. The reply has an undo token; undo is refused when the mode was changed again since. Refused while the plugin is network-activated (change it in the network admin). Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'required'             => [ 'mode' ],
					'additionalProperties' => false,
					'properties'           => [
						'mode'       => [ 'type' => 'string', 'enum' => [ 'everywhere', 'post_types', 'off' ], 'description' => 'everywhere, post_types or off.' ],
						'post_types' => [ 'type' => 'array', 'items' => [ 'type' => 'string', 'maxLength' => 20 ], 'maxItems' => 50, 'description' => 'With mode post_types: the post type slugs to close comments on (see available_post_types in disable_comments_status).' ],
						'dry_run'    => [ 'type' => 'boolean', 'description' => 'true returns the planned change and changes nothing (no undo token). Default false.' ],
					],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// The capability check comes first, so callers who could never use these
		// tools are not told whether Disable Comments is installed.
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to use Disable Comments tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Disable Comments is not active' );
		}
		if ( ! isset( self::TOOL_ARGS[ $name ] ) ) {
			throw new \Exception( 'Unknown Disable Comments tool: ' . esc_html( (string) $name ) );
		}
		$args = is_array( $args ) ? $args : [];
		CachePlugins::check_args( $args, self::TOOL_ARGS[ $name ] );
		switch ( $name ) {
			case 'disable_comments_status':
				return self::status();
			case 'disable_comments_get_settings':
				return self::settings();
			default:
				return self::set_mode( $args );
		}
	}

	// ============ Reads ============

	/** Calls a getter of the plugin when this version has it. */
	private static function call( $method, array $params = [], $fallback = null ) {
		$dc = self::instance();
		return method_exists( $dc, $method ) ? call_user_func_array( [ $dc, $method ], $params ) : $fallback;
	}

	public static function status() {
		$dc        = self::instance();
		$available = self::call( 'get_all_post_types', [], [] );
		$available = is_array( $available ) ? array_values( array_map( 'strval', array_keys( $available ) ) ) : [];
		$everywhere_set = (bool) self::call( 'is_remove_everywhere_configured', [], false );
		$all_closed     = $everywhere_set || (bool) self::call( 'is_every_comment_capable_type_disabled', [], false );
		$off_everywhere = $all_closed && ! (bool) self::call( 'has_enable_conditional_rules', [], false );
		if ( $off_everywhere ) {
			$disabled = $available;
		} else {
			$disabled = self::call( 'get_disabled_post_types_registered', [], null );
			if ( ! is_array( $disabled ) ) {
				$disabled = array_values( array_intersect( (array) self::call( 'get_disabled_post_types', [], [] ), $available ) );
			}
		}
		$endpoints = (array) self::call( 'get_endpoint_blocking_state', [], [] );
		$roles     = (array) self::call( 'get_role_exclusion_state', [], [] );
		$reviews   = (array) self::call( 'get_product_review_status', [], [] );
		$mode      = $everywhere_set ? 'all' : (string) self::call( 'get_current_comment_status', [], '' );
		return [
			'mode'                         => $mode,
			'comments_disabled_everywhere' => $off_everywhere,
			'disabled_post_types'          => array_values( array_map( 'strval', (array) $disabled ) ),
			'available_post_types'         => $available,
			'allowed_comment_types'        => array_values( array_map( 'strval', (array) self::call( 'get_allowed_comment_types_list', [], [] ) ) ),
			'blocked_comment_types'        => array_values( array_map( 'strval', (array) self::call( 'get_blocked_comment_types_list', [], [] ) ) ),
			'rest_api_comments_blocked'    => ! empty( $endpoints['rest'] ),
			'xmlrpc_comments_blocked'      => ! empty( $endpoints['xmlrpc'] ),
			'role_exclusion_enabled'       => ! empty( $roles['enabled'] ),
			'conditional_rules_enabled'    => (bool) self::call( 'has_conditional_rules', [], false ),
			'conditional_rules_count'      => count( (array) self::call( 'get_conditional_rules', [], [] ) ),
			'auto_close_days'              => (int) self::call( 'get_auto_close_days', [], 0 ),
			'woocommerce_active'           => ! empty( $reviews['woocommerce_active'] ),
			'product_reviews_disabled'     => ! empty( $reviews['reviews_disabled'] ),
			'network_active'               => self::network_managed(),
			'changes_allowed_here'         => ! self::network_managed() && self::can_import(),
			'plugin_version'               => (string) DC_VERSION,
		];
	}

	private static function settings() {
		$out = [
			'plugin_version' => (string) DC_VERSION,
			'network_active' => self::network_managed(),
			'settings'       => self::export(),
		];
		$stats = self::call( 'get_blocked_stats', [], null );
		if ( is_array( $stats ) ) {
			$out['blocked_attempts'] = [
				'since'    => ! empty( $stats['since'] ) ? gmdate( 'c', (int) $stats['since'] ) : null,
				'by_route' => array_map( 'intval', (array) ( $stats['counts'] ?? [] ) ),
				'total'    => (int) ( $stats['total'] ?? 0 ),
			];
		}
		return $out;
	}

	// ============ Shared with the Pro tools ============

	/** Whether the settings are managed in the network admin (network activation). */
	public static function network_managed() {
		return is_multisite() && ! empty( self::instance()->networkactive );
	}

	/** Whether this version of the plugin has the settings export and import the writes use. */
	public static function can_import() {
		$dc = self::instance();
		return method_exists( $dc, 'export_settings' ) && method_exists( $dc, 'import_settings' );
	}

	/**
	 * Whether this site has no settings of its own and follows the network's
	 * (multisite, network setting on, nothing saved for this site yet). A write
	 * here would give the site its own settings and stop it following the network.
	 */
	public static function inherits_network_options( $multisite = null ) {
		if ( ! ( null === $multisite ? is_multisite() : (bool) $multisite ) || '1' !== (string) self::instance()->sitewide_settings ) {
			return false;
		}
		$own = get_option( 'disable_comments_options', [] );
		return ! is_array( $own ) || empty( $own ) || empty( $own['settings_saved'] );
	}

	/** Refuses a change while one cannot be stored for this site. */
	public static function require_writable() {
		if ( self::network_managed() ) {
			throw new Tool_Refusal( 'network_managed', 'Disable Comments is network-activated on this multisite network, so its settings are managed in the network admin. Change them there. Nothing was changed.' );
		}
		if ( self::inherits_network_options() ) {
			throw new Tool_Refusal( 'network_managed', 'This site follows the network\'s Disable Comments settings. A change here would give it settings of its own and stop it following the network. Change the network settings, or save this site\'s own settings once in wp-admin first. Nothing was changed.' );
		}
		if ( ! self::can_import() ) {
			throw new Tool_Refusal( 'plugin_too_old', 'This version of Disable Comments has no settings import. Update Disable Comments (2.9 or later) to change its settings here. Nothing was changed.' );
		}
	}

	/** The plugin's portable settings for this site. */
	public static function export() {
		if ( ! self::can_import() ) {
			return null;
		}
		$exp = self::instance()->export_settings( false );
		return is_array( $exp ) && isset( $exp['settings'] ) && is_array( $exp['settings'] ) ? $exp['settings'] : [];
	}

	/** Only the given keys of the current settings. */
	public static function values( array $keys ) {
		$all = (array) self::export();
		$out = [];
		foreach ( $keys as $k ) {
			$out[ $k ] = $all[ $k ] ?? null;
		}
		return $out;
	}

	/**
	 * Stores settings through the plugin's import. Dry run returns the plugin's diff only.
	 *
	 * @return array { changes: key => {from, to}, unknown_post_types: string[], applied: bool }
	 */
	public static function import( array $settings, $dry_run ) {
		$res = self::instance()->import_settings( [ 'schema_version' => 1, 'settings' => $settings ], (bool) $dry_run, false );
		if ( is_wp_error( $res ) ) {
			throw new Tool_Refusal( 'not_stored', 'Disable Comments refused the change: ' . $res->get_error_message() . ' Nothing was changed.' );
		}
		return [
			'changes'            => isset( $res['changes'] ) && is_array( $res['changes'] ) ? $res['changes'] : [],
			'unknown_post_types' => array_values( array_map( 'strval', (array) ( $res['unknown_post_types'] ?? [] ) ) ),
			'applied'            => ! empty( $res['applied'] ),
		];
	}

	/** One stored value in a form that compares across types and list order. */
	private static function norm( $v ) {
		if ( is_array( $v ) ) {
			$v = array_map( 'strval', array_values( $v ) );
			sort( $v );
			return $v;
		}
		if ( is_bool( $v ) || null === $v ) {
			return (int) $v;
		}
		return is_numeric( $v ) ? (int) $v : (string) $v;
	}

	/** Keys whose stored value is not the one asked for, read back after a write. */
	public static function not_applied( array $wanted ) {
		$now = self::values( array_keys( $wanted ) );
		$out = [];
		foreach ( $wanted as $k => $v ) {
			if ( self::norm( $now[ $k ] ?? null ) !== self::norm( $v ) ) {
				$out[] = (string) $k;
			}
		}
		return $out;
	}

	/**
	 * Puts back the prior values of the keys a change wrote, refused when any of
	 * them changed since the change. Returns the keys that did not come back.
	 */
	public static function restore( array $prior, array $applied ) {
		self::require_writable();
		$keys = array_values( array_intersect( array_keys( $applied ), array_keys( $prior ) ) );
		if ( ! $keys ) {
			throw new \Exception( 'The undo token holds no settings. Nothing was changed.' );
		}
		if ( self::values( $keys ) != array_intersect_key( $applied, array_flip( $keys ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- lists compare by value; types already normalised by the plugin
			throw new Tool_Refusal( 'edited_since_write', 'Cannot undo: these Disable Comments settings were changed again after the tracked change. Nothing was changed.' );
		}
		$want = array_intersect_key( $prior, array_flip( $keys ) );
		self::import( $want, false );
		return self::not_applied( $want );
	}

	// ============ Write ============

	private static function set_mode( array $args ) {
		self::require_writable();
		$mode = is_string( $args['mode'] ?? null ) ? $args['mode'] : '';
		if ( ! in_array( $mode, [ 'everywhere', 'post_types', 'off' ], true ) ) {
			throw new Tool_Refusal( 'invalid_argument', 'mode must be everywhere, post_types or off.' );
		}
		$available = array_keys( (array) self::call( 'get_all_post_types', [], [] ) );
		$requested = [];
		if ( array_key_exists( 'post_types', $args ) ) {
			if ( 'post_types' !== $mode ) {
				throw new Tool_Refusal( 'invalid_argument', 'post_types is only used with mode post_types.' );
			}
			if ( ! is_array( $args['post_types'] ) || count( $args['post_types'] ) > 50 ) {
				throw new Tool_Refusal( 'invalid_argument', 'post_types must be a list of up to 50 post type slugs.' );
			}
			foreach ( $args['post_types'] as $slug ) {
				if ( ! is_string( $slug ) || sanitize_key( $slug ) !== $slug || '' === $slug ) {
					throw new Tool_Refusal( 'invalid_argument', 'post_types must hold post type slugs (lower-case letters, numbers, - and _).' );
				}
				$requested[] = $slug;
			}
			$requested = array_values( array_unique( $requested ) );
		}
		if ( 'post_types' === $mode ) {
			if ( ! $requested ) {
				throw new Tool_Refusal( 'invalid_argument', 'mode post_types needs post_types (at least one slug). To reopen comments everywhere use mode off.' );
			}
			$unknown = array_values( array_diff( $requested, $available ) );
			if ( $unknown ) {
				throw new Tool_Refusal( 'unknown_post_type', sprintf( 'Not a post type on this site: %s. Available: %s. Nothing was changed.', implode( ', ', $unknown ), implode( ', ', $available ) ) );
			}
		}
		if ( 'everywhere' === $mode ) {
			$settings = [ 'remove_everywhere' => true, 'disabled_post_types' => array_values( $available ), 'extra_post_types' => [] ];
		} elseif ( 'off' === $mode ) {
			$settings = [ 'remove_everywhere' => false, 'disabled_post_types' => [], 'extra_post_types' => [] ];
		} else {
			$settings = [ 'remove_everywhere' => false, 'disabled_post_types' => $requested, 'extra_post_types' => [] ];
		}
		return self::write( 'disable_comments_set_mode', $settings, self::dry_run( $args ), sprintf( 'Set the Disable Comments mode to %s', $mode ), sprintf( 'Restore the Disable Comments mode (was changed to %s)', $mode ) );
	}

	/** Shared write path: diff, store, read back, undo token. */
	public static function write( $op, array $settings, $dry_run, $label, $undo_summary ) {
		$keys   = array_keys( $settings );
		$before = self::values( $keys );
		$plan   = self::import( $settings, true );
		if ( $dry_run ) {
			return Envelope::success(
				sprintf( '[dry-run] %s: %d setting(s) would change. Nothing was changed.', $label, count( $plan['changes'] ) ),
				[ 'dry_run' => true, 'changed' => [] !== $plan['changes'], 'changes' => $plan['changes'], 'before' => $before ]
			);
		}
		if ( [] === $plan['changes'] ) {
			return Envelope::success( 'Disable Comments already has these settings; nothing changed.', [ 'dry_run' => false, 'changed' => false, 'settings' => $before ] );
		}
		self::import( $settings, false );
		$after   = self::values( $keys );
		$missing = self::not_applied( $settings );
		if ( $after == $before ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- lists compare by value
			throw new Tool_Refusal( 'not_stored', 'Disable Comments did not store the change. Nothing was changed.' );
		}
		$undo = Undo_Store::store( [
			'op'           => $op,
			'summary'      => $undo_summary,
			'target'       => [ 'keys' => $keys ],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after ],
		] );
		$struct = [ 'dry_run' => false, 'changed' => true, 'changes' => $plan['changes'], 'before' => $before, 'after' => $after ];
		if ( $missing ) {
			$struct['partial']     = true;
			$struct['not_applied'] = $missing;
			return Envelope::success(
				sprintf( 'Partly done: %s, but Disable Comments did not keep %s as asked. Check its settings screen. Existing comments were not deleted.', $label, implode( ', ', $missing ) ),
				$struct,
				$undo ?: null
			);
		}
		return Envelope::success(
			sprintf( '%s. Page caches were cleared by Disable Comments; a CDN may need clearing too. Existing comments were not deleted.', $label ),
			$struct,
			$undo ?: null
		);
	}

	/** Undo of disable_comments_set_mode; refused when the settings changed since. */
	public static function undo( array $snapshot ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to change Disable Comments settings.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Disable Comments is no longer active, so this change cannot be undone.' );
		}
		$pre     = (array) ( $snapshot['pre_op_state'] ?? [] );
		$prior   = array_intersect_key( (array) ( $pre['prior_values'] ?? [] ), array_flip( self::MODE_KEYS ) );
		$applied = array_intersect_key( (array) ( $pre['applied_values'] ?? [] ), array_flip( self::MODE_KEYS ) );
		$missing = self::restore( $prior, $applied );
		if ( $missing ) {
			return Envelope::success(
				sprintf( 'Partly restored: Disable Comments did not take back %s (for example a post type that is no longer registered). Check its settings screen.', implode( ', ', $missing ) ),
				[ 'undone' => true, 'partial' => true, 'not_applied' => $missing, 'op' => (string) ( $snapshot['op'] ?? '' ) ]
			);
		}
		return Envelope::success( 'Restored the Disable Comments mode.', [ 'undone' => true, 'op' => (string) ( $snapshot['op'] ?? '' ) ] );
	}

	private static function dry_run( array $args ) {
		return array_key_exists( 'dry_run', $args ) && CachePlugins::flag( $args, 'dry_run' );
	}
}
