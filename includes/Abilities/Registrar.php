<?php
/**
 * Walks the Royal MCP tool registry and registers every tool as a WordPress
 * ability under the royal-mcp/* namespace on wp_abilities_api_init.
 *
 * Handler code (Server::execute_tool switch) is not touched — this is a
 * translation layer only. Ability callers land in the same handler stack as
 * MCP + REST callers.
 */

namespace Royal_MCP\Abilities;

use Royal_MCP\Abilities\Output_Schemas\Registry as Output_Schemas_Registry;
use Royal_MCP\MCP\Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Registrar {

	const NAMESPACE_PREFIX = 'royal-mcp/';

	/**
	 * Tool-name prefix → short category slug. Categories::category_slug()
	 * composes the full royal-mcp-<short> registered slug.
	 *
	 * Order matters: longer prefixes must come first (royal_mcp_ before wp_).
	 */
	private static function prefix_to_category(): array {
		return array(
			'royal_mcp_' => 'core',
			'wp_'        => 'core',
			'wc_'        => 'woocommerce',
			'elementor_' => 'elementor',
			'fc_'        => 'forgecache',
			'sv_'        => 'sitevault',
			'gp_'        => 'guardpress',
			'rlinks_'    => 'royal-links',
			'rl_'        => 'royal-ledger',
			'acf_'       => 'acf',
			'raif_'      => 'raif',
			'redirection_' => 'redirection',
			'eps301_'      => 'eps-301-redirects',
			'divi_'        => 'divi',
			'yoast_'       => 'yoast',
			'wordfence_'   => 'wordfence',
			'litespeed_'   => 'litespeed',
			'updraftplus_' => 'updraftplus',
			'wpforms_'     => 'wpforms',
			'solid_'       => 'solid-security',
			'cf7_'         => 'contact-form-7',
			'monsterinsights_' => 'monsterinsights',
			'w3tc_'        => 'w3-total-cache',
			'duplicator_'  => 'duplicator',
			'bp_'          => 'buddypress',
			'tablepress_'  => 'tablepress',
			'tec_'         => 'events-calendar',
			'snippets_'    => 'code-snippets',
			'wpcode_'      => 'wpcode',
			'complianz_'   => 'complianz',
			'cookieyes_'   => 'cookie-consent',
			'cookie_notice_' => 'cookie-consent',
			'cptui_'       => 'custom-post-type-ui',
			'relevanssi_'  => 'relevanssi',
			'ninjaforms_'  => 'ninja-forms',
			'fluentform_'  => 'fluent-forms',
			'formforge_'   => 'formforge',
			'rafp_'        => 'royal-affiliate',
			'mailpoet_'    => 'mailpoet',
			'image_optimisation_' => 'image-optimisation',
			'rsssl_'       => 'really-simple-security',
			'wpo_'         => 'wp-optimize',
			'wpmailsmtp_'  => 'wpmailsmtp',
			'jetengine_'   => 'jetengine',
			'fluentsmtp_'  => 'fluentsmtp',
			'mc4wp_'       => 'mc4wp',
			'akismet_'     => 'akismet',
			'antispambee_' => 'antispam-bee',
			'llar_' => 'limit-login-attempts',
			'loginizer_' => 'loginizer',
			'aios_' => 'all-in-one-security',
			'forminator_' => 'forminator',
			'sg_security_' => 'siteground-security',
			'sucuri_' => 'sucuri',
			'siteguard_' => 'siteguard',
			'cfdb7_' => 'cfdb7',
			'metform_' => 'metform',
			'sureforms_' => 'sureforms',
			'formidable_' => 'formidable',
			'bebuilder_' => 'bebuilder',
			'simplehistory_' => 'simple-history',
			'disable_comments_' => 'disable-comments',
			'wpstatistics_' => 'wp-statistics',
			'easywpsmtp_' => 'easywpsmtp',
			'gosmtp_' => 'gosmtp',
			'postsmtp_' => 'postsmtp',
			'wpal_' => 'wp-activity-log',
			'wprocket_'    => 'cache-plugins',
			'wpfc_'        => 'cache-plugins',
			'wpsc_'        => 'cache-plugins',
			'speedycache_' => 'cache-plugins',
			'sgo_'         => 'cache-plugins',
			'autoptimize_' => 'cache-plugins',
			'redis_'       => 'cache-plugins',
			'breeze_'      => 'cache-plugins',
		);
	}

	/**
	 * Fires on wp_abilities_api_init at default priority 10, after Categories::register
	 * (which runs on wp_abilities_api_categories_init).
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		// A REST request whose route cannot read these abilities does not build them.
		if ( self::skips_this_request() ) {
			self::$skipped = true;
			return;
		}
		add_filter( 'wp_ability_normalize_input', array( self::class, 'empty_input_for_no_argument_tools' ), 10, 3 );
		$server = new Server();
		// A tool filter that fails must not take the site down with it: abilities are then not registered in this request.
		try {
			$tools = $server->get_all_tools();
		} catch ( \Throwable $e ) {
			return;
		}
		foreach ( $tools as $tool ) {
			if ( ! is_array( $tool ) || empty( $tool['name'] ) || empty( $tool['description'] ) ) {
				continue;
			}
			// One tool that cannot be registered (a missing class in an
			// integration, an invalid schema) must not stop the others.
			try {
				self::register_one( $tool );
			} catch ( \Throwable $e ) {
				continue;
			}
		}
	}

	/** Whether this request left registration out (see skips_this_request()). */
	private static $skipped = false;

	/**
	 * True for a REST request whose route cannot read Royal MCP's abilities, so they are not
	 * built for it: Royal MCP's own routes (they serve tools from the server's list) and
	 * routes of other plugins and of core (a cart, a form, the block editor). The abilities
	 * REST API, MCP Adapter servers and the REST index still get them; the
	 * royal_mcp_register_abilities_for_route filter can add a route. The route is read from
	 * the parsed request, so it holds for every permalink setting. Requests that are not
	 * REST requests, WP-CLI included, answer false and abilities are registered.
	 *
	 * @return bool
	 */
	public static function skips_this_request(): bool {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? $GLOBALS['wp']->query_vars['rest_route'] : null;
		if ( ! is_string( $route ) ) {
			return false;
		}
		$path = strtolower( '/' . trim( $route, '/' ) . '/' );
		if ( 0 === strpos( $path, '/royal-mcp/v1/' ) ) {
			return true;
		}
		$uses = '//' === $path;
		foreach ( array( '/wp-abilities/', '/mcp/', '/royal-mcp-server/' ) as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				$uses = true;
				break;
			}
		}
		/**
		 * Whether a REST request for this route registers Royal MCP's abilities.
		 *
		 * @param bool   $uses  True for the abilities REST API, MCP Adapter server routes and the REST index.
		 * @param string $route The requested route.
		 */
		return ! (bool) apply_filters( 'royal_mcp_register_abilities_for_route', $uses, $route );
	}

	/**
	 * How many abilities Royal MCP registers on this site: read from the registry,
	 * or counted from the tool list when this request left registration out.
	 *
	 * @return int
	 */
	public static function registered_count(): int {
		$count = 0;
		// Reading the registry first lets it start, which is when this request decides to register or not.
		$all = function_exists( 'wp_get_abilities' ) ? (array) wp_get_abilities() : array();
		if ( self::$skipped ) {
			try {
				$tools = ( new Server() )->get_all_tools();
			} catch ( \Throwable $e ) {
				return 0;
			}
			foreach ( (array) $tools as $tool ) {
				if ( is_array( $tool ) && ! empty( $tool['name'] ) && ! empty( $tool['description'] ) ) {
					++$count;
				}
			}
			return $count;
		}
		foreach ( $all as $ability ) {
			if ( is_object( $ability ) && method_exists( $ability, 'get_name' ) && 0 === strpos( (string) $ability->get_name(), 'royal-mcp/' ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * A call with no input to one of our tools that takes no arguments runs with
	 * an empty object, so it does not fail the object schema.
	 *
	 * @param mixed       $input        Input after core's defaults.
	 * @param string      $ability_name Ability name.
	 * @param \WP_Ability $ability      Ability, when core passes it.
	 * @return mixed
	 */
	public static function empty_input_for_no_argument_tools( $input, $ability_name = '', $ability = null ) {
		if ( null !== $input || 0 !== strpos( (string) $ability_name, 'royal-mcp/' ) || ! $ability instanceof \WP_Ability ) {
			return $input;
		}
		$schema = $ability->get_input_schema();
		return is_array( $schema ) && empty( $schema['properties'] ) ? array() : $input;
	}

	private static function register_one( array $tool ): void {
		$tool_name       = (string) $tool['name'];
		$ability_name    = self::transform_name( $tool_name );
		$category        = Categories::category_slug( self::dispatch_category( $tool_name ) );
		$label           = self::derive_label( $tool_name );
		$description     = self::prefix_description( (string) $tool['description'] );
		$input_schema    = isset( $tool['inputSchema'] ) && is_array( $tool['inputSchema'] ) ? $tool['inputSchema'] : array();

		$args = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => $category,
			'execute_callback'    => self::build_execute_callback( $tool_name ),
			'permission_callback' => self::build_permission_callback( $tool_name ),
			'meta'                => Meta_Config::ability_meta( Server::annotations_for( $tool_name ) ),
		);

		// A tool without arguments is registered as a plain object schema: clients
		// see {"type":"object"}, any object input validates, and core's validator
		// never meets an empty properties object.
		if ( empty( (array) ( $input_schema['properties'] ?? array() ) ) ) {
			$input_schema = array( 'type' => 'object' );
			// WordPress before 7.1 has no input filter; a schema default gives a
			// call with no input the same empty object there.
			if ( version_compare( (string) get_bloginfo( 'version' ), '7.1', '<' ) ) {
				$input_schema['default'] = new \stdClass();
			}
		}
		// A read is run over GET, often with no input at all; WordPress validates
		// the input before the permission check, so a tool whose arguments are all
		// optional gets an empty object as its default input.
		if ( empty( $input_schema['required'] ) && ! array_key_exists( 'default', $input_schema ) ) {
			$input_schema['default'] = new \stdClass();
		}
		$args['input_schema'] = $input_schema;

		// output_schema is also optional — Registry returns null for tools without
		// a mapped schema, and WP core skips validate_output() when unset.
		// Only for reads: WordPress validates the output after the callback ran, so
		// a schema mismatch on a write would report an error for a change already made.
		$output_schema = ! empty( Server::annotations_for( $tool_name )['readOnlyHint'] ) ? Output_Schemas_Registry::get_for_tool( $tool_name ) : null;
		if ( is_array( $output_schema ) ) {
			$args['output_schema'] = $output_schema;
		}

		wp_register_ability( $ability_name, $args );
	}

	/**
	 * Transform tool name (underscored, e.g. wp_get_posts) into ability name
	 * (dashed, prefixed with royal-mcp/, e.g. royal-mcp/wp-get-posts).
	 *
	 * Strips the royal_mcp_ prefix from Royal-MCP-native tool names so the ability
	 * name reads "royal-mcp/connection-health" instead of the doubled "royal-mcp/royal-mcp-connection-health".
	 */
	public static function transform_name( string $tool_name ): string {
		if ( strpos( $tool_name, 'royal_mcp_' ) === 0 ) {
			$tool_name = substr( $tool_name, strlen( 'royal_mcp_' ) );
		}
		return self::NAMESPACE_PREFIX . str_replace( '_', '-', $tool_name );
	}

	/**
	 * Derive a human-readable label from the tool name. Simple title-case pass —
	 * a per-tool override map can be layered on later if labels need polishing.
	 */
	public static function derive_label( string $tool_name ): string {
		return ucwords( str_replace( '_', ' ', $tool_name ) );
	}

	/**
	 * Resolve tool-name prefix to a short category slug (unprefixed).
	 * Falls back to 'core' for names that don't match any known prefix.
	 */
	public static function dispatch_category( string $tool_name ): string {
		// These share a prefix with tools other plugins add, so they are matched by their whole name.
		$exact = array(
			'ai1wm_get_backup_status'        => 'backup-status',
			'wpvivid_get_backup_status'      => 'backup-status',
			'jetpack_get_backup_status'      => 'backup-status',
			'jetpack_get_stats'              => 'jetpack',
			'jetpack_list_modules'           => 'jetpack',
			'jetpack_set_module'             => 'jetpack',
			'backwpup_get_backup_status'     => 'backup-status',
			'backuply_get_backup_status'     => 'backup-status',
			'rankmath_get_post_score'        => 'seo-reads',
			'rankmath_get_404_logs'          => 'seo-reads',
			'seobolt_get_search_performance' => 'seo-reads',
		);
		if ( isset( $exact[ $tool_name ] ) ) {
			return $exact[ $tool_name ];
		}
		foreach ( self::prefix_to_category() as $prefix => $short_slug ) {
			if ( strpos( $tool_name, $prefix ) === 0 ) {
				return $short_slug;
			}
		}
		return 'core';
	}

	/**
	 * Prepend "Royal MCP:" identifier so users can identify origin at a glance
	 * in adapter listings. Idempotent — already-prefixed descriptions are unchanged.
	 */
	private static function prefix_description( string $description ): string {
		if ( strpos( $description, 'Royal MCP:' ) === 0 ) {
			return $description;
		}
		return 'Royal MCP: ' . $description;
	}

	/**
	 * Build a closure that routes an ability call to Server::invoke().
	 *
	 * WP_Error is returned on thrown Exceptions so the WP core ability layer
	 * surfaces a well-formed error to the caller instead of a fatal.
	 */
	private static function build_execute_callback( string $tool_name ): callable {
		return static function ( $input = null ) use ( $tool_name ) {
			$args = is_array( $input ) ? $input : array();
			try {
				$server = new Server();
				return self::mark_untrusted( $tool_name, self::to_ability_result( $server->invoke( $tool_name, $args, 'abilities' ) ) );
			} catch ( \Throwable $e ) {
				// Messages are plain text here; the REST layer encodes them. A refusal or a
				// missing item is the caller's request (400); a PHP error is the site's (500).
				if ( $e instanceof \Exception && 403 === $e->getCode() && 0 === strpos( $e->getMessage(), 'This Application Password is blocked from Royal MCP.' ) ) {
					return new \WP_Error( 'royal_mcp_app_password_blocked', $e->getMessage(), array( 'status' => 403 ) );
				}
				if ( $e instanceof \Exception && 429 === $e->getCode() && 0 === strpos( $e->getMessage(), 'Rate limit exceeded.' ) ) {
					return new \WP_Error( 'royal_mcp_rate_limited', wp_strip_all_tags( \Royal_MCP\MCP\Support\Secret_Scrubber::scrub_text( $e->getMessage() ) ), array( 'status' => 429 ) );
				}
				if ( ! $e instanceof \Exception || $e instanceof \ErrorException ) {
					// A PHP error's message names files and lines on the server: keep it
					// in the error log and give the caller a plain sentence.
					error_log( sprintf( 'Royal MCP ability %s failed: %s: %s in %s:%d', $tool_name, get_class( $e ), $e->getMessage(), $e->getFile(), $e->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- server-side record of a failed call
					return new \WP_Error( 'royal_mcp_ability_exception', 'The tool could not be run.', array( 'status' => 500 ) );
				}
				return new \WP_Error( 'royal_mcp_ability_exception', wp_strip_all_tags( \Royal_MCP\MCP\Support\Secret_Scrubber::scrub_text( $e->getMessage() ) ), array( 'status' => 400 ) );
			}
		};
	}

	/**
	 * Shape a tool result for the abilities layer: a tool error becomes a
	 * WP_Error (callers only treat WP_Error as a failure), a result envelope
	 * becomes its structured content (undo token and summary included), and
	 * text that is not valid UTF-8 is cleaned so encoding the answer cannot fail.
	 *
	 * @param mixed $result Tool result.
	 * @return mixed
	 */
	/**
	 * An ability reply that carries visitor-written text says so in an untrusted key, the same
	 * sentence the MCP route puts in its reply. A plain list stays a list: its tool's description
	 * carries the sentence.
	 */
	public static function mark_untrusted( $tool_name, $result ) {
		$sentence = \Royal_MCP\MCP\Support\Untrusted_Text::sentence( (string) $tool_name );
		if ( '' === $sentence || ! is_array( $result ) || ( $result && array_keys( $result ) === range( 0, count( $result ) - 1 ) ) ) {
			return $result;
		}
		$result['untrusted'] = $sentence;
		return $result;
	}

	public static function to_ability_result( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$clean = static function ( $value ) {
			return is_string( $value ) ? wp_check_invalid_utf8( $value, true ) : $value;
		};
		if ( is_array( $result ) && isset( $result['content'] ) && is_array( $result['content'] ) && array_key_exists( 'isError', $result ) ) {
			$text = (string) ( $result['content'][0]['text'] ?? '' );
			if ( ! empty( $result['isError'] ) ) {
				// The tool's own fields go under details: a field named status would
				// otherwise be read as the HTTP status of the reply.
				return new \WP_Error( 'royal_mcp_tool_error', $clean( '' !== $text ? $text : 'The tool reported an error.' ), array( 'status' => 400, 'details' => map_deep( (array) ( $result['structuredContent'] ?? [] ), $clean ) ) );
			}
			$struct = is_array( $result['structuredContent'] ?? null ) ? $result['structuredContent'] : [];
			if ( ! isset( $struct['summary'] ) && '' !== $text && empty( $struct ) ) {
				$struct['summary'] = $text;
			}
			// A skill is its text; this route returns the structured part only.
			if ( '' !== $text && isset( $struct['skill'], $struct['sections'] ) && ! isset( $struct['text'] ) ) {
				$struct['text'] = $text;
			}
			return map_deep( $struct, $clean );
		}
		return is_array( $result ) || is_object( $result ) ? map_deep( $result, $clean ) : $clean( $result );
	}

	/**
	 * Coarse per-tool cap gate. {@see Tool_Capabilities::for_tool()} resolves
	 * the required capability from the override map + prefix/verb heuristic.
	 *
	 * Fine-grained per-object caps (read_post, edit_post, etc.) still fire inside
	 * Server::execute_tool() — this outer gate only stops callers who could never
	 * legitimately use the tool at all.
	 */
	private static function build_permission_callback( string $tool_name ): callable {
		$cap = Tool_Capabilities::for_tool( $tool_name );
		return static function () use ( $cap ): bool {
			// Who may use tools outside the Royal MCP endpoint is the site owner's
			// choice (Settings, default administrators); the tool's own
			// capability applies on top.
			return \Royal_MCP\MCP\Support\Route_Roles::outside_allowed() && current_user_can( $cap );
		};
	}
}
