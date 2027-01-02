<?php
/**
 * Royal MCP — Divi integration.
 *
 * Free-tier Divi tooling:
 *
 *   divi_get_page_format        Detect D4/D5/mixed/not_divi + compat modules
 *                                + optional builder_session probe.
 *   divi_validate_layout        Structural validation of D4 shortcodes +
 *                                D5 block nesting, dual-input (post_id or
 *                                raw_content).
 *   divi_get_page_outline       Normalized Section > Row > Column > Module
 *                                tree, same shape for D4 and D5.
 *   divi_list_local_templates   Enumerate et_pb_layout library items.
 *   divi_library_get            Fetch a single library entry with format meta.
 *   divi_replace_text           Dual-format text substitution write tool.
 *   divi_clone_page             Dual-format post duplication with meta
 *                                preservation + fresh D5 clientIds.
 *   divi_replace_image          Dual-format bulk image URL swap.
 *   divi_import_template        Apply library entry to target page
 *                                (merge or replace).
 *
 * Safety helpers are named to match the sibling Pro implementation
 * (Royal_MCP_Pro\Integrations\Divi) so Pro's Divi tools can share the
 * same helper surface when the two coexist. `Divi_Safety` lives in its
 * own top-level file (Royal_MCP\Divi_Safety) mirroring Pro's placement.
 */

namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Builder_Safety;
use Royal_MCP\MCP\Undo_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Divi {

	/**
	 * Lowest Divi builder version this integration is tested against.
	 * Below this, reads still work but write tools surface a caveat.
	 */
	const MIN_SUPPORTED_VERSION = '4.0.0';

	/** Lowest Divi 5 version validated. */
	const MIN_D5_VERSION = '5.0.0';

	/** Post meta keys copied from source → clone. */
	const CLONE_META_KEYS = [
		'_et_pb_use_builder',
		'_et_pb_page_layout',
		'_et_pb_side_nav',
		'_et_pb_show_title',
		'_et_pb_post_hide_nav',
		'_et_pb_old_content',
		'_et_pb_ab_bounce_rate_limit',
		'_et_pb_ab_stats_refresh_interval',
		'_et_pb_ab_current_shortcode',
		'_et_pb_ab_subjects',
		'_et_pb_ab_goal_module',
		'_et_pb_enable_ab_testing',
		'_et_pb_first_image',
		'_et_pb_truncate_post_date',
		'_et_pb_truncate_post',
		'_et_pb_builder_version',
	];

	/** Backup meta key stamped by divi_import_template. */
	const BACKUP_META_KEY_PREFIX = '_royal_mcp_divi_backup_';

	/** Alternate backup key prefix, still recognised and removed. */
	const LEGACY_BACKUP_META_KEY_PREFIX = '_royal_mcp_pro_divi_backup_';

	/** Work left for the dynamic-token scan during one replace call; null outside one. */
	private static $scan_budget = null;

	/**
	 * The same markers with the module or block name they open, for comparing a page's
	 * structure before and after a text change marker by marker.
	 */
	const STRUCTURE_PATTERNS = [
		'[et_pb_'    => '/\[\/?et_pb_[a-z0-9_]*/i',
		'<!-- wp:'   => '/<!--\s*\/?\s*wp:[a-z0-9_\/-]*/i',
		'@ET-DC@'    => '/@ET-DC@/i',
		'$variable(' => '/\$variable\s*\(/i',
	];

	/** Builder markup and dynamic-content tokens, as Divi and the block parser read them. */
	const MARKUP_PATTERNS = [
		'[et_pb_'    => '/\[\/?et_pb_/i',
		'<!-- wp:'   => '/<!--\s*\/?\s*wp:/i',
		'@ET-DC@'    => '/@ET-DC@/i',
		'$variable(' => '/\$variable\s*\(/i',
	];

	/**
	 * Per-tool minimum-version map. Every Divi tool that ships should have
	 * an entry so callers can pre-check compatibility via get_version_support().
	 */
	const TOOL_VERSION_MAP = [
		'divi_get_page_format'      => [ 'min_version' => '4.0.0' ],
		'divi_validate_layout'      => [ 'min_version' => '4.0.0' ],
		'divi_get_page_outline'     => [ 'min_version' => '4.0.0' ],
		'divi_list_local_templates' => [ 'min_version' => '4.0.0' ],
		'divi_library_get'          => [ 'min_version' => '4.0.0' ],
		'divi_replace_text'         => [ 'min_version' => '4.0.0' ],
		'divi_clone_page'           => [ 'min_version' => '4.0.0' ],
		'divi_replace_image'        => [ 'min_version' => '4.0.0' ],
		'divi_import_template'      => [ 'min_version' => '4.0.0' ],
	];

	// ----------------------------------------------------------------------
	// Environment detection
	// ----------------------------------------------------------------------

	/**
	 * Soft "is Divi 5 around at all" hint — used by D5-only guards. Divi
	 * doesn't autoload its constants until the theme boots, so we accept
	 * any of the plausible D5 enablement signals.
	 */
	public static function is_divi_5_available() {
		return defined( 'ET_BUILDER_5_ENABLED' )
			|| function_exists( 'et_builder_d5_enabled' )
			|| class_exists( '\\ET\\Builder\\Framework\\Utility\\Feature' );
	}

	/**
	 * Detect the Divi format of a post.
	 *
	 * Delegates to Divi_Safety::get_post_builder_version: the markup the page
	 * holds decides; Divi's version stamp is used only for an empty page. Never inferred from the active theme
	 * version: a theme can be updated many times without a post being saved
	 * again.
	 *
	 * @return string 'divi_4_shortcodes' | 'divi_5_blocks' | 'mixed' | 'not_divi'
	 */
	public static function detect_format( $post_id ) {
		$info = \Royal_MCP\Divi_Safety::get_post_builder_version( (int) $post_id );
		$format = (string) ( isset( $info['format'] ) ? $info['format'] : 'not_divi' );
		// Divi_Safety returns 'unknown' when postmeta version is present but
		// outside 4.x/5.x range — treat as not_divi for handler purposes.
		return in_array( $format, [ 'divi_4_shortcodes', 'divi_5_blocks', 'mixed', 'not_divi' ], true )
			? $format
			: 'not_divi';
	}

	// ----------------------------------------------------------------------
	// Internal helpers
	// ----------------------------------------------------------------------

	/**
	 * Divi 4 modules that structurally cannot contain inner content.
	 * Divi's own writer emits these in the self-closing form (`... /]`).
	 * Third-party layouts occasionally omit the slash — treat these as
	 * closed whether or not the slash is present, matching WordPress's
	 * own do_shortcode() tolerance for void modules.
	 */
	private static function is_known_void_module( $name ) {
		static $void = [
			'et_pb_image', 'et_pb_divider', 'et_pb_fullwidth_header',
			'et_pb_icon', 'et_pb_number_counter', 'et_pb_blurb',
			'et_pb_button', 'et_pb_line_break', 'et_pb_video',
			'et_pb_audio', 'et_pb_countdown_timer', 'et_pb_signup',
		];
		return in_array( $name, $void, true );
	}

	/**
	 * Small window of surrounding content for error reporting — lets
	 * callers locate the offending tag in one round-trip without
	 * re-fetching the whole post.
	 */
	private static function excerpt_around( $content, $offset, $length, $before = 30, $after = 30 ) {
		$start = max( 0, $offset - $before );
		$end   = min( strlen( $content ), $offset + $length + $after );
		$slice = substr( $content, $start, $end - $start );
		$slice = preg_replace( '/\s+/', ' ', (string) $slice );
		return trim( (string) $slice );
	}

	// ----------------------------------------------------------------------
	// Safety-layer public helpers (names match Pro's Divi integration)
	// ----------------------------------------------------------------------

	/**
	 * Pre-write validator for D4 shortcode content. Recognizes both paired
	 * (`[et_pb_X]...[/et_pb_X]`) and self-closing (`[et_pb_X ... /]`) forms,
	 * plus known-void modules that render without a close tag.
	 *
	 * Error entries include the shortcode name, byte offset, and a
	 * surrounding excerpt so callers can locate the failing tag without
	 * re-fetching the whole post.
	 *
	 * Also validates that any @ET-DC@…@ dynamic-content tokens present in
	 * body text are balanced. Malformed / truncated tokens render as
	 * literal text on the front end — a silent user-visible corruption.
	 *
	 * @return array {
	 *   valid: bool,
	 *   errors: array<int, {severity: string, code: string, message: string, shortcode?: string, offset?: int, excerpt?: string}>
	 * }
	 */
	public static function validate_shortcode_structure( $content ) {
		$errors = [];

		if ( ! is_string( $content ) || $content === '' ) {
			return [ 'valid' => true, 'errors' => [] ];
		}

		// Case-sensitive: Divi emits lowercase tags, and uppercase authored
		// tags would not render as Divi modules — treat them as literal
		// text rather than validating them as if they were Divi content.
		// Tags inside HTML comments are not modules (Divi's line-break
		// markers in Code modules are such comments), so they are skipped.
		if ( ! preg_match_all(
			'/\[(\/?)(et_pb_[a-z0-9_]+)([^\]]*)\]/',
			self::blank_html_comments( $content ),
			$tag_matches,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		) ) {
			// No et_pb_* tags present — still check for stranded DC tokens.
			return self::check_dynamic_content_tokens( $content, [] );
		}

		$stack = [];
		foreach ( $tag_matches as $m ) {
			$whole        = $m[0][0];
			$whole_offset = (int) $m[0][1];
			$is_close     = $m[1][0] === '/';
			$name         = $m[2][0];
			$attr_tail    = $m[3][0];
			$known_void   = self::is_known_void_module( $name );

			if ( $is_close ) {
				if ( $known_void ) {
					// Known-void closes are noops — mirrors do_shortcode()'s
					// own tolerance for void modules in either paired or
					// bare form.
					continue;
				}
				if ( empty( $stack ) ) {
					$errors[] = [
						'severity'  => 'error',
						'code'      => 'unbalanced_close',
						'message'   => "unexpected closing tag [/$name]",
						'shortcode' => $name,
						'offset'    => $whole_offset,
						'excerpt'   => self::excerpt_around( $content, $whole_offset, strlen( $whole ) ),
					];
					continue;
				}
				$expected = array_pop( $stack );
				if ( $expected['name'] !== $name ) {
					$errors[] = [
						'severity'  => 'error',
						'code'      => 'tag_mismatch',
						'message'   => "expected [/{$expected['name']}], found [/$name]",
						'shortcode' => $name,
						'offset'    => $whole_offset,
						'excerpt'   => self::excerpt_around( $content, $whole_offset, strlen( $whole ) ),
					];
				}
				continue;
			}

			// Known-void modules never push onto the stack — paired,
			// self-closing, and bare forms all treated as immediately closed.
			if ( $known_void ) {
				continue;
			}

			// Self-closing form for non-void modules: attribute string ends
			// with a slash (possibly followed by whitespace).
			if ( preg_match( '/\/\s*$/', $attr_tail ) ) {
				continue;
			}

			$stack[] = [
				'name'         => $name,
				'offset'       => $whole_offset,
				'whole_length' => strlen( $whole ),
			];
		}

		if ( ! empty( $stack ) ) {
			foreach ( $stack as $unclosed ) {
				$errors[] = [
					'severity'  => 'error',
					'code'      => 'unclosed_tag',
					'message'   => "unclosed tag [{$unclosed['name']}]",
					'shortcode' => $unclosed['name'],
					'offset'    => $unclosed['offset'],
					'excerpt'   => self::excerpt_around( $content, $unclosed['offset'], $unclosed['whole_length'] ),
				];
			}
		}

		return self::check_dynamic_content_tokens( $content, $errors );
	}

	/**
	 * The content with every complete HTML comment replaced by spaces of the
	 * same length, so offsets still point into the original. An unterminated
	 * `<!--` is left as is and the rest of the content is still checked.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function blank_html_comments( $content ) {
		$parts  = [];
		$offset = 0;
		$length = strlen( $content );
		while ( $offset < $length ) {
			$start = strpos( $content, '<!--', $offset );
			if ( false === $start ) {
				break;
			}
			$end = strpos( $content, '-->', $start + 4 );
			if ( false === $end ) {
				break;
			}
			$end    += 3;
			$parts[] = substr( $content, $offset, $start - $offset );
			$parts[] = str_repeat( ' ', $end - $start );
			$offset  = $end;
		}
		$parts[] = (string) substr( $content, $offset );
		return implode( '', $parts );
	}

	/**
	 * Extend the error list with any dynamic-content token corruption.
	 * Divi wraps dynamic-content bindings as `@ET-DC@<base64>@` — malformed
	 * or truncated tokens render as literal text on the front end.
	 */
	private static function check_dynamic_content_tokens( $content, array $errors ) {
		if ( false === strpos( $content, '@ET-DC@' ) ) {
			return [ 'valid' => empty( $errors ), 'errors' => $errors ];
		}
		$dc_open  = substr_count( $content, '@ET-DC@' );
		$dc_pairs = preg_match_all( '/@ET-DC@[A-Za-z0-9+\/=]+@/', $content, $unused );
		if ( $dc_pairs !== $dc_open ) {
			$errors[] = [
				'severity' => 'error',
				'code'     => 'truncated_dynamic_content_token',
				'message'  => sprintf(
					'Detected %d dynamic-content tokens but only %d parse cleanly. Preserve @ET-DC@…@ tokens verbatim.',
					$dc_open,
					$dc_pairs
				),
			];
		}
		return [ 'valid' => empty( $errors ), 'errors' => $errors ];
	}

	/**
	 * Divi caches a static CSS file per post. Any post_content or preset
	 * change must trigger a purge; otherwise design updates don't reach
	 * visitors. Also invalidates dynamic-cache postmeta so subsequent
	 * renders regenerate.
	 */
	public static function purge_divi_static_css( $post_id ) {
		if ( class_exists( '\\ET_Core_PageResource' )
			&& is_callable( [ '\\ET_Core_PageResource', 'remove_static_resources' ] ) ) {
			call_user_func( [ '\\ET_Core_PageResource', 'remove_static_resources' ], (int) $post_id, 'all', true );
		}
		// Both meta keys documented in Divi source.
		delete_post_meta( (int) $post_id, '_et_dynamic_cached_shortcodes' );
		delete_post_meta( (int) $post_id, '_et_dynamic_cached_attributes' );
	}

	/**
	 * Re-assert Divi meta flags after every write so the builder still
	 * recognizes the post. Skips when format is non-Divi so we don't tag
	 * unrelated content as builder-managed.
	 */
	public static function assert_divi_meta_flags( $post_id, $format_detected ) {
		if ( $format_detected === 'not_divi' ) {
			return;
		}
		update_post_meta( (int) $post_id, '_et_pb_use_builder', 'on' );
		if ( get_post_meta( (int) $post_id, '_et_pb_page_layout', true ) === '' ) {
			update_post_meta( (int) $post_id, '_et_pb_page_layout', 'et_full_width_page' );
		}
		// A stamp that is already there is the page's own and is left as it is.
		if ( defined( 'ET_BUILDER_VERSION' ) && '' === (string) get_post_meta( (int) $post_id, '_et_pb_builder_version', true ) ) {
			update_post_meta( (int) $post_id, '_et_pb_builder_version', constant( 'ET_BUILDER_VERSION' ) );
		}
	}

	// ----------------------------------------------------------------------
	// Version-support tracking (Free-only helper for tool caveats)
	// ----------------------------------------------------------------------

	/**
	 * Report whether a named Divi tool is supported on the currently-loaded
	 * Divi version, plus any caveats callers should surface. Policy:
	 * detect + degrade + surface. Never gate-and-refuse purely on version.
	 *
	 * @param string $tool_name
	 * @return array {supported: bool, min_version: string, current_version: string, caveats: array<int, string>}
	 */
	public static function get_version_support( $tool_name ) {
		$current = defined( 'ET_BUILDER_VERSION' ) ? (string) constant( 'ET_BUILDER_VERSION' ) : '';
		$result  = [
			'supported'       => false,
			'min_version'     => '',
			'current_version' => $current,
			'caveats'         => [],
		];

		if ( ! isset( self::TOOL_VERSION_MAP[ $tool_name ] ) ) {
			$result['caveats'][] = sprintf( 'Tool "%s" is not registered in the Divi version map.', $tool_name );
			return $result;
		}

		$min = self::TOOL_VERSION_MAP[ $tool_name ]['min_version'];
		$result['min_version'] = $min;

		if ( '' === $current ) {
			$result['caveats'][] = 'Divi builder is not loaded on this site.';
			return $result;
		}

		if ( version_compare( $current, $min, '<' ) ) {
			$result['caveats'][] = sprintf(
				'Divi %s is below the tested minimum for %s (%s). Behavior may differ.',
				$current, $tool_name, $min
			);
			return $result;
		}

		$result['supported'] = true;
		return $result;
	}

	// ----------------------------------------------------------------------
	// Tool registration + dispatch
	// ----------------------------------------------------------------------

	public static function get_tools() {
		return [
			[
				'name'        => 'divi_get_page_format',
				'description' => 'Detect how a post is stored by the Divi Builder: Divi 4 shortcode format, Divi 5 block format, mixed, or not-Divi. Reports the site-loaded Divi version, the per-post builder version stamped by Divi at last save (authoritative when present), any modules running in compatibility mode, and whether a human editor session is currently open on the post. Read-only, safe to probe. Use before any Divi write tool to plan the operation with format-known state.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer', 'description' => 'Post or page ID to inspect.' ],
					],
					'required'   => [ 'post_id' ],
				],
			],
			[
				'name'        => 'divi_validate_layout',
				'description' => 'Structurally validate Divi content before a write. Two input paths: pass post_id to validate an existing post\'s stored content, OR pass raw_content plus format to validate an in-memory string (agent\'s own generation, pre-save). Checks Divi 4 shortcode balance (recognizing known-void modules and self-closing forms) plus dynamic-content token preservation, and Divi 5 block nesting rules (row inside section, column inside row, modules inside column). Errors carry code + message + location (shortcode name + offset + surrounding excerpt for D4; section_idx/row_idx/column_idx/module_idx for D5).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'     => [ 'type' => 'integer', 'description' => 'Path A: validate the stored content of this post/page.' ],
						'raw_content' => [ 'type' => 'string',  'description' => 'Path B: validate this arbitrary content string. Pair with format.' ],
						'format'      => [ 'type' => 'string', 'enum' => [ 'auto', 'divi_4_shortcodes', 'divi_5_blocks', 'mixed', 'not_divi' ], 'description' => 'Path B: format of raw_content. Default auto (detect from content shape).' ],
					],
				],
			],
			[
				'name'        => 'divi_get_page_outline',
				'description' => 'Return a normalized Section → Row → Column → Module tree for a Divi post — same shape regardless of whether the post is stored as Divi 4 shortcodes or Divi 5 blocks. Each node carries a stable path-derived id (e.g. s0.r1.c0.m2) plus optional text snippet. Response size targets under 2KB by omitting per-module settings; pass include_settings=true when the full attribute payload is needed (blows the budget on large pages).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'          => [ 'type' => 'integer', 'description' => 'Post or page ID to outline.' ],
						'include_settings' => [ 'type' => 'boolean', 'description' => 'Include full per-module settings/attributes. Default false; setting true can exceed the 2KB outline budget on large pages.' ],
					],
					'required'   => [ 'post_id' ],
				],
			],
			[
				'name'        => 'divi_list_local_templates',
				'description' => 'Enumerate items from the Divi Library (et_pb_layout CPT). Filter by scope: "all" returns everything, "global" returns only items in the global layout_category, "layout"|"section"|"row"|"module" filter by the _et_pb_module_type postmeta. Returns per-template template_id + title + layout_type + format (D4 or D5) + is_global flag + size_bytes + created_at. Use before divi_library_get to discover items, and before importing to inspect what\'s available.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'scope' => [ 'type' => 'string', 'enum' => [ 'all', 'global', 'layout', 'section', 'row', 'module' ], 'description' => 'Filter. Default "all". "global" filters by layout_category taxonomy; the module-type values filter by _et_pb_module_type postmeta.' ],
						'limit' => [ 'type' => 'integer', 'description' => 'Max templates to return. Default 50, capped at 500.' ],
					],
				],
			],
			[
				'name'        => 'divi_library_get',
				'description' => 'Read a single Divi Library item (et_pb_layout CPT) by template_id. Returns the normalized Section → Row → Column → Module tree via the same shape as divi_get_page_outline, so agents reason about library items and pages with one mental model. Also returns title + layout_type + format + is_global + size_bytes. Raw post_content is omitted by default to keep the response under the 2KB outline budget; pass include_raw=true when the exact bytes are needed (e.g. byte-diff comparison before import).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'template_id' => [ 'type' => 'integer', 'description' => 'ID of the et_pb_layout library item, obtained from divi_list_local_templates.' ],
						'include_raw' => [ 'type' => 'boolean', 'description' => 'When true, include raw post_content string. Default false (content_tree only).' ],
						'include_unpublished' => [ 'type' => 'boolean', 'description' => 'Also return a draft, pending, scheduled or trashed item (default false: those are refused with item_not_published). The reply always says the item\'s status.' ],
					],
					'required'   => [ 'template_id' ],
				],
			],
			[
				'name'        => 'divi_replace_text',
				'description' => 'Replace text on one Divi page (module text settings and body text), for Divi 4 shortcodes and Divi 5 blocks. Dynamic-content tokens (@ET-DC@...@) are kept. A page mixing Divi 4 shortcodes and Divi 5 blocks is refused (mixed_format). On Divi 5 pages the text of each module is searched where Divi keeps it (every device and state, buttons, titles, image alt text), outside HTML tags, scripts and styles; links, class names, other settings and Code modules are left alone, a find value holding < or > is refused, and the rest of the page is kept byte for byte. No match, no write. Undo (for ' . \Royal_MCP\MCP\Undo_Store::window_label() . ') restores the earlier content. A result that would break Divi 4 shortcodes is refused (post_write_would_corrupt). Refused while open in an editor unless force: true. Clears the Divi static CSS cache. Returns counts per replacement and a total. Replace values with backslash escapes (JSON unicode, JSON-LD) can lose them; the response warns, so check the rendered page.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'        => [ 'type' => 'integer', 'description' => 'Post/page ID to substitute in. Must be Divi-built.' ],
						'replacements'   => [
							'type'        => 'array',
							'description' => 'Array of { find: string, replace: string } pairs. Applied in order; later pairs see the output of earlier ones.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'find'    => [ 'type' => 'string', 'description' => 'Substring to find.' ],
									'replace' => [ 'type' => 'string', 'description' => 'Replacement text.' ],
								],
								'required'   => [ 'find', 'replace' ],
							],
						],
						'case_sensitive' => [ 'type' => 'boolean', 'description' => 'Default false. Case-insensitive matching is Unicode-aware.' ],
						'force'          => [ 'type' => 'boolean', 'description' => 'Default false. When true, bypasses the active-editor-session guard.' ],
					],
					'required'   => [ 'post_id', 'replacements' ],
				],
			],
			[
				'name'        => 'divi_clone_page',
				'description' => 'Duplicate a Divi page/post (D4 shortcode, D5 blocks, or mixed) as a new draft. Copies the content, the main Divi page settings, the page template, excerpt, parent, order and slug (not the featured image, categories or SEO fields), regenerates D5 clientIds, validates D4 shortcode structure before write. Undo (for ' . \Royal_MCP\MCP\Undo_Store::window_label() . ') deletes the created post.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'source_post_id' => [ 'type' => 'integer', 'description' => 'Post ID to clone from. Must be a Divi-built page (has _et_pb_use_builder=on OR contains [et_pb_* shortcodes / divi/* blocks).' ],
						'new_title'      => [ 'type' => 'string',  'description' => 'Title for the created clone.' ],
						'new_status'     => [ 'type' => 'string',  'enum' => [ 'draft', 'publish', 'private', 'pending' ], 'description' => 'Publish state for the clone. Defaults to draft.' ],
					],
					'required'   => [ 'source_post_id', 'new_title' ],
				],
			],
			[
				'name'        => 'divi_replace_image',
				'description' => 'Swap an image URL across every image-bearing Divi element on a post — module src, background_image, D5 image block URLs, gallery entries. Dual-format (D4 shortcodes + D5 blocks + mixed). Validates result. Undo (for ' . \Royal_MCP\MCP\Undo_Store::window_label() . ') restores prior content + meta.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'     => [ 'type' => 'integer', 'description' => 'Divi-built post/page ID to modify. Refuses on non-Divi content.' ],
						'find_url'    => [ 'type' => 'string',  'description' => 'Existing image URL to search for (exact match).' ],
						'replace_url' => [ 'type' => 'string',  'description' => 'New image URL to substitute.' ],
						'force'       => [ 'type' => 'boolean', 'description' => 'Default false. When true, bypasses the active-editor-session guard.' ],
					],
					'required'   => [ 'post_id', 'find_url', 'replace_url' ],
				],
			],
			[
				'name'        => 'divi_import_template',
				'description' => 'Apply an et_pb_layout library entry to a target page. Administrators only, like the other library tools. mode=merge appends (top or bottom); mode=replace overwrites (with backup meta stamp). Dual-format aware — logs warning on target/template format mismatch. Undo (for ' . \Royal_MCP\MCP\Undo_Store::window_label() . ') restores prior post_content.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'target_post_id' => [ 'type' => 'integer', 'description' => 'The post/page ID that receives the imported template.' ],
						'template_id'    => [ 'type' => 'integer', 'description' => 'ID of the et_pb_layout library item to apply. Use divi_list_local_templates + divi_library_get to discover items.' ],
						'mode'           => [ 'type' => 'string',  'enum' => [ 'merge', 'replace' ], 'description' => 'merge = append template content to existing (default); replace = overwrite target content (backup stamped to a versioned meta key).' ],
						'position'       => [ 'type' => 'string',  'enum' => [ 'top', 'bottom' ], 'description' => 'Merge mode only — insert template at top or bottom of existing content. Defaults to bottom.' ],
						'force'          => [ 'type' => 'boolean', 'description' => 'Default false. When true, bypasses the active-editor-session guard.' ],
						'allow_non_divi_target' => [ 'type' => 'boolean', 'description' => 'Default false. Merging into a target that has content of its own and was not built with Divi is refused (target_not_divi); true merges into it anyway. An empty target, or mode replace, needs no flag.' ],
					],
					'required'   => [ 'target_post_id', 'template_id' ],
				],
			],
		];
	}

	/**
	 * Divi builder presence check. Divi 4 defines ET_BUILDER_VERSION; Divi 5
	 * defines ET_CORE_VERSION and exposes et_builder_d5_enabled(). Either
	 * signals Divi is loaded.
	 */
	public static function is_available() {
		return defined( 'ET_BUILDER_VERSION' )
			|| defined( 'ET_CORE_VERSION' )
			|| function_exists( 'et_builder_d5_enabled' )
			|| class_exists( 'ET_Builder_Element' );
	}

	/** Tools that change Divi content; they follow Divi's Role Editor. */
	const BUILDER_WRITE_TOOLS = [ 'divi_replace_text', 'divi_clone_page', 'divi_replace_image', 'divi_import_template' ];

	/**
	 * Whether Divi's Role Editor keeps the current user away from the builder. Uses Divi's own
	 * check when it is loaded, otherwise reads the Role Editor settings the same way: an
	 * administrator is never locked out, any other role is when the builder is switched off for it.
	 */
	public static function builder_locked_out() {
		if ( function_exists( 'et_pb_is_allowed' ) ) {
			return ! et_pb_is_allowed( 'divi_builder_control' );
		}
		$user = wp_get_current_user();
		$roles = array_map( 'strval', (array) $user->roles );
		if ( in_array( 'administrator', $roles, true ) || ( is_multisite() && is_super_admin() ) ) {
			return false;
		}
		$settings = get_option( 'et_pb_role_settings', [] );
		if ( ! is_array( $settings ) ) {
			return false;
		}
		foreach ( $roles as $role ) {
			if ( isset( $settings[ $role ]['divi_builder_control'] ) && 'off' === $settings[ $role ]['divi_builder_control'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Dispatch a divi_* tool call to its handler. Umbrella cap check runs
	 * first so unprivileged callers can't fingerprint whether Divi is
	 * present on the site — matches sibling integration pattern.
	 */
	public static function execute_tool( $name, $args ) {
		// Cap check first — matches sibling integration pattern so callers
		// can't fingerprint whether Divi is present via error-message differences.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Envelope::error(
				'insufficient_caps',
				'You do not have permission to use Divi tools.'
			);
		}

		// divi_validate_layout has TWO paths — Path A (post_id) needs the
		// plugin runtime to resolve the post's stored content, Path B
		// (raw_content + explicit format) is pure string parsing against
		// the Divi grammar and works on sites where Divi is not installed
		// (legitimate cross-site validation workflow: generate markup on
		// one site, validate before writing to another). The tool's own
		// handler applies the plugin-presence check inline on Path A only.
		$string_only_tools = [ 'divi_validate_layout' ];
		if ( ! in_array( $name, $string_only_tools, true ) && ! self::is_available() ) {
			return Envelope::error(
				'divi_not_active',
				'Divi is not active'
			);
		}
		if ( in_array( (string) $name, self::BUILDER_WRITE_TOOLS, true ) && self::builder_locked_out() ) {
			return Envelope::error(
				'builder_not_allowed',
				'Divi\'s Role Editor keeps your role away from the Divi Builder, so its tools cannot change Divi content for you either. Nothing was changed.'
			);
		}

		switch ( $name ) {
			case 'divi_get_page_format':
				return self::handle_get_page_format( $args );

			case 'divi_validate_layout':
				return self::handle_validate_layout( $args );

			case 'divi_get_page_outline':
				return self::handle_get_page_outline( $args );

			case 'divi_list_local_templates':
				return self::handle_list_local_templates( $args );

			case 'divi_library_get':
				return self::handle_library_get( $args );

			case 'divi_replace_text':
				return self::handle_replace_text( $args );

			case 'divi_clone_page':
				return self::handle_clone_page( $args );

			case 'divi_replace_image':
				return self::handle_replace_image( $args );

			case 'divi_import_template':
				return self::handle_import_template( $args );

			default:
				return Envelope::error(
					'unknown_tool',
					sprintf( 'Unknown Divi tool: %s', $name ),
					[ 'name' => $name ]
				);
		}
	}

	// ----------------------------------------------------------------------
	// Tool handlers
	// ----------------------------------------------------------------------

	private static function handle_get_page_format( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		if ( $post_id <= 0 ) {
			return Envelope::error(
				'invalid_args',
				'post_id must be a positive integer.',
				[ 'received' => isset( $args['post_id'] ) ? $args['post_id'] : null ]
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return Envelope::error(
				'not_found',
				sprintf( 'Post %d not found.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read( $post_id ) ) {
			return Envelope::error(
				'insufficient_caps',
				sprintf( 'read_post capability required on post %d.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		$version_info   = \Royal_MCP\Divi_Safety::get_post_builder_version( $post_id );
		$site_version   = isset( $version_info['theme_version'] ) && is_string( $version_info['theme_version'] )
			? $version_info['theme_version']
			: '';
		$compat_modules = self::detect_compatibility_mode_modules( $post );
		$session        = Builder_Safety::detect_active_editor_session( $post_id );

		$format_readable = [
			'divi_4_shortcodes' => 'Divi 4 shortcodes',
			'divi_5_blocks'     => 'Divi 5 blocks',
			'mixed'             => 'mixed Divi 4 shortcode + Divi 5 block content',
			'not_divi'          => 'no Divi content',
			'unknown'           => 'unknown format',
		];
		$format_text = isset( $format_readable[ $version_info['format'] ] )
			? $format_readable[ $version_info['format'] ]
			: 'unknown format';

		$version_text = ( '' !== $site_version )
			? sprintf( 'Divi %s is loaded on the site.', $site_version )
			: 'Divi builder is not loaded on this site.';

		$compat_text = ! empty( $compat_modules )
			? sprintf( ' Detected %d compatibility-mode module type(s).', count( $compat_modules ) )
			: '';

		$session_text = ( ! empty( $session['active'] ) )
			? sprintf( ' Editor session currently open by user %d.', (int) $session['editor_user_id'] )
			: '';

		$summary = sprintf(
			'Post %d is stored as %s. %s%s%s',
			$post_id, $format_text, $version_text, $compat_text, $session_text
		);

		return Envelope::success( $summary, [
			'post_id'                    => $post_id,
			'site_divi_version'          => $site_version,
			'format_detected'            => $version_info['format'],
			'per_post_builder_version'   => $version_info['version'],
			'per_post_version_source'    => $version_info['source'],
			'gap_from_theme'             => $version_info['gap_from_theme'],
			'meta_key_used'              => $version_info['meta_key_used'],
			'compatibility_mode_modules' => $compat_modules,
			'builder_session'            => $session,
		] );
	}

	/**
	 * Walk a post's block tree looking for Divi 5 modules running in
	 * compatibility mode. The exact attribute key Divi 5 stamps varies
	 * across minor releases; filterable so sites can extend the key set.
	 */
	private static function detect_compatibility_mode_modules( $post ) {
		if ( ! $post instanceof \WP_Post ) {
			return [];
		}
		$content = (string) $post->post_content;
		if ( '' === $content || false === strpos( $content, '<!-- wp:divi/' ) ) {
			return [];
		}
		if ( ! function_exists( 'parse_blocks' ) ) {
			return [];
		}

		/**
		 * Filter the list of block-attribute keys treated as
		 * compatibility-mode markers on Divi 5 blocks.
		 *
		 * @param array $keys Default attribute keys checked.
		 */
		$keys = apply_filters( 'royal_mcp_divi_compat_mode_keys', [
			'compatibility_mode',
			'compatibilityMode',
			'__compatibilityMode',
			'compat_mode',
		] );
		if ( ! is_array( $keys ) || empty( $keys ) ) {
			return [];
		}
		// Guard against filter returning non-string entries. PHP 8+ warns
		// on array-offset access with non-scalar keys.
		$keys = array_values( array_filter( $keys, 'is_string' ) );
		if ( empty( $keys ) ) {
			return [];
		}

		$counts = [];
		$walk = function( $blocks ) use ( &$walk, &$counts, $keys ) {
			foreach ( $blocks as $block ) {
				if ( isset( $block['blockName'] ) && is_string( $block['blockName'] )
					&& 0 === strpos( $block['blockName'], 'divi/' ) ) {
					$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
					foreach ( $keys as $key ) {
						if ( ! empty( $attrs[ $key ] ) ) {
							$counts[ $block['blockName'] ] = isset( $counts[ $block['blockName'] ] )
								? $counts[ $block['blockName'] ] + 1
								: 1;
							break;
						}
					}
				}
				if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};

		$blocks = parse_blocks( $content );
		if ( is_array( $blocks ) ) {
			$walk( $blocks );
		}

		$out = [];
		foreach ( $counts as $module_type => $count ) {
			$out[] = [ 'module_type' => $module_type, 'count' => $count ];
		}
		return $out;
	}

	/**
	 * Handler for divi_validate_layout. Two mutually-exclusive input paths:
	 *   - post_id: read stored content, validate against detected format
	 *   - raw_content + format: validate in-memory string without site touch
	 */
	private static function handle_validate_layout( $args ) {
		// isset-only, not !empty — passing post_id: 0 must reach the value-
		// validation branch to get a precise error, not the generic prompt.
		$has_post_id = isset( $args['post_id'] );
		$has_raw     = isset( $args['raw_content'] );

		if ( ! $has_post_id && ! $has_raw ) {
			return Envelope::error( 'invalid_args', 'Provide either post_id or raw_content.' );
		}
		if ( $has_post_id && $has_raw ) {
			return Envelope::error( 'invalid_args', 'Provide either post_id or raw_content, not both.' );
		}

		$content = '';
		$format  = 'auto';

		if ( $has_post_id ) {
			// Path A resolves stored post_content and calls detect_format
			// which reads Divi builder-version postmeta — needs the plugin
			// runtime. Path B (raw_content) skips this branch entirely and
			// runs pure grammar validation with no plugin dependency.
			if ( ! self::is_available() ) {
				return Envelope::error(
					'divi_not_active',
					'Divi is not active'
				);
			}
			$post_id = (int) $args['post_id'];
			if ( $post_id <= 0 ) {
				return Envelope::error(
					'invalid_args',
					'post_id must be a positive integer.',
					[ 'received' => $args['post_id'] ]
				);
			}
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				return Envelope::error(
					'not_found',
					sprintf( 'Post %d not found.', $post_id ),
					[ 'post_id' => $post_id ]
				);
			}
			if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) ) {
				return Envelope::error(
					'insufficient_caps',
					sprintf( 'read_post capability required on post %d.', $post_id ),
					[ 'post_id' => $post_id ]
				);
			}
			$content = (string) $post->post_content;
			$format  = self::detect_format( $post_id );
		} else {
			$content = (string) $args['raw_content'];
			$format  = isset( $args['format'] ) ? sanitize_text_field( (string) $args['format'] ) : 'auto';
			$allowed = [ 'auto', 'divi_4_shortcodes', 'divi_5_blocks', 'mixed', 'not_divi' ];
			if ( ! in_array( $format, $allowed, true ) ) {
				return Envelope::error(
					'invalid_args',
					sprintf( 'format must be one of: %s.', implode( ', ', $allowed ) ),
					[ 'received' => $format ]
				);
			}
			if ( 'auto' === $format ) {
				$format = self::detect_format_from_content( $content );
			}
		}

		$errors = [];

		if ( in_array( $format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
			$d4 = self::validate_shortcode_structure( $content );
			foreach ( $d4['errors'] as $e ) {
				$location = [];
				if ( isset( $e['shortcode'] ) )  $location['shortcode'] = $e['shortcode'];
				if ( isset( $e['offset'] ) )     $location['offset']    = $e['offset'];
				if ( isset( $e['excerpt'] ) )    $location['excerpt']   = $e['excerpt'];
				$errors[] = [
					'severity' => isset( $e['severity'] ) ? $e['severity'] : 'error',
					'code'     => $e['code'],
					'message'  => $e['message'],
					'location' => $location,
				];
			}
		}

		if ( in_array( $format, [ 'divi_5_blocks', 'mixed' ], true ) ) {
			$d5 = self::validate_d5_block_structure( $content );
			foreach ( $d5['errors'] as $e ) {
				$errors[] = $e;
			}
		}

		$has_fatal = false;
		foreach ( $errors as $e ) {
			$sev = isset( $e['severity'] ) ? $e['severity'] : 'error';
			if ( 'error' === $sev ) {
				$has_fatal = true;
				break;
			}
		}
		$valid = ! $has_fatal;

		$summary = $valid
			? sprintf( 'Layout is valid (%s, %d warning%s).', $format, count( $errors ), 1 === count( $errors ) ? '' : 's' )
			: sprintf( 'Layout has %d error%s (%s).', count( $errors ), 1 === count( $errors ) ? '' : 's', $format );

		return Envelope::success( $summary, [
			'valid'           => $valid,
			'format_detected' => $format,
			'errors'          => $errors,
		] );
	}

	/**
	 * Content-shape format detector used by the raw_content path. Mirrors
	 * the fallback branch of Divi_Safety::get_post_builder_version but
	 * doesn't require a post fetch — inspects the string directly.
	 */
	private static function detect_format_from_content( $content ) {
		$has_d5 = ( preg_match( '/<!--\s+wp:divi\//', $content ) === 1 );
		$has_d4 = ( false !== strpos( $content, '[et_pb_section' ) )
			|| ( false !== strpos( $content, '[et_pb_row' ) )
			|| ( preg_match( '/\[et_pb_[a-z0-9_]+[\s\]\/]/', $content ) === 1 );

		if ( $has_d5 && $has_d4 ) return 'mixed';
		if ( $has_d5 )            return 'divi_5_blocks';
		if ( $has_d4 )            return 'divi_4_shortcodes';
		return 'not_divi';
	}

	/**
	 * Validate Divi 5 block nesting rules. Every error carries a location
	 * {section_idx, row_idx?, column_idx?, module_idx?} for tree navigation.
	 * Block-attribute type validation is intentionally out of scope —
	 * evolves too fast across Divi 5 minors to hardcode.
	 */
	private static function validate_d5_block_structure( $content ) {
		$errors = [];

		if ( ! is_string( $content ) || '' === $content ) {
			return [ 'valid' => true, 'errors' => [] ];
		}
		if ( ! function_exists( 'parse_blocks' ) ) {
			return [ 'valid' => true, 'errors' => [] ];
		}

		$blocks = parse_blocks( $content );
		if ( ! is_array( $blocks ) ) {
			return [ 'valid' => true, 'errors' => [] ];
		}

		$section_idx = 0;
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) {
				continue;
			}

			if ( 'divi/section' !== $name ) {
				$errors[] = [
					'severity' => 'error',
					'code'     => 'invalid_root_block',
					'message'  => sprintf( 'Root Divi block must be divi/section; got %s.', $name ),
					'location' => [ 'section_idx' => $section_idx ],
				];
				$section_idx++;
				continue;
			}

			self::validate_d5_section_children( $block, $section_idx, $errors );
			$section_idx++;
		}

		return [ 'valid' => empty( $errors ), 'errors' => $errors ];
	}

	private static function validate_d5_section_children( $section, $section_idx, &$errors ) {
		$inner = isset( $section['innerBlocks'] ) && is_array( $section['innerBlocks'] ) ? $section['innerBlocks'] : [];
		$row_idx = 0;
		foreach ( $inner as $child ) {
			$name = isset( $child['blockName'] ) ? $child['blockName'] : '';
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) {
				continue;
			}
			if ( 'divi/row' !== $name ) {
				$errors[] = [
					'severity' => 'error',
					'code'     => 'invalid_section_child',
					'message'  => sprintf( 'divi/section may only contain divi/row children; found %s.', $name ),
					'location' => [ 'section_idx' => $section_idx, 'row_idx' => $row_idx ],
				];
				$row_idx++;
				continue;
			}
			self::validate_d5_row_children( $child, $section_idx, $row_idx, $errors );
			$row_idx++;
		}
	}

	private static function validate_d5_row_children( $row, $section_idx, $row_idx, &$errors ) {
		$inner = isset( $row['innerBlocks'] ) && is_array( $row['innerBlocks'] ) ? $row['innerBlocks'] : [];
		$col_idx = 0;
		foreach ( $inner as $child ) {
			$name = isset( $child['blockName'] ) ? $child['blockName'] : '';
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) {
				continue;
			}
			if ( 'divi/column' !== $name ) {
				$errors[] = [
					'severity' => 'error',
					'code'     => 'invalid_row_child',
					'message'  => sprintf( 'divi/row may only contain divi/column children; found %s.', $name ),
					'location' => [ 'section_idx' => $section_idx, 'row_idx' => $row_idx, 'column_idx' => $col_idx ],
				];
				$col_idx++;
				continue;
			}
			self::validate_d5_column_children( $child, $section_idx, $row_idx, $col_idx, $errors );
			$col_idx++;
		}
	}

	private static function validate_d5_column_children( $col, $section_idx, $row_idx, $col_idx, &$errors ) {
		$inner = isset( $col['innerBlocks'] ) && is_array( $col['innerBlocks'] ) ? $col['innerBlocks'] : [];
		$module_idx = 0;
		$structural = [ 'divi/section', 'divi/row', 'divi/column' ];
		foreach ( $inner as $child ) {
			$name = isset( $child['blockName'] ) ? $child['blockName'] : '';
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) {
				continue;
			}
			if ( in_array( $name, $structural, true ) ) {
				$errors[] = [
					'severity' => 'error',
					'code'     => 'invalid_column_child',
					'message'  => sprintf( 'divi/column may only contain modules; found structural block %s.', $name ),
					'location' => [ 'section_idx' => $section_idx, 'row_idx' => $row_idx, 'column_idx' => $col_idx, 'module_idx' => $module_idx ],
				];
			}
			$module_idx++;
		}
	}

	/**
	 * Handler for divi_get_page_outline. Returns a normalized tree from
	 * either D4 or D5 content, using shared root offsets so a mixed-format
	 * post gets unique IDs across walkers.
	 */
	private static function handle_get_page_outline( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		if ( $post_id <= 0 ) {
			return Envelope::error(
				'invalid_args',
				'post_id must be a positive integer.',
				[ 'received' => isset( $args['post_id'] ) ? $args['post_id'] : null ]
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return Envelope::error(
				'not_found',
				sprintf( 'Post %d not found.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) ) {
			return Envelope::error(
				'insufficient_caps',
				sprintf( 'read_post capability required on post %d.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		$include_settings = ! empty( $args['include_settings'] );
		$content          = (string) $post->post_content;
		$format           = self::detect_format( $post_id );

		$tree           = [];
		$total_modules  = 0;
		$top_sections   = 0;
		$root_offsets   = [];

		if ( in_array( $format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
			$d4 = self::build_d4_outline( $content, $include_settings, $root_offsets );
			foreach ( $d4['tree'] as $node ) {
				$tree[] = $node;
			}
			$total_modules += $d4['total_modules'];
			$top_sections  += $d4['top_level_sections'];
		}

		if ( in_array( $format, [ 'divi_5_blocks', 'mixed' ], true ) ) {
			$d5 = self::build_d5_outline( $content, $include_settings, $root_offsets );
			foreach ( $d5['tree'] as $node ) {
				$tree[] = $node;
			}
			$total_modules += $d5['total_modules'];
			$top_sections  += $d5['top_level_sections'];
		}

		$summary = sprintf(
			'Post %d outline: %d top-level section(s), %d module(s) total (%s).',
			$post_id, $top_sections, $total_modules, $format
		);

		return Envelope::success( $summary, [
			'post_id'            => $post_id,
			'format_detected'    => $format,
			'tree'               => $tree,
			'total_modules'      => $total_modules,
			'top_level_sections' => $top_sections,
		] );
	}

	// ----------------------------------------------------------------------
	// D4 outline walker
	// ----------------------------------------------------------------------

	private static function build_d4_outline( $content, $include_settings, &$root_offsets = [] ) {
		$result = [ 'tree' => [], 'total_modules' => 0, 'top_level_sections' => 0 ];

		if ( '' === $content ) return $result;
		if ( ! preg_match_all( '/\[(\/?)(et_pb_[a-z0-9_]+)([^\]]*)\]/', $content, $matches, PREG_SET_ORDER ) ) {
			return $result;
		}

		$root  = [ 'type' => 'root', 'children' => [] ];
		$stack = [ &$root ];
		$counters = [];
		foreach ( $root_offsets as $type => $offset ) {
			$counters[ '|' . $type ] = (int) $offset;
		}

		foreach ( $matches as $m ) {
			$is_close  = ( '/' === $m[1] );
			$tag       = $m[2];
			$attr_text = trim( $m[3] );
			$self_close = ( '' !== $attr_text && '/' === substr( $attr_text, -1 ) );
			if ( $self_close ) {
				$attr_text = rtrim( substr( $attr_text, 0, -1 ) );
			}
			$known_void = self::is_known_void_module( $tag );

			if ( $is_close ) {
				if ( $known_void ) {
					continue;
				}
				if ( count( $stack ) > 1 ) {
					array_pop( $stack );
				}
				continue;
			}

			$type   = self::d4_tag_to_type( $tag );
			$parent = &$stack[ count( $stack ) - 1 ];
			$parent_path = isset( $parent['id'] ) ? $parent['id'] : '';

			$counter_key = $parent_path . '|' . $type;
			$idx = isset( $counters[ $counter_key ] ) ? $counters[ $counter_key ] : 0;
			$counters[ $counter_key ] = $idx + 1;

			$id_segment = self::type_to_id_prefix( $type ) . $idx;
			$node_id    = ( '' === $parent_path ) ? $id_segment : $parent_path . '.' . $id_segment;

			$node = [ 'type' => $type, 'id' => $node_id ];
			if ( 'module' === $type ) {
				$node['module_type'] = $tag;
				$result['total_modules']++;
			}
			if ( 'section' === $type && '' === $parent_path ) {
				$result['top_level_sections']++;
			}

			$parsed_attrs = ( '' === $attr_text ) ? [] : shortcode_parse_atts( $attr_text );
			if ( ! is_array( $parsed_attrs ) ) $parsed_attrs = [];

			$snippet = self::d4_snippet_from_attrs( $tag, $parsed_attrs );
			if ( '' !== $snippet ) $node['snippet'] = $snippet;
			if ( $include_settings ) $node['settings'] = $parsed_attrs;

			$node['children'] = [];
			$parent['children'][] = $node;

			// Known-void modules never push onto the stack — matches
			// validate_shortcode_structure's own behavior.
			if ( ! $self_close && ! $known_void ) {
				$last_idx = count( $parent['children'] ) - 1;
				$stack[]  = &$parent['children'][ $last_idx ];
			}
			unset( $parent );
		}

		$result['tree'] = $root['children'];

		foreach ( $counters as $key => $value ) {
			if ( '|' === substr( $key, 0, 1 ) ) {
				$type = substr( $key, 1 );
				$root_offsets[ $type ] = $value;
			}
		}

		return $result;
	}

	private static function d4_tag_to_type( $tag ) {
		if ( 'et_pb_section' === $tag || 'et_pb_section_inner' === $tag ) return 'section';
		if ( 'et_pb_row' === $tag || 'et_pb_row_inner' === $tag )         return 'row';
		if ( 'et_pb_column' === $tag || 'et_pb_column_inner' === $tag )   return 'column';
		return 'module';
	}

	private static function type_to_id_prefix( $type ) {
		switch ( $type ) {
			case 'section': return 's';
			case 'row':     return 'r';
			case 'column':  return 'c';
			case 'module':  return 'm';
			default:        return 'x';
		}
	}

	private static function d4_snippet_from_attrs( $tag, $attrs ) {
		// Text-carrying attribute names — matches the set walked by Pro's
		// d4_walk_attrs_text so snippet lookup and substitution stay
		// aligned across integrations.
		$candidates = [ 'title', 'button_text', 'header_text', 'text', 'header', 'admin_label' ];
		foreach ( $candidates as $key ) {
			if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) && '' !== trim( $attrs[ $key ] ) ) {
				$plain = wp_strip_all_tags( $attrs[ $key ] );
				return function_exists( 'mb_strimwidth' )
					? \Royal_MCP\MCP\Support\SafeText::trim_width( $plain, 80, '...' )
					: substr( $plain, 0, 80 );
			}
		}
		return '';
	}

	// ----------------------------------------------------------------------
	// D5 outline walker
	// ----------------------------------------------------------------------

	private static function build_d5_outline( $content, $include_settings, &$root_offsets = [] ) {
		$result = [ 'tree' => [], 'total_modules' => 0, 'top_level_sections' => 0 ];

		if ( '' === $content || false === strpos( $content, '<!-- wp:divi/' ) ) return $result;
		if ( ! function_exists( 'parse_blocks' ) ) return $result;

		$blocks = parse_blocks( $content );
		if ( ! is_array( $blocks ) ) return $result;

		$counters = [];
		foreach ( $root_offsets as $type => $offset ) {
			$counters[ $type ] = (int) $offset;
		}

		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) continue;
			$type = self::d5_block_to_type( $name );
			$idx  = isset( $counters[ $type ] ) ? $counters[ $type ] : 0;
			$counters[ $type ] = $idx + 1;

			$node = self::build_d5_node( $block, '', $idx, $include_settings, $result );
			if ( null !== $node ) {
				$result['tree'][] = $node;
				if ( 'section' === $node['type'] ) {
					$result['top_level_sections']++;
				}
			}
		}

		foreach ( $counters as $type => $value ) {
			$root_offsets[ $type ] = $value;
		}

		return $result;
	}

	private static function build_d5_node( $block, $parent_path, $position_idx, $include_settings, &$result ) {
		$name = isset( $block['blockName'] ) ? $block['blockName'] : '';
		if ( ! is_string( $name ) || 0 !== strpos( $name, 'divi/' ) ) return null;

		$type       = self::d5_block_to_type( $name );
		$id_segment = self::type_to_id_prefix( $type ) . $position_idx;
		$node_id    = ( '' === $parent_path ) ? $id_segment : $parent_path . '.' . $id_segment;

		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
		$node  = [ 'type' => $type, 'id' => $node_id ];

		if ( 'module' === $type ) {
			$node['module_type'] = $name;
			$result['total_modules']++;
		}

		$snippet = self::d5_snippet_from_attrs( $attrs );
		if ( '' !== $snippet ) $node['snippet'] = $snippet;
		if ( $include_settings ) $node['settings'] = $attrs;

		$node['children'] = [];
		$inner = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : [];
		$counters = [];
		foreach ( $inner as $child_block ) {
			$child_name = isset( $child_block['blockName'] ) ? $child_block['blockName'] : '';
			if ( ! is_string( $child_name ) || 0 !== strpos( $child_name, 'divi/' ) ) continue;
			$child_type = self::d5_block_to_type( $child_name );
			$idx = isset( $counters[ $child_type ] ) ? $counters[ $child_type ] : 0;
			$counters[ $child_type ] = $idx + 1;

			$child_node = self::build_d5_node( $child_block, $node_id, $idx, $include_settings, $result );
			if ( null !== $child_node ) {
				$node['children'][] = $child_node;
			}
		}

		return $node;
	}

	private static function d5_block_to_type( $block_name ) {
		if ( 'divi/section' === $block_name ) return 'section';
		if ( 'divi/row' === $block_name )     return 'row';
		if ( 'divi/column' === $block_name )  return 'column';
		return 'module';
	}

	/**
	 * Handler for divi_list_local_templates.
	 *
	 * Enumerates the et_pb_layout CPT (Divi's Library). Cap-gated at
	 * manage_options to match Pro's library-CRUD tools and Divi's own
	 * admin-side access requirements.
	 *
	 * The scope filter dispatches to either:
	 *   - `global`     → tax_query on layout_category=global
	 *   - `layout|section|row|module` → meta_query on _et_pb_module_type
	 *   - `all`        → no filter
	 *
	 * Per-template fields match Pro's divi_library_* handler responses so
	 * downstream tools (Pro's create/update/delete, Free's future
	 * library_get) speak the same shape.
	 */
	private static function handle_list_local_templates( $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Envelope::error(
				'insufficient_caps',
				'manage_options capability required for Divi Library access.'
			);
		}

		$scope = isset( $args['scope'] ) ? sanitize_key( (string) $args['scope'] ) : 'all';
		$allowed_scopes = [ 'all', 'global', 'layout', 'section', 'row', 'module' ];
		if ( ! in_array( $scope, $allowed_scopes, true ) ) {
			return Envelope::error(
				'invalid_args',
				sprintf( 'scope must be one of: %s.', implode( ', ', $allowed_scopes ) ),
				[ 'received' => $scope ]
			);
		}

		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 50;
		if ( $limit <= 0 )   $limit = 50;
		if ( $limit > 500 )  $limit = 500;

		$query_args = [
			'post_type'      => 'et_pb_layout',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'suppress_filters' => false,
		];

		if ( 'global' === $scope ) {
			$query_args['tax_query'] = [ [
				'taxonomy' => 'layout_category',
				'field'    => 'slug',
				'terms'    => 'global',
			] ];
		} elseif ( in_array( $scope, [ 'layout', 'section', 'row', 'module' ], true ) ) {
			$query_args['meta_query'] = [ [
				'key'   => '_et_pb_module_type',
				'value' => $scope,
			] ];
		}

		$query = new \WP_Query( $query_args );
		$templates = [];
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) continue;
			$templates[] = [
				'template_id' => (int) $post->ID,
				'title'       => (string) $post->post_title,
				'layout_type' => (string) ( get_post_meta( $post->ID, '_et_pb_module_type', true ) ?: 'unknown' ),
				'format'      => self::detect_format( $post->ID ),
				'is_global'   => has_term( 'global', 'layout_category', $post->ID ),
				'size_bytes'  => strlen( (string) $post->post_content ),
				'created_at'  => (string) $post->post_date_gmt,
			];
		}

		$summary = sprintf(
			'Found %d Divi library template(s) (scope=%s, limit=%d).',
			count( $templates ), $scope, $limit
		);

		return Envelope::success( $summary, [
			'templates'      => $templates,
			'total_returned' => count( $templates ),
			'scope_applied'  => $scope,
			'limit_applied'  => $limit,
		] );
	}

	/**
	 * Handler for divi_library_get.
	 *
	 * Single-item read from et_pb_layout CPT. Pairs with
	 * divi_list_local_templates for a discover-then-inspect flow. Cap-gated
	 * at manage_options to match the list tool and Pro's library-CRUD.
	 *
	 * Content is returned as a normalized tree via the same build_d4_outline
	 * / build_d5_outline walkers divi_get_page_outline uses — one mental
	 * model for library items and pages. Raw post_content is omitted by
	 * default (2KB budget); opt in via include_raw for byte-diff use cases.
	 */
	private static function handle_library_get( $args ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Envelope::error(
				'insufficient_caps',
				'manage_options capability required for Divi Library access.'
			);
		}

		$template_id = isset( $args['template_id'] ) ? (int) $args['template_id'] : 0;
		if ( $template_id <= 0 ) {
			return Envelope::error(
				'invalid_args',
				'template_id must be a positive integer.',
				[ 'received' => isset( $args['template_id'] ) ? $args['template_id'] : null ]
			);
		}

		$template = get_post( $template_id );
		if ( ! $template instanceof \WP_Post || 'et_pb_layout' !== $template->post_type ) {
			return Envelope::error(
				'template_not_found',
				sprintf( 'Template %d not found in et_pb_layout.', $template_id ),
				[ 'template_id' => $template_id ]
			);
		}

		// Unpublished items only on request; the reply always says the status.
		if ( ! in_array( $template->post_status, [ 'publish', 'private' ], true ) && ! filter_var( $args['include_unpublished'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return Envelope::error(
				'item_not_published',
				sprintf( 'Library item %d is %s. Pass include_unpublished: true to read it anyway.', $template_id, $template->post_status ),
				[ 'template_id' => $template_id, 'status' => (string) $template->post_status ]
			);
		}

		$include_raw = ! empty( $args['include_raw'] );
		$content     = (string) $template->post_content;
		$format      = self::detect_format( $template_id );
		$layout_type = (string) ( get_post_meta( $template_id, '_et_pb_module_type', true ) ?: 'unknown' );

		// Build the outline via the same walkers pages use. Shared root
		// offsets prevent D4/D5 collisions on mixed-format library items.
		$tree          = [];
		$total_modules = 0;
		$top_sections  = 0;
		$root_offsets  = [];

		if ( in_array( $format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
			$d4 = self::build_d4_outline( $content, false, $root_offsets );
			foreach ( $d4['tree'] as $node ) {
				$tree[] = $node;
			}
			$total_modules += $d4['total_modules'];
			$top_sections  += $d4['top_level_sections'];
		}
		if ( in_array( $format, [ 'divi_5_blocks', 'mixed' ], true ) ) {
			$d5 = self::build_d5_outline( $content, false, $root_offsets );
			foreach ( $d5['tree'] as $node ) {
				$tree[] = $node;
			}
			$total_modules += $d5['total_modules'];
			$top_sections  += $d5['top_level_sections'];
		}

		$structured = [
			'template_id'    => $template_id,
			'title'          => (string) $template->post_title,
			'status'         => (string) $template->post_status,
			'layout_type'    => $layout_type,
			'format'         => $format,
			'is_global'      => has_term( 'global', 'layout_category', $template_id ),
			'content_tree'   => $tree,
			'total_modules'  => $total_modules,
			'top_level_sections' => $top_sections,
			'size_bytes'     => strlen( $content ),
			'created_at'     => (string) $template->post_date_gmt,
			'modified_at'    => (string) $template->post_modified_gmt,
		];

		if ( $include_raw ) {
			$structured['raw_content'] = $content;
		}

		$summary = sprintf(
			'Library item %d "%s" — layout_type=%s, format=%s, %d module(s), %d byte(s)%s.',
			$template_id,
			$template->post_title,
			$layout_type,
			$format,
			$total_modules,
			strlen( $content ),
			$include_raw ? ', raw content included' : ''
		);

		return Envelope::success( $summary, $structured );
	}

	/**
	 * Handler for divi_replace_text — Free's first write tool.
	 *
	 * Applies an ordered list of find/replace pairs across the Divi content
	 * of a single post. D4 walks shortcode body-text + text-bearing
	 * attributes (title, button_text, etc.); D5 walks parse_blocks output
	 * substituting in known text-bearing block attrs. @ET-DC@…@ dynamic-
	 * content tokens are preserved verbatim.
	 *
	 * Safety cascade (matches Pro's handle_replace_image pattern):
	 *   1. Umbrella + object cap check (edit_posts + edit_post on target).
	 *   2. Post-existence check → post_not_found.
	 *   3. Builder-session guard via Builder_Safety — overridable with force:true.
	 *   4. Format detection → post_not_divi if content isn't Divi.
	 *   5. Snapshot content-length-before for telemetry.
	 *   6. Walk D4 or D5 per detected format (mixed is refused with mixed_format).
	 *   7. Post-walk validate_shortcode_structure — refuse with
	 *      post_write_would_corrupt if result is invalid.
	 *   8. wp_update_post with wp_slash($content).
	 *   9. assert_divi_meta_flags + purge_divi_static_css post-write.
	 */
	private static function handle_replace_text( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		if ( $post_id <= 0 ) {
			return Envelope::error(
				'invalid_args',
				'post_id must be a positive integer.',
				[ 'received' => isset( $args['post_id'] ) ? $args['post_id'] : null ]
			);
		}

		$replacements = isset( $args['replacements'] ) && is_array( $args['replacements'] )
			? $args['replacements']
			: null;
		if ( null === $replacements || empty( $replacements ) ) {
			return Envelope::error(
				'invalid_args',
				'replacements must be a non-empty array of { find, replace } pairs.'
			);
		}

		// Normalize + validate each pair. Preserve original_index so
		// warnings + per-replacement telemetry point callers at the
		// position in the input array they actually sent, not the
		// compact index of the post-filter array.
		$pairs = [];
		foreach ( $replacements as $i => $pair ) {
			if ( ! is_array( $pair ) || ! isset( $pair['find'] ) || ! isset( $pair['replace'] ) ) {
				return Envelope::error(
					'invalid_args',
					sprintf( 'replacements[%d] must be an object with find + replace string fields.', $i )
				);
			}
			$find = (string) $pair['find'];
			if ( '' === $find ) {
				// Empty find is a no-op; skip rather than error so callers can
				// batch pairs including conditional/optional entries.
				continue;
			}
			$pairs[] = [
				'find'           => $find,
				'replace'        => (string) $pair['replace'],
				'original_index' => (int) $i,
			];
		}
		if ( empty( $pairs ) ) {
			return Envelope::error(
				'invalid_args',
				'replacements contained no non-empty find strings.'
			);
		}

		$case_sensitive = ! empty( $args['case_sensitive'] );
		$force          = filter_var( $args['force'] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return Envelope::error(
				'insufficient_caps',
				sprintf( 'edit_post capability required on post %d.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return Envelope::error(
				'post_not_found',
				sprintf( 'Post %d not found.', $post_id ),
				[ 'post_id' => $post_id ]
			);
		}

		// Builder-session guard: refuse while someone edits the post. Uses
		// WordPress core _edit_lock via Builder_Safety, so any editor open on
		// this post — Divi, block editor, classic — trips the guard.
		if ( ! $force ) {
			$session = Builder_Safety::detect_active_editor_session( $post_id );
			if ( ! empty( $session['active'] ) ) {
				return Envelope::error(
					'builder_session_active',
					'An editor session is currently open on this post. Close the editor or pass force:true to override.',
					[
						'post_id'         => $post_id,
						'builder_session' => $session,
					]
				);
			}
		}

		$format = self::detect_format( $post_id );
		if ( 'not_divi' === $format ) {
			return Envelope::error(
				'post_not_divi',
				sprintf( 'Post %d does not appear to be a Divi-built page.', $post_id ),
				[ 'post_id' => $post_id, 'format_detected' => $format ]
			);
		}

		// On a page that holds Divi 4 shortcodes and Divi 5 blocks side by side the two
		// passes overlap, so the text cannot be replaced safely.
		if ( 'mixed' === $format ) {
			return Envelope::error(
				'mixed_format',
				sprintf( 'Post %d holds Divi 4 shortcodes and Divi 5 blocks side by side. Text cannot be replaced safely on such a page: change it in the Divi Builder, or use wp_replace_in_page / wp_replace_in_post with dry_run first.', $post_id ),
				[ 'post_id' => $post_id, 'format_detected' => $format ]
			);
		}

		// On Divi 5 only text outside tags is searched, so a find value with a tag character could
		// never match as asked.
		if ( 'divi_5_blocks' === $format ) {
			foreach ( $pairs as $pair ) {
				if ( false !== strpos( $pair['find'], '<' ) || false !== strpos( $pair['find'], '>' ) ) {
					return Envelope::error(
						'invalid_args',
						sprintf( 'replacements[%d].find holds < or >. On a Divi 5 page only text is searched, not HTML tags. Nothing was changed. Search for the words alone, or change the markup in the Divi Builder.', (int) $pair['original_index'] ),
						[ 'post_id' => $post_id, 'pair_index' => (int) $pair['original_index'] ]
					);
				}
			}
		}

		// A replace value is text. One that holds builder markup or a dynamic-content token
		// would change the structure of the page, not its words.
		foreach ( $pairs as $pair ) {
			foreach ( self::MARKUP_PATTERNS as $marker => $pattern ) {
				if ( preg_match( $pattern, (string) $pair['replace'] ) ) {
					return Envelope::error(
						'invalid_args',
						sprintf( 'replacements[%d].replace holds builder markup or a dynamic-content token (%s). Only text can be put in. Nothing was changed.', (int) $pair['original_index'], $marker ),
						[ 'post_id' => $post_id, 'pair_index' => (int) $pair['original_index'] ]
					);
				}
			}
		}

		// The parts the reads hide are held apart: they are not searched, counted or changed.
		$parts             = self::hold_content( $post, $format, $pairs );
		$content_before    = $parts[1];
		$parts             = $parts[0];
		$content           = $content_before;
		$per_pair          = [];
		$total             = 0;
		self::$scan_budget = 8 * strlen( $content_before ) + 200000;

		$size              = new \Royal_MCP\MCP\Support\Result_Size( 'divi_replace_text', sprintf( 'the content of post %d', $post_id ), \Royal_MCP\MCP\Support\Field_Size::argument_limit( 'content', 'divi_replace_text' ), strlen( $parts->show( $content_before ) ) );

		foreach ( $pairs as $pair ) {
			$counter = [ 'count' => 0, 'size' => $size ];
			if ( in_array( $format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
				$content = self::d4_walk_text( $content, $pair['find'], $pair['replace'], ! $case_sensitive, $counter );
			}
			if ( 'divi_5_blocks' === $format ) {
				$content = self::d5_raw_walk_text( $content, $pair['find'], $pair['replace'], ! $case_sensitive, $counter );
			}
			$per_pair[ $pair['find'] ] = ( isset( $per_pair[ $pair['find'] ] ) ? $per_pair[ $pair['find'] ] : 0 ) + $counter['count'];
			$total += $counter['count'];
			if ( ! empty( $counter['too_complex'] ) ) {
				self::$scan_budget = null;
				return Envelope::error(
					'content_too_complex',
					sprintf( 'Post %d holds text with so many unfinished dynamic-content openers that it cannot be searched safely. Nothing was changed. Change the text in the Divi Builder.', $post_id ),
					[ 'post_id' => $post_id ]
				);
			}
			if ( ! empty( $counter['unsafe_setting'] ) ) {
				self::$scan_budget = null;
				return Envelope::error(
					'invalid_args',
					sprintf( 'replacements[%d].replace holds a quote or a square bracket, and one of its matches is inside a module setting, where that would end the setting early. Nothing was changed. Leave those characters out, or change that setting in the Divi Builder.', (int) $pair['original_index'] ),
					[ 'post_id' => $post_id, 'pair_index' => (int) $pair['original_index'] ]
				);
			}
		}

		self::$scan_budget = null;

		// Nothing matched: the page is not written at all, and the reply says what was searched.
		if ( 0 === $total ) {
			$nothing = [
				'post_id'                => $post_id,
				'format_detected'        => $format,
				'replacements_applied'   => 0,
				'per_replacement_counts' => $per_pair,
				'written'                => false,
			];
			$summary = sprintf( 'No occurrence found on post %d (format=%s). Nothing was written.', $post_id, $format );
			if ( 'divi_5_blocks' === $format ) {
				$nothing['note'] = 'On a Divi 5 page the module text is searched outside HTML tags, scripts and styles; link addresses, image addresses, other settings and Code modules are not. To change one of those, use the Divi Builder, or wp_replace_in_page / wp_replace_in_post with dry_run first.';
				$summary        .= ' ' . $nothing['note'];
			}
			return Envelope::success( $summary, $nothing );
		}

		// The words may change, the structure may not: the replacements together must not
		// add or remove a module, a block or a dynamic-content token.
		foreach ( self::STRUCTURE_PATTERNS as $marker => $pattern ) {
			preg_match_all( $pattern, $content_before, $markers_before );
			preg_match_all( $pattern, $content, $markers_after );
			if ( $markers_before[0] !== $markers_after[0] ) {
				return Envelope::error(
					'invalid_args',
					sprintf( 'Together the replacements would add or remove builder markup or a dynamic-content token (%s) on post %d. Only text can be changed. Nothing was changed.', $marker, $post_id ),
					[ 'post_id' => $post_id ]
				);
			}
		}

		// Post-walk D4 validation — belt-and-suspenders per every-write policy.
		if ( in_array( $format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
			$val = self::validate_shortcode_structure( $parts->release( $content ) );
			if ( ! $val['valid'] ) {
				return Envelope::error(
					'post_write_would_corrupt',
					'Refusing write — resulting content did not validate. Original content preserved.',
					[
						'post_id' => $post_id,
						'errors'  => $val['errors'],
					]
				);
			}
		}

		$snapshot = self::snapshot_post_content( $post_id );
		$shown    = [ strlen( $parts->show( $content_before ) ), strlen( $parts->show( $content ) ) ];
		$content  = $parts->release( $content );
		$stripped = self::save_would_strip( $content, $parts );
		if ( null !== $stripped ) {
			return $stripped;
		}
		wp_update_post( [ 'ID' => $post_id, 'post_content' => wp_slash( $content ) ] );
		self::assert_divi_meta_flags( $post_id, $format );
		self::purge_divi_static_css( $post_id );

		$undo_envelope = Undo_Store::store( [
			'op'           => 'divi_replace_text',
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => array_merge( (array) $snapshot, [ 'written_sha256' => hash( 'sha256', self::stored_content( $post_id ) ) ] ),
			'summary'      => sprintf( 'Restore prior content of post %d (before divi_replace_text).', $post_id ),
		] );

		// Warn (don't refuse) on \u or \\ in replace values when the stored content differs from what was written.
		$warnings = [];
		$intact   = self::stored_content( $post_id ) === $content;
		foreach ( $pairs as $pair ) {
			if ( ! $intact && ( false !== strpos( $pair['replace'], '\\u' ) || false !== strpos( $pair['replace'], '\\\\' ) ) ) {
				$warnings[] = [
					'code'       => 'backslash_escape_in_replace',
					'message'    => sprintf(
						'replacements[%d].replace contains backslash escape sequences that may not survive to storage as literal backslashes. Verify rendered output.',
						$pair['original_index']
					),
					'pair_index' => $pair['original_index'],
				];
			}
		}

		$summary = sprintf(
			'Replaced %d occurrence(s) across %d pair(s) on post %d (format=%s).',
			$total, count( $pairs ), $post_id, $format
		);

		$structured = [
			'post_id'                => $post_id,
			'format_detected'        => $format,
			'replacements_applied'   => $total,
			'per_replacement_counts' => $per_pair,
			'telemetry'              => [
				'content_length_before' => $shown[0],
				'content_length_after'  => $shown[1] + strlen( self::stored_content( $post_id ) ) - strlen( $content ),
				'content_stored_intact' => self::stored_content( $post_id ) === $content,
				'divi_format'           => $format,
			],
		];
		if ( ! empty( $warnings ) ) {
			$structured['warnings'] = $warnings;
		}

		return Envelope::success( $summary, $structured, $undo_envelope );
	}

	// ----------------------------------------------------------------------
	// Text-substitution walkers: d4_walk_text, d4_walk_attrs_text,
	// d5_raw_walk_text, str_replace_counted
	// ----------------------------------------------------------------------

	/**
	 * Walk Divi 4 shortcode content substituting text in body regions and
	 * text-bearing attribute values. Splits on shortcode boundaries so we
	 * substitute only in text bodies between tags; attribute walking is a
	 * separate pass. Preserves @ET-DC@…@ dynamic-content tokens.
	 */
	private static function d4_walk_text( $content, $find, $replace, $case_insensitive, array &$counter ) {
		if ( $find === '' || $content === '' ) {
			return $content;
		}
		$pattern = '/(\[\/?et_pb_[^\]]*\])/';
		$parts   = preg_split( $pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out     = '';
		foreach ( $parts as $part ) {
			if ( preg_match( '/^\[\/?et_pb_/', $part ) ) {
				$out .= self::d4_walk_attrs_text( $part, $find, $replace, $case_insensitive, $counter );
				continue;
			}
			$out .= self::replace_keeping_tokens( $find, $replace, $part, $case_insensitive, $counter );
		}
		return $out;
	}

	/**
	 * Replace text everywhere except inside a dynamic-content token (Divi 4:
	 * @ET-DC@...@, Divi 5: $variable(...)$). A token is a reference, not text,
	 * and comes back exactly as it was.
	 */
	private static function replace_keeping_tokens( $find, $replace, $text, $case_insensitive, array &$counter ) {
		$text = (string) $text;
		if ( false === strpos( $text, '@ET-DC@' ) && false === strpos( $text, '$variable(' ) ) {
			return self::str_replace_counted( $find, $replace, $text, $case_insensitive, $counter );
		}
		$spans = self::token_spans( $text );
		if ( null === $spans ) {
			$counter['too_complex'] = true;
			return $text;
		}
		$out    = '';
		$offset = 0;
		foreach ( $spans as $span ) {
			$out   .= self::str_replace_counted( $find, $replace, substr( $text, $offset, $span[0] - $offset ), $case_insensitive, $counter );
			$out   .= substr( $text, $span[0], $span[1] - $span[0] );
			$offset = $span[1];
		}
		return $out . self::str_replace_counted( $find, $replace, substr( $text, $offset ), $case_insensitive, $counter );
	}

	/**
	 * Where the dynamic-content tokens of a text start and end, in order. One pass
	 * over the text. An opener that is never closed is ordinary text.
	 *
	 * @return array<int, array{0:int, 1:int}>|null Start and end offset of each token;
	 *         null when the text is too tangled to scan within the work limit.
	 */
	private static function token_spans( $text ) {
		$spans  = [];
		$length = strlen( $text );
		$at     = 0;
		// The work is bounded: a text full of openers that never close cannot make the scan slow.
		// Within a replace call the limit is shared by all its pairs and segments.
		$shared = null !== self::$scan_budget;
		$budget = $shared ? self::$scan_budget : 8 * $length + 200000;
		$d4     = -1;
		$d5     = -1;
		while ( $at < $length ) {
			// Each kind of opener is looked up again only once the scan has passed the one found before.
			if ( false !== $d4 && $d4 < $at ) {
				$d4 = strpos( $text, '@ET-DC@', $at );
			}
			if ( false !== $d5 && $d5 < $at ) {
				$d5 = strpos( $text, '$variable(', $at );
			}
			if ( false === $d4 && false === $d5 ) {
				break;
			}
			if ( false !== $d4 && ( false === $d5 || $d4 < $d5 ) ) {
				// Divi 4: the marker, base64 characters, a closing @.
				$body = strspn( $text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=', $d4 + 7 );
				$end  = $d4 + 7 + $body;
				if ( $body > 0 && $end < $length && '@' === $text[ $end ] ) {
					$spans[] = [ $d4, $end + 1 ];
					$at      = $end + 1;
				} else {
					$at = $d4 + 7;
				}
				continue;
			}
			// Divi 5: $variable( ... )$ with its brackets balanced; brackets inside a quoted value do not count.
			$depth  = 0;
			$quoted = false;
			$end    = null;
			for ( $i = $d5 + 9; $i < $length; $i++ ) {
				if ( --$budget < 0 ) {
					break;
				}
				$char = $text[ $i ];
				if ( $quoted ) {
					if ( '\\' === $char ) {
						$i++;
					} elseif ( '"' === $char ) {
						$quoted = false;
					}
					continue;
				}
				if ( '"' === $char ) {
					$quoted = true;
				} elseif ( '(' === $char ) {
					$depth++;
				} elseif ( ')' === $char ) {
					$depth--;
					if ( 0 === $depth ) {
						if ( $i + 1 < $length && '$' === $text[ $i + 1 ] ) {
							$end = $i + 2;
						}
						break;
					}
				}
			}
			if ( $budget < 0 ) {
				if ( $shared ) {
					self::$scan_budget = -1;
				}
				return null;
			}
			if ( null !== $end ) {
				$spans[] = [ $d5, $end ];
				$at      = $end;
			} else {
				// Never closed: ordinary text. The scan goes on after the opener.
				$at = $d5 + 10;
			}
		}
		if ( $shared ) {
			self::$scan_budget = $budget;
		}
		return $spans;
	}

	private static function d4_walk_attrs_text( $tag, $find, $replace, $case_insensitive, array &$counter ) {
		$text_attrs = [
			'title', 'button_text', 'header_text', 'text', 'sub_text', 'body_text',
			'button_one_text', 'button_two_text', 'quote_text', 'author_name',
			'caption', 'alt', 'placeholder', 'header', 'admin_label',
		];
		return preg_replace_callback(
			'/(\b(' . implode( '|', array_map( 'preg_quote', $text_attrs ) ) . ')=)("([^"]*)"|\'([^\']*)\')/',
			static function ( $m ) use ( $find, $replace, $case_insensitive, &$counter ) {
				$attr_prefix = $m[1];
				$quote_char  = substr( $m[3], 0, 1 );
				$value       = substr( $m[3], 1, -1 );
				$before      = (int) $counter['count'];
				$new_value   = self::replace_keeping_tokens( $find, $replace, $value, $case_insensitive, $counter );
				// A value that would end the setting or the module tag early is not written.
				if ( (int) $counter['count'] > $before && ( false !== strpos( $new_value, $quote_char ) || false !== strpos( $new_value, '[' ) || false !== strpos( $new_value, ']' ) ) ) {
					$counter['unsafe_setting'] = true;
				}
				return $attr_prefix . $quote_char . $new_value . $quote_char;
			},
			$tag
		);
	}

	/** A block delimiter, read the way the block parser reads it. */
	const D5_DELIMITER = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	/** Top-level text settings of a Divi 5 block. */
	const D5_FLAT_TEXT_KEYS = [ 'title', 'text', 'content', 'buttonText', 'body', 'header', 'subtitle', 'caption', 'alt', 'title_text', 'description', 'placeholder' ];

	/** Divi 5 modules whose content is code: left as they are by the text replace. */
	const D5_CODE_BLOCKS = [ 'code', 'fullwidth-code' ];

	/**
	 * Parts of an HTML text that are not text: script and style elements with their bodies,
	 * comments, and tags (a quoted attribute value may hold a >).
	 */
	const HTML_NON_TEXT = '/(<(?:script|style)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?<\/(?:script|style)\s*>|<!--.*?-->|<[a-zA-Z\/!](?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/is';

	/** Keys inside an innerContent value object that hold visible text. */
	const D5_TEXT_SUBKEYS = [ 'text', 'title', 'titleText', 'alt', 'caption', 'label', 'content', 'buttonText', 'description', 'placeholder', 'heading', 'subtitle', 'subheading', 'quote', 'author', 'question', 'answer' ];

	/**
	 * Replace text on a Divi 5 page without parsing and re-serialising the blocks: the text between
	 * block delimiters is searched outside HTML tags, and inside each Divi block's settings only
	 * the string values that hold text are changed. Everything else keeps its exact bytes.
	 */
	private static function d5_raw_walk_text( $content, $find, $replace, $case_insensitive, array &$counter ) {
		if ( '' === $find || '' === $content ) {
			return $content;
		}
		if ( ! preg_match_all( self::D5_DELIMITER, $content, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return self::replace_html_text( $find, $replace, $content, $case_insensitive, $counter );
		}
		$out     = '';
		$at      = 0;
		$in_code = 0;
		foreach ( $matches as $m ) {
			$start = (int) $m[0][1];
			$delim = (string) $m[0][0];
			$raw   = substr( $content, $at, $start - $at );
			// The content of a Code module is code, not text: it is never changed.
			$out  .= $in_code > 0 ? $raw : self::replace_html_text( $find, $replace, $raw, $case_insensitive, $counter );
			$closer    = isset( $m['closer'] ) && '' !== $m['closer'][0];
			$namespace = isset( $m['namespace'] ) ? (string) $m['namespace'][0] : '';
			$is_code   = 'divi/' === $namespace && isset( $m['name'] ) && in_array( (string) $m['name'][0], self::D5_CODE_BLOCKS, true );
			$is_void   = isset( $m['void'] ) && '' !== $m['void'][0];
			if ( $is_code ) {
				if ( $closer ) {
					$in_code = max( 0, $in_code - 1 );
				} elseif ( ! $is_void ) {
					$in_code++;
				}
			}
			if ( ! $closer && ! $is_code && 0 === $in_code && 'divi/' === $namespace && isset( $m['attrs'] ) && '' !== $m['attrs'][0] && $m['attrs'][1] >= 0 ) {
				$json     = rtrim( (string) $m['attrs'][0] );
				$offset   = (int) $m['attrs'][1] - $start;
				$new_json = self::d5_replace_in_attrs( $json, $find, $replace, $case_insensitive, $counter );
				if ( $new_json !== $json ) {
					$delim = substr( $delim, 0, $offset ) . $new_json . substr( $delim, $offset + strlen( $json ) );
				}
			}
			$out .= $delim;
			$at   = $start + strlen( (string) $m[0][0] );
		}
		return $out . ( $in_code > 0 ? substr( $content, $at ) : self::replace_html_text( $find, $replace, substr( $content, $at ), $case_insensitive, $counter ) );
	}

	/**
	 * Replace text inside one block's settings JSON. Only string values on a text path change;
	 * each changed value is written back in the escaping style its old value used, and the
	 * characters that could end the block comment stay escaped.
	 */
	private static function d5_replace_in_attrs( $json, $find, $replace, $case_insensitive, array &$counter ) {
		$strings = self::d5_json_string_values( $json );
		if ( null === $strings ) {
			return $json;
		}
		$edits = [];
		foreach ( $strings as $s ) {
			if ( ! self::d5_is_text_path( $s[2] ) ) {
				continue;
			}
			$literal = substr( $json, $s[0], $s[1] - $s[0] );
			$value   = json_decode( $literal );
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}
			$before  = $counter['count'];
			$changed = self::replace_html_text( $find, $replace, $value, $case_insensitive, $counter );
			if ( $changed === $value ) {
				continue;
			}
			$encoded = self::d5_encode_like( $changed, $literal );
			if ( null === $encoded ) {
				$counter['count'] = $before;
				continue;
			}
			$edits[] = [ $s[0], $s[1], $encoded ];
		}
		foreach ( array_reverse( $edits ) as $e ) {
			$json = substr( $json, 0, $e[0] ) . $e[2] . substr( $json, $e[1] );
		}
		return $json;
	}

	/**
	 * Every string value of a JSON text with its position and path, in order. Object keys are
	 * not values. Null when the text is not JSON this reader can follow.
	 *
	 * @return array<int, array{0:int, 1:int, 2:array}>|null [start, end, path]
	 */
	private static function d5_json_string_values( $json ) {
		$len   = strlen( $json );
		$stack = [];
		$out   = [];
		$i     = 0;
		while ( $i < $len ) {
			$c = $json[ $i ];
			if ( '{' === $c || '[' === $c ) {
				$stack[] = [ 'obj' => '{' === $c, 'key' => null, 'idx' => 0, 'want_key' => '{' === $c ];
				$i++;
				continue;
			}
			if ( '}' === $c || ']' === $c ) {
				if ( ! $stack ) {
					return null;
				}
				array_pop( $stack );
				$i++;
				continue;
			}
			if ( ',' === $c || ':' === $c ) {
				if ( ! $stack ) {
					return null;
				}
				$top = count( $stack ) - 1;
				if ( ',' === $c ) {
					if ( $stack[ $top ]['obj'] ) {
						$stack[ $top ]['want_key'] = true;
					} else {
						$stack[ $top ]['idx']++;
					}
				} else {
					$stack[ $top ]['want_key'] = false;
				}
				$i++;
				continue;
			}
			if ( '"' === $c ) {
				if ( ! preg_match( '/"(?:[^"\\\\]++|\\\\.)*+"/As', $json, $mm, 0, $i ) ) {
					return null;
				}
				$end = $i + strlen( $mm[0] );
				$top = count( $stack ) - 1;
				if ( $top >= 0 && $stack[ $top ]['obj'] && $stack[ $top ]['want_key'] ) {
					$key = json_decode( $mm[0] );
					if ( ! is_string( $key ) ) {
						return null;
					}
					$stack[ $top ]['key'] = $key;
				} else {
					$path = [];
					foreach ( $stack as $frame ) {
						$path[] = $frame['obj'] ? (string) $frame['key'] : (int) $frame['idx'];
					}
					$out[] = [ $i, $end, $path ];
				}
				$i = $end;
				continue;
			}
			$i++;
		}
		return $stack ? null : $out;
	}

	/**
	 * Whether a settings path holds visible text: a top-level text setting, the value of an
	 * innerContent setting for a device and state, or a text key inside such a value. Paths
	 * through link, image, class or id settings never count.
	 */
	private static function d5_is_text_path( array $path ) {
		if ( 1 === count( $path ) ) {
			return is_string( $path[0] ) && in_array( $path[0], self::D5_FLAT_TEXT_KEYS, true );
		}
		$ic = array_search( 'innerContent', $path, true );
		if ( false === $ic ) {
			return false;
		}
		$rest = array_slice( $path, $ic + 1 );
		foreach ( $rest as $seg ) {
			if ( is_string( $seg ) && 1 === preg_match( '/url|link|href|src|class|icon|rel$|target|^id$/i', $seg ) ) {
				return false;
			}
		}
		if ( 2 === count( $rest ) ) {
			return is_string( $rest[0] ) && is_string( $rest[1] );
		}
		$last = end( $rest );
		return count( $rest ) >= 3 && is_string( $last ) && in_array( $last, self::D5_TEXT_SUBKEYS, true );
	}

	/**
	 * A string as a JSON literal in the escaping style of an earlier literal: escaped slashes and
	 * escaped non-ASCII characters only when the old one used them, and the block editor's escapes
	 * for < > & and quotes unless the old literal held those characters raw. A double hyphen is
	 * always escaped so the block comment cannot be ended early. Null when it cannot be encoded.
	 */
	private static function d5_encode_like( $value, $old_literal ) {
		$flags = 0;
		if ( false === strpos( $old_literal, '\\/' ) ) {
			$flags |= JSON_UNESCAPED_SLASHES;
		}
		if ( 1 !== preg_match( '/\\\\u(?!00[0-7])[0-9a-fA-F]{4}/', $old_literal ) ) {
			$flags |= JSON_UNESCAPED_UNICODE;
		}
		$encoded = wp_json_encode( (string) $value, $flags );
		if ( ! is_string( $encoded ) || strlen( $encoded ) < 2 ) {
			return null;
		}
		$inner  = substr( $encoded, 1, -1 );
		$editor = 1 === preg_match( '/\\\\u00(?:3[cCeE]|26|22)/', $old_literal ) || 1 !== preg_match( '/[<>&]/', $old_literal );
		if ( $editor ) {
			$inner = (string) preg_replace_callback(
				'/\\\\(.)/s',
				static function ( $m ) {
					return '"' === $m[1] ? '\\u0022' : $m[0];
				},
				$inner
			);
			$inner = str_replace( [ '<', '>', '&' ], [ '\\u003c', '\\u003e', '\\u0026' ], $inner );
		}
		$inner = str_replace( '--', '\\u002d\\u002d', $inner );
		return '"' . $inner . '"';
	}

	/**
	 * Replace text outside HTML tags, keeping dynamic-content tokens. A find value that holds
	 * a tag character, or a token that holds one, is matched across the whole text instead.
	 */
	private static function replace_html_text( $find, $replace, $text, $case_insensitive, array &$counter ) {
		$text = (string) $text;
		if ( '' === $text || false === strpos( $text, '<' ) || false !== strpos( $find, '<' ) || false !== strpos( $find, '>' ) ) {
			return self::replace_keeping_tokens( $find, $replace, $text, $case_insensitive, $counter );
		}
		if ( false !== strpos( $text, '@ET-DC@' ) || false !== strpos( $text, '$variable(' ) ) {
			$spans = self::token_spans( $text );
			if ( null === $spans ) {
				$counter['too_complex'] = true;
				return $text;
			}
			foreach ( $spans as $span ) {
				$token = substr( $text, $span[0], $span[1] - $span[0] );
				if ( false !== strpos( $token, '<' ) || false !== strpos( $token, '>' ) ) {
					return self::replace_keeping_tokens( $find, $replace, $text, $case_insensitive, $counter );
				}
			}
		}
		$parts = preg_split( self::HTML_NON_TEXT, $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return self::replace_keeping_tokens( $find, $replace, $text, $case_insensitive, $counter );
		}
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 && '' !== $part ) {
				$parts[ $i ] = self::replace_keeping_tokens( $find, $replace, $part, $case_insensitive, $counter );
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Counted string replace. Case-insensitive path uses a Unicode-aware
	 * regex so multi-byte characters (é/É, ü/Ü, Cyrillic, CJK) match
	 * regardless of case. Case-sensitive path uses native str_replace.
	 */
	private static function str_replace_counted( $find, $replace, $subject, $case_insensitive, array &$counter ) {
		if ( '' === $find || '' === $subject ) {
			return $subject;
		}
		if ( isset( $counter['size'] ) ) {
			$counter['size']->replacing( $subject, $find, $replace, $case_insensitive );
		}
		$count = 0;
		if ( $case_insensitive ) {
			$result = preg_replace(
				'/' . preg_quote( $find, '/' ) . '/ui',
				addcslashes( $replace, '\\$' ),
				$subject,
				-1,
				$count
			);
			if ( null === $result ) {
				// preg_replace error (e.g. malformed pattern) — safely no-op.
				return $subject;
			}
		} else {
			$result = str_replace( $find, $replace, $subject, $count );
		}
		$counter['count'] += (int) $count;
		return $result;
	}

	private static function d5_snippet_from_attrs( $attrs ) {
		// Top-level text-carrying keys, close to the flat set the text replace reads.
		$candidates = [ 'title', 'text', 'content', 'buttonText', 'body', 'header', 'subtitle', 'caption', 'admin_label' ];
		foreach ( $candidates as $key ) {
			if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) && '' !== trim( $attrs[ $key ] ) ) {
				$plain = wp_strip_all_tags( $attrs[ $key ] );
				return function_exists( 'mb_strimwidth' )
					? \Royal_MCP\MCP\Support\SafeText::trim_width( $plain, 80, '...' )
					: substr( $plain, 0, 80 );
			}
		}
		return '';
	}

	// ----------------------------------------------------------------------
	// divi_clone_page, divi_replace_image, divi_import_template + helpers
	// ----------------------------------------------------------------------

	public static function handle_clone_page( array $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Envelope::error( 'insufficient_caps', 'edit_posts capability required.' );
		}
		$source_id  = (int) ( $args['source_post_id'] ?? 0 );
		$new_title  = isset( $args['new_title'] ) ? sanitize_text_field( (string) $args['new_title'] ) : '';
		$new_status = isset( $args['new_status'] ) ? sanitize_key( (string) $args['new_status'] ) : 'draft';
		if ( ! in_array( $new_status, [ 'draft', 'publish', 'private', 'pending' ], true ) ) {
			$new_status = 'draft';
		}
		if ( $source_id <= 0 || $new_title === '' ) {
			return Envelope::error( 'invalid_args', 'source_post_id and new_title are required.' );
		}
		$source = get_post( $source_id );
		// One answer for a missing post and one the caller may not read.
		if ( ! $source || 'revision' === $source->post_type || ! \Royal_MCP\MCP\Support\Post_Access::can_read( $source ) ) {
			return Envelope::error( 'source_not_found', 'Source post not found.' );
		}
		if ( \Royal_MCP\MCP\Support\Post_Access::content_withheld( $source ) ) {
			return Envelope::error( 'insufficient_caps', 'This post is password protected; only users who can edit it may copy it.' );
		}
		// A copy carries every builder setting, so it needs edit rights on the source.
		if ( ! current_user_can( 'edit_post', (int) $source->ID ) ) {
			return Envelope::error( 'insufficient_caps', 'Only users who can edit the source page may copy it.' );
		}
		$create_refusal = \Royal_MCP\MCP\Support\Post_Access::create_refusal( $source->post_type, $new_status );
		if ( '' !== $create_refusal ) {
			return Envelope::error( 'insufficient_caps', $create_refusal );
		}

		$format = self::detect_format( $source_id );
		if ( $format === 'not_divi' ) {
			return Envelope::error( 'source_not_divi', 'Source post does not appear to be a Divi-built page.' );
		}
		$content = (string) $source->post_content;

		if ( $format === 'divi_4_shortcodes' || $format === 'mixed' ) {
			$val = self::validate_shortcode_structure( $content );
			if ( ! $val['valid'] ) {
				return Envelope::error( 'source_content_invalid', 'Source post content did not validate.', [ 'errors' => $val['errors'] ] );
			}
		}

		if ( $format === 'divi_5_blocks' || $format === 'mixed' ) {
			$blocks  = parse_blocks( $content );
			$blocks  = self::d5_regenerate_client_ids( $blocks );
			$content = serialize_blocks( $blocks );
		}

		$new_id = wp_insert_post( [
			'post_title'   => $new_title,
			'post_status'  => $new_status,
			'post_type'    => $source->post_type,
			'post_content' => wp_slash( $content ),
			'post_author'  => get_current_user_id() ?: (int) $source->post_author,
			// The page's own fields come along; WordPress makes the slug unique when it must.
			'post_excerpt' => wp_slash( (string) $source->post_excerpt ),
			'post_parent'  => (int) $source->post_parent,
			'menu_order'   => (int) $source->menu_order,
			'post_name'    => (string) $source->post_name,
		], true );
		if ( is_wp_error( $new_id ) ) {
			return Envelope::error( 'insert_failed', $new_id->get_error_message() );
		}

		// The WordPress page template (a blank or full-width template lives there).
		$source_template = get_post_meta( $source_id, '_wp_page_template', true );
		if ( is_string( $source_template ) && '' !== $source_template ) {
			update_post_meta( $new_id, '_wp_page_template', wp_slash( $source_template ) );
		}

		foreach ( self::CLONE_META_KEYS as $key ) {
			$val = get_post_meta( $source_id, $key, true );
			if ( $val !== '' && $val !== null && $val !== false ) {
				update_post_meta( $new_id, $key, wp_slash( $val ) );
			}
		}
		self::assert_divi_meta_flags( (int) $new_id, $format );
		self::purge_divi_static_css( (int) $new_id );

		$shortcode_count = 0;
		$block_count     = 0;
		if ( preg_match_all( '/\[et_pb_[a-z0-9_]+/', $content, $sm ) ) {
			$shortcode_count = count( $sm[0] );
		}
		if ( function_exists( 'parse_blocks' ) ) {
			$flat_blocks = self::flatten_blocks( parse_blocks( $content ) );
			$block_count = count( array_filter( $flat_blocks, static function ( $b ) {
				return is_array( $b ) && isset( $b['blockName'] ) && strpos( (string) $b['blockName'], 'divi/' ) === 0;
			} ) );
		}

		$undo_envelope = Undo_Store::store( [
			'op'           => 'divi_clone_page',
			'target'       => [ 'created_post_id' => (int) $new_id ],
			'pre_op_state' => [ 'created_by_op' => true ],
			'summary'      => sprintf( 'Delete the cloned Divi post %d.', (int) $new_id ),
		] );

		$edit_url = admin_url( 'post.php?post=' . $new_id . '&action=edit' );

		return Envelope::success(
			sprintf( 'Cloned Divi post %d → %d ("%s", format=%s, shortcodes=%d, blocks=%d). Edit: %s',
				$source_id, (int) $new_id, $new_title, $format, $shortcode_count, $block_count, $edit_url
			),
			[
				'new_post_id'      => (int) $new_id,
				'source_post_id'   => $source_id,
				'new_title'        => $new_title,
				'new_status'       => $new_status,
				'format_detected'  => $format,
				'shortcode_count'  => $shortcode_count,
				'block_count'      => $block_count,
				'edit_url'         => $edit_url,
			],
			$undo_envelope
		);
	}

	/** post_content as stored now (read back after a write, so the reply shows what the site kept). */
	private static function stored_content( $post_id ) {
		clean_post_cache( (int) $post_id );
		return (string) get_post_field( 'post_content', (int) $post_id, 'raw' );
	}

	/**
	 * A page's content with its hidden parts held, so a replace neither finds nor changes them.
	 *
	 * @param \WP_Post $post   Page.
	 * @param string   $format See detect_format().
	 * @param array    $texts  The texts of the call.
	 * @return array{0:\Royal_MCP\MCP\Support\Hidden_Parts,1:string}
	 * @throws \Royal_MCP\MCP\Support\Tool_Refusal When the page cannot be read with its hidden parts held.
	 */
	private static function hold_content( \WP_Post $post, $format, array $texts ) {
		$raw   = (string) $post->post_content;
		$parts = new \Royal_MCP\MCP\Support\Hidden_Parts( $raw, $texts );
		$held  = \Royal_MCP\MCP\Server::hold_post_field( $parts, $post );
		if ( $parts->is_all( $held ) || ( $parts->any() && 'divi_4_shortcodes' !== $format && ! $parts->same_form( parse_blocks( $held ), parse_blocks( $raw ) ) ) ) {
			throw \Royal_MCP\MCP\Support\Hidden_Parts::not_searchable( sprintf( 'post %d', $post->ID ) );
		}
		return [ $parts, $held ];
	}

	public static function handle_replace_image( array $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Envelope::error( 'insufficient_caps', 'edit_posts capability required.' );
		}
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$find    = isset( $args['find_url'] ) ? esc_url_raw( (string) $args['find_url'] ) : '';
		$repl    = isset( $args['replace_url'] ) ? esc_url_raw( (string) $args['replace_url'] ) : '';
		$force   = filter_var( $args['force'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( $post_id <= 0 || $find === '' || $repl === '' ) {
			return Envelope::error( 'invalid_args', 'post_id, find_url, and replace_url are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return Envelope::error( 'insufficient_caps', 'edit_post on post_id required.' );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return Envelope::error( 'post_not_found', 'Post not found.' );
		}
		if ( ! $force ) {
			$session = Builder_Safety::detect_active_editor_session( $post_id );
			if ( ! empty( $session['active'] ) ) {
				return Envelope::error(
					'builder_session_active',
					'An editor session is currently open on this post. Close the editor or pass force:true to override.',
					[ 'post_id' => $post_id, 'builder_session' => $session ]
				);
			}
		}
		$format = self::detect_format( $post_id );
		if ( $format === 'not_divi' ) {
			return Envelope::error( 'post_not_divi', 'Post does not appear to be a Divi-built page.' );
		}

		// An address the reads hide is not compared with find_url.
		list( $parts, $content ) = self::hold_content( $post, $format, [ $find, $repl ] );

		$snapshot = self::snapshot_post_content( $post_id );
		$shown    = [ strlen( $parts->show( $content ) ), 0 ];
		$counter  = [ 'count' => 0, 'size' => new \Royal_MCP\MCP\Support\Result_Size( 'divi_replace_image', sprintf( 'the content of post %d', $post_id ), \Royal_MCP\MCP\Support\Field_Size::argument_limit( 'content', 'divi_replace_image' ), strlen( $parts->show( $content ) ) ) ];

		if ( $format === 'divi_4_shortcodes' || $format === 'mixed' ) {
			$content = self::d4_walk_image( $content, $find, $repl, $counter );
		}
		if ( $format === 'divi_5_blocks' || $format === 'mixed' ) {
			$blocks  = parse_blocks( $content );
			$blocks  = self::d5_walk_image( $blocks, $find, $repl, $counter );
			$content = serialize_blocks( $blocks );
		}
		$shown[1] = strlen( $parts->show( $content ) );
		$held     = $content;
		$content  = $parts->release( $held );

		if ( $format === 'divi_4_shortcodes' || $format === 'mixed' ) {
			$val = self::validate_shortcode_structure( $content );
			if ( ! $val['valid'] ) {
				return Envelope::error( 'post_write_would_corrupt', 'Refusing write — resulting content did not validate.', [ 'errors' => $val['errors'] ] );
			}
		}

		// Nothing matched: the page is not saved again.
		if ( 0 === (int) $counter['count'] ) {
			return Envelope::success(
				sprintf( 'No image setting on post %d held that URL (format=%s). Nothing was written.', $post_id, $format ),
				[
					'post_id'         => $post_id,
					'format_detected' => $format,
					'replacements'    => 0,
					'written'         => false,
				]
			);
		}

		$stripped = self::save_would_strip( $content, $parts, $held );
		if ( null !== $stripped ) {
			return $stripped;
		}
		wp_update_post( [ 'ID' => $post_id, 'post_content' => wp_slash( $content ) ] );
		self::assert_divi_meta_flags( $post_id, $format );
		self::purge_divi_static_css( $post_id );

		$undo_envelope = Undo_Store::store( [
			'op'           => 'divi_replace_image',
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => array_merge( (array) $snapshot, [ 'written_sha256' => hash( 'sha256', self::stored_content( $post_id ) ) ] ),
			'summary'      => sprintf( 'Restore prior content of post %d (before divi_replace_image).', $post_id ),
		] );

		return Envelope::success(
			sprintf( 'Replaced %d image URL(s) on post %d (format=%s).', $counter['count'], $post_id, $format ),
			[
				'post_id'         => $post_id,
				'format_detected' => $format,
				'replacements'    => $counter['count'],
				'telemetry'       => [
					'content_length_before' => $shown[0],
					'content_length_after'  => $shown[1] + strlen( self::stored_content( $post_id ) ) - strlen( $content ),
					'content_stored_intact' => self::stored_content( $post_id ) === $content,
					'divi_format'           => (string) $format,
				],
			],
			$undo_envelope
		);
	}

	/**
	 * The refusal for a save that would lose markup: WordPress filters a page's whole content when a
	 * user without the unfiltered_html capability saves it, so markup an administrator put there
	 * would be removed along with the change. Null when the content survives.
	 */
	private static function save_would_strip( $content, ?\Royal_MCP\MCP\Support\Hidden_Parts $parts = null, $held = '' ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return null;
		}
		if ( $parts && ! $parts->survives_save( (string) $held ) ) {
			throw \Royal_MCP\MCP\Support\Hidden_Parts::would_change( 'this page' );
		}
		// Only lost elements or attributes count: the filter also re-spells markup it keeps.
		$shape = static function ( $s ) {
			preg_match_all( '/<([a-z][a-z0-9-]*)\b/i', (string) $s, $tags );
			preg_match_all( '/\s([a-z_:][a-z0-9_:.-]*)\s*=/i', (string) $s, $attrs );
			$names = array_merge( array_map( 'strtolower', $tags[1] ), array_map( static function ( $a ) { return '@' . strtolower( $a ); }, $attrs[1] ) );
			sort( $names );
			return $names;
		};
		if ( $shape( wp_unslash( wp_filter_post_kses( wp_slash( (string) $content ) ) ) ) === $shape( $content ) ) {
			return null;
		}
		return Envelope::error( 'markup_would_be_removed', 'This page holds markup your account may not save (scripts, embeds or similar): WordPress would remove it from the whole page on save. Nothing was written. Ask an administrator to make this change.' );
	}

	public static function handle_import_template( array $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Envelope::error( 'insufficient_caps', 'edit_posts capability required.' );
		}
		// Reads a library item, so it has the library tools' requirement.
		if ( ! current_user_can( 'manage_options' ) ) {
			return Envelope::error( 'insufficient_caps', 'manage_options capability required for Divi Library access.' );
		}
		$target_id   = (int) ( $args['target_post_id'] ?? 0 );
		$template_id = (int) ( $args['template_id'] ?? 0 );
		$mode        = isset( $args['mode'] ) ? sanitize_key( (string) $args['mode'] ) : 'merge';
		$position    = isset( $args['position'] ) ? sanitize_key( (string) $args['position'] ) : 'bottom';
		$force       = filter_var( $args['force'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$allow_other = filter_var( $args['allow_non_divi_target'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( ! in_array( $mode, [ 'merge', 'replace' ], true ) ) $mode = 'merge';
		if ( ! in_array( $position, [ 'top', 'bottom' ], true ) ) $position = 'bottom';
		if ( $target_id <= 0 || $template_id <= 0 ) {
			return Envelope::error( 'invalid_args', 'target_post_id and template_id are required.' );
		}
		$target = get_post( $target_id );
		if ( ! $target ) return Envelope::error( 'target_not_found', 'Target post not found.' );
		$template = get_post( $template_id );
		// Only layouts the caller may read: another user's draft, private or
		// trashed layout gets the same answer as a missing one.
		if ( ! $template || $template->post_type !== 'et_pb_layout' || ! \Royal_MCP\MCP\Support\Post_Access::can_read( $template ) ) {
			return Envelope::error( 'template_not_found', 'Template not found in et_pb_layout.' );
		}
		if ( ! current_user_can( 'edit_post', $target_id ) ) {
			return Envelope::error( 'insufficient_caps', 'edit_post on target_post_id required.' );
		}
		if ( ! $force ) {
			$session = Builder_Safety::detect_active_editor_session( $target_id );
			if ( ! empty( $session['active'] ) ) {
				return Envelope::error(
					'builder_session_active',
					'An editor session is currently open on this post. Close the editor or pass force:true to override.',
					[ 'target_post_id' => $target_id, 'builder_session' => $session ]
				);
			}
		}

		$snapshot        = self::snapshot_post_content( $target_id );
		$tpl_content     = (string) $template->post_content;
		$target_format   = self::detect_format( $target_id );
		$template_format = self::detect_format( $template_id );

		// An empty page can take a layout, and so can any page whose content the layout
		// replaces. Merging into a page with content of its own that was not built with
		// Divi would make a Divi page with foreign content in it.
		if ( 'not_divi' === $target_format && 'merge' === $mode && '' !== trim( (string) $target->post_content ) && ! $allow_other ) {
			return Envelope::error(
				'target_not_divi',
				sprintf( 'Post %d has content that was not built with Divi. Merging a layout into it would turn it into a Divi page with that content in it. Use mode: replace to swap the content for the layout (the old content is kept for undo), or pass allow_non_divi_target:true only if the user asked for the merge.', $target_id ),
				[ 'target_post_id' => $target_id, 'format_detected' => $target_format ]
			);
		}

		if ( $template_format === 'divi_4_shortcodes' || $template_format === 'mixed' ) {
			$val = self::validate_shortcode_structure( $tpl_content );
			if ( ! $val['valid'] ) {
				return Envelope::error( 'template_content_invalid', 'Template content did not validate.', [ 'errors' => $val['errors'] ] );
			}
		}

		$original = (string) $target->post_content;
		if ( $mode === 'replace' ) {
			$new_content = $tpl_content;
		} elseif ( $position === 'top' ) {
			$new_content = $tpl_content . "\n" . $original;
		} else {
			$new_content = $original . "\n" . $tpl_content;
		}

		if ( in_array( $target_format, [ 'divi_4_shortcodes', 'mixed' ], true )
			|| in_array( $template_format, [ 'divi_4_shortcodes', 'mixed' ], true ) ) {
			$val = self::validate_shortcode_structure( $new_content );
			if ( ! $val['valid'] ) {
				return Envelope::error( 'merged_content_invalid', 'Merged content did not validate — refusing write.', [ 'errors' => $val['errors'] ] );
			}
		}

		$stripped = self::save_would_strip( $new_content );
		if ( null !== $stripped ) {
			return $stripped;
		}
		wp_update_post( [ 'ID' => $target_id, 'post_content' => wp_slash( $new_content ) ] );
		$effective_format = $template_format === 'not_divi' ? $target_format : $template_format;
		self::assert_divi_meta_flags( $target_id, $effective_format );
		self::purge_divi_static_css( $target_id );

		$backup_meta_key = self::BACKUP_META_KEY_PREFIX . time() . '_' . strtolower( wp_generate_password( 6, false, false ) );
		update_post_meta( $target_id, $backup_meta_key, wp_slash( $original ) );

		$modules_added = 0;
		if ( preg_match_all( '/\[et_pb_[a-z0-9_]+/', $tpl_content, $mods ) ) $modules_added += count( $mods[0] );
		if ( function_exists( 'parse_blocks' ) ) {
			$blocks_added = count( array_filter( self::flatten_blocks( parse_blocks( $tpl_content ) ), static function ( $b ) {
				return is_array( $b ) && isset( $b['blockName'] ) && strpos( (string) $b['blockName'], 'divi/' ) === 0;
			} ) );
			$modules_added += $blocks_added;
		}

		$undo_envelope = Undo_Store::store( [
			'op'           => 'divi_import_template',
			'target'       => [ 'target_post_id' => $target_id ],
			'pre_op_state' => array_merge( (array) $snapshot, [ 'written_sha256' => hash( 'sha256', self::stored_content( $target_id ) ), 'backup_meta_key' => $backup_meta_key ] ),
			'summary'      => sprintf( 'Restore prior content of post %d (before divi_import_template).', $target_id ),
		] );

		$warnings = [];
		if ( $target_format !== 'not_divi' && $template_format !== 'not_divi' && $target_format !== $template_format ) {
			$warnings[] = sprintf( 'format_mismatch: target=%s, template=%s', $target_format, $template_format );
		}

		return Envelope::success(
			sprintf( 'Applied template %d to post %d (mode=%s, position=%s, modules=%d).', $template_id, $target_id, $mode, $position, $modules_added ),
			[
				'target_post_id'  => $target_id,
				'template_id'     => $template_id,
				'mode'            => $mode,
				'position'        => $position,
				'modules_added'   => $modules_added,
				'backup_meta_key' => $backup_meta_key,
				'warnings'        => $warnings,
				'telemetry'       => [
					'content_length_before' => strlen( (string) ( $snapshot['post_content'] ?? '' ) ),
					'content_length_after'  => strlen( self::stored_content( $target_id ) ),
					'content_stored_intact' => self::stored_content( $target_id ) === $new_content,
					'divi_format'           => (string) $effective_format,
				],
			],
			$undo_envelope
		);
	}

	// ---- helpers below shared by clone_page + replace_image + import_template ----

	private static function d4_walk_image( $content, $old_url, $new_url, array &$counter ) {
		if ( $old_url === '' || $content === '' ) {
			return $content;
		}
		$url_attrs = [
			'src', 'background_image', 'background_url', 'image_url',
			'button_bg_image', 'video_url', 'og_image', 'logo_image_url',
		];
		$pattern = '/\b(' . implode( '|', array_map( 'preg_quote', $url_attrs ) ) . ')=("[^"]*"|\'[^\']*\')/';
		return preg_replace_callback( $pattern, static function ( $m ) use ( $old_url, $new_url, &$counter ) {
			$attr = $m[1];
			$val  = trim( $m[2], "\"'" );
			if ( $val === $old_url ) {
				if ( isset( $counter['size'] ) ) {
					$counter['size']->times( 1, $old_url, $new_url );
				}
				$counter['count']++;
				$quote = $m[2][0] === '"' ? '"' : '\'';
				return $attr . '=' . $quote . $new_url . $quote;
			}
			return $m[0];
		}, $content );
	}

	private static function d5_walk_image( array $blocks, $old_url, $new_url, array &$counter ) {
		$url_keys = [ 'src', 'url', 'imageUrl', 'backgroundImageUrl', 'videoUrl', 'logoUrl', 'href' ];
		$out = [];
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				$out[] = $block;
				continue;
			}
			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				foreach ( $url_keys as $k ) {
					if ( isset( $block['attrs'][ $k ] ) && is_string( $block['attrs'][ $k ] ) && $block['attrs'][ $k ] === $old_url ) {
						if ( isset( $counter['size'] ) ) {
							$counter['size']->times( 1, $old_url, $new_url );
						}
						$block['attrs'][ $k ] = $new_url;
						$counter['count']++;
					}
					if ( isset( $block['attrs'][ $k ] ) && is_array( $block['attrs'][ $k ] ) && ( $block['attrs'][ $k ]['url'] ?? null ) === $old_url ) {
						if ( isset( $counter['size'] ) ) {
							$counter['size']->times( 1, $old_url, $new_url );
						}
						$block['attrs'][ $k ]['url'] = $new_url;
						$counter['count']++;
					}
				}
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::d5_walk_image( $block['innerBlocks'], $old_url, $new_url, $counter );
			}
			$out[] = $block;
		}
		return $out;
	}

	private static function d5_regenerate_client_ids( array $blocks ) {
		$out = [];
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				$out[] = $block;
				continue;
			}
			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) && isset( $block['attrs']['_uid'] ) ) {
				$block['attrs']['_uid'] = self::gen_client_id();
			}
			if ( isset( $block['attrs']['clientId'] ) ) {
				$block['attrs']['clientId'] = self::gen_client_id();
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::d5_regenerate_client_ids( $block['innerBlocks'] );
			}
			$out[] = $block;
		}
		return $out;
	}

	private static function gen_client_id() {
		return bin2hex( random_bytes( 6 ) );
	}

	private static function flatten_blocks( array $blocks ) {
		$out = [];
		foreach ( $blocks as $b ) {
			if ( ! is_array( $b ) ) continue;
			$out[] = $b;
			if ( isset( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$out = array_merge( $out, self::flatten_blocks( $b['innerBlocks'] ) );
			}
		}
		return $out;
	}

	private static function snapshot_post_content( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) return [ 'post_id' => (int) $post_id, 'post_content' => '' ];
		$meta_snap = [];
		foreach ( self::CLONE_META_KEYS as $k ) {
			$v = get_post_meta( (int) $post_id, $k, true );
			if ( $v !== '' && $v !== false ) $meta_snap[ $k ] = $v;
		}
		return [
			'post_id'      => (int) $post_id,
			'post_content' => (string) $post->post_content,
			'meta'         => $meta_snap,
		];
	}
}
