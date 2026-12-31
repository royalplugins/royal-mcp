<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Elementor MCP Integration
 *
 * Registers MCP tools for the Elementor page builder. Only loaded when Elementor
 * is active. Strategy: never generate Elementor JSON from scratch — always work
 * from an existing-known-good source. Atomic widgets (Editor V4, Elementor 4.0+)
 * pass through as opaque blobs since their JSON schema is not publicly documented.
 *
 * Tools:
 *  - elementor_clone_page         — duplicate an existing page with fresh element IDs
 *  - elementor_replace_text       — bulk text substitution across widget settings
 *  - elementor_replace_image      — image URL swap across image-bearing widgets
 *  - elementor_get_page_outline   — extract simplified structure for AI reasoning (<2KB)
 *  - elementor_list_local_templates — enumerate saved templates from the library
 *  - elementor_import_template    — create a new template from a JSON payload
 */
class Elementor {

	/**
	 * Check if Elementor is available.
	 */
	public static function is_available() {
		return class_exists( '\Elementor\Plugin' );
	}

	/** Tools that change Elementor content; they follow Elementor's own role manager. */
	const BUILDER_WRITE_TOOLS = [ 'elementor_clone_page', 'elementor_replace_text', 'elementor_replace_image', 'elementor_import_template', 'elementor_add_widget', 'elementor_apply_template_to_page', 'elementor_rebuild_post_content', 'elementor_rebuild_post_content_bulk' ];

	/**
	 * Whether Elementor keeps the current user out of its editor: their role is excluded in
	 * Elementor's role manager, or (with a post) Elementor says they may not edit that post with it.
	 */
	public static function editor_locked_out( $post_id = 0 ) {
		$excluded = get_option( 'elementor_exclude_user_roles', [] );
		$user     = wp_get_current_user();
		if ( is_array( $excluded ) && $excluded && array_intersect( (array) $user->roles, array_map( 'strval', $excluded ) ) ) {
			return true;
		}
		if ( (int) $post_id > 0 && class_exists( '\Elementor\User' ) && is_callable( [ '\Elementor\User', 'is_current_user_can_edit' ] ) ) {
			return ! \Elementor\User::is_current_user_can_edit( (int) $post_id );
		}
		return false;
	}

	/** Refuse a builder write on a post Elementor does not let the current user edit. */
	private static function assert_builder_post( $post_id ) {
		if ( self::editor_locked_out( $post_id ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'builder_not_allowed', sprintf( 'Elementor does not let you edit post %d with its editor (its role manager or post type settings), so its tools cannot change it for you either. Nothing was changed.', (int) $post_id ) );
		}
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

		return [
			[
				'name'        => 'elementor_clone_page',
				'description' => 'Duplicate an existing Elementor page or post as a new draft. Copies the full _elementor_data tree and regenerates every element ID to avoid duplicates. Also copies the page template, excerpt, parent, order and slug (the draft keeps the slug; WordPress makes it unique when the copy is published). Preserves Container model, legacy section/column, and atomic widgets as-is. Returns the new post ID. The Elementor editor on the new page opens cleanly because IDs are unique within the document.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'source_post_id' => [ 'type' => 'integer', 'description' => 'Post or page ID to clone from. Must have Elementor data.' ],
						'new_title'      => [ 'type' => 'string', 'description' => 'Title for the new post' ],
						'new_status'     => [ 'type' => 'string', 'enum' => [ 'draft', 'publish', 'private', 'pending' ], 'description' => 'Defaults to draft' ],
					],
					'required'   => [ 'source_post_id', 'new_title' ],
				],
			],
			[
				'name'        => 'elementor_replace_text',
				'description' => 'Replace text in the text settings of every widget on one Elementor page (headings, text editor, buttons, image captions, alt and title text on image and gallery widgets, and similar), for classic and Elementor 4 (atomic) widgets. Case-sensitive unless case_insensitive is true. dry_run true reports the match count without writing; expected_count refuses the write unless the match count equals it. sync_attachment_meta true also updates the alt text stored on the media library image, which changes that image everywhere on the site (opt-in). Elementor stores text with HTML entities (&amp;, &mdash;), so when nothing matches and the search text has special characters, try the entity-encoded form. Returns the match count, an undo token and a read-after-write check. Undo is refused when the page was edited since (the token stays valid; force: true restores anyway).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'               => [ 'type' => 'integer' ],
						'find'                  => [ 'type' => 'string', 'description' => 'Text to find' ],
						'replace'               => [ 'type' => 'string', 'description' => 'Text to substitute' ],
						'case_insensitive'      => [ 'type' => 'boolean', 'description' => 'Default false. When true, uses multi-byte-aware case-insensitive matching (handles accented characters like é/É and other unicode case pairs, not just ASCII).' ],
						'dry_run'               => [ 'type' => 'boolean', 'description' => 'Default false. When true, walks the tree and reports match count + sample context without writing. Use to preview a replacement before executing.' ],
						'expected_count'        => [ 'type' => 'integer', 'description' => 'Optional guard: abort the write unless the actual match count equals this value. Pair with a prior dry_run to lock in a safe count.' ],
						'sync_attachment_meta'  => [ 'type' => 'boolean', 'description' => 'Default false. When true AND an image widget nested alt is replaced, also update the underlying WP media attachment _wp_attachment_image_alt postmeta so front-end renders match immediately. Sitewide blast radius (attachment used on multiple pages will change everywhere).' ],
						'force'                 => [ 'type' => 'boolean', 'description' => 'Write even though the page is open in an editor right now. Default false.' ],
					],
					'required'   => [ 'post_id', 'find', 'replace' ],
				],
			],
			[
				'name'        => 'elementor_replace_image',
				'description' => 'Swap image URLs in an Elementor page across all image-bearing widgets (image widget, background image, gallery items, etc.). Optionally also remap WP attachment IDs. Returns count of replacements made, with an undo token that is refused while the page has been edited since unless forced.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'old_url' => [ 'type' => 'string', 'description' => 'URL to find' ],
						'new_url' => [ 'type' => 'string', 'description' => 'URL to replace with' ],
						'old_id'  => [ 'type' => 'integer', 'description' => 'Optional: old WP attachment ID' ],
						'new_id'  => [ 'type' => 'integer', 'description' => 'Optional: new WP attachment ID' ],
						'force'                 => [ 'type' => 'boolean', 'description' => 'Write even though the page is open in an editor right now. Default false.' ],
					],
					'required'   => [ 'post_id', 'old_url', 'new_url' ],
				],
			],
			[
				'name'        => 'elementor_get_page_outline',
				'description' => 'Extract a simplified outline of an Elementor page: section/container hierarchy, widget types per slot, and short text snippets from text-bearing widgets. Returns JSON small enough for an AI to reason over without consuming the full _elementor_data budget (~2KB for typical pages). Useful before calling clone or replace_text to understand the structure first. Optional include_styles=true augments each entry with the widget-level typography, color, spacing, and background settings — useful for AI that needs to reason about visual design, not just content structure (adds ~2-4x to response size).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'        => [ 'type' => 'integer' ],
						'include_styles' => [ 'type' => 'boolean', 'description' => 'When true, each entry includes a styles object with typography, color, spacing, and background settings extracted from the widget/container settings. Default false.' ],
					],
					'required'   => [ 'post_id' ],
				],
			],
			[
				'name'        => 'elementor_get_widget_settings',
				'description' => 'Read the full settings object for a single Elementor element (widget, container, section, or column) by its ID. Use after elementor_get_page_outline to inspect a specific element before proposing a modification. Returns element_type, widget_type (widgets only), depth in the tree, has_children flag, child_count, and the raw settings object. If the element is not found, returns found=false with the count of elements searched (helps diagnose wrong IDs). Requires read_post on the parent post_id.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'    => [ 'type' => 'integer', 'description' => 'The Elementor page/post to search within.' ],
						'element_id' => [ 'type' => 'string',  'description' => 'The Elementor element ID (short hex string, e.g. "a1b2c3d"). Obtained from elementor_get_page_outline or via editing the element.' ],
					],
					'required'   => [ 'post_id', 'element_id' ],
				],
			],
			[
				'name'        => 'elementor_list_local_templates',
				'description' => 'Enumerate saved templates from the Elementor Library (the elementor_library custom post type). Returns id, name, type (page/section/widget/popup/etc.), and date_modified for each. Filter by type if needed. Use this before elementor_import_template to discover available templates.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'type'  => [ 'type' => 'string', 'description' => 'Optional filter by template type (page, section, widget, popup, header, footer, single, archive)' ],
						'limit' => [ 'type' => 'integer', 'description' => 'Max templates to return (default 50)' ],
					],
				],
			],
			[
				'name'        => 'elementor_import_template',
				'description' => 'Create a new Elementor template (in the elementor_library CPT) from a JSON payload. Accepts the structure exported by the Elementor editor (an array of section/container elements, or the full export object, whose page_settings are kept too). Validates top-level shape and stores the data as _elementor_data on a new template post. Returns the new template post ID.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'title'         => [ 'type' => 'string', 'description' => 'Template name' ],
						'template_type' => [ 'type' => 'string', 'description' => 'page, section, widget, popup, header, footer, single, archive. Defaults to page.' ],
						'template_json' => [ 'type' => 'string', 'description' => 'JSON-encoded array of Elementor elements (the export shape)' ],
					],
					'required'   => [ 'title', 'template_json' ],
				],
			],
			[
				'name'        => 'elementor_add_widget',
				'description' => 'Add a new widget or container to an existing Elementor page. Dual-surface: RAW (any widget_type + full settings object) or CURATED (high-frequency widget types with flat parameters the tool expands into the canonical settings object internally, saving tokens). Curated widget_types: container, heading, text-editor, button, image, image-box, icon-box, icon-list, video, divider, spacer. For any other widget_type, supply settings directly. Container widgets can include children inline (one call drops parent + N children, recursive). Atomic widgets (Editor V4, widget_type prefixed a- or e-) pass through opaquely via the raw path. Returns the new element ID + parent context + edit URL. Cap-checked via edit_post on the target post.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'          => [ 'type' => 'integer', 'description' => 'Target post or page ID. Must be Elementor-edited.' ],
						'widget_type'      => [ 'type' => 'string', 'description' => 'Elementor widget slug (e.g. heading, button, html, wp-widget-text), or "container" for a Flexbox container.' ],
						'settings'         => [ 'type' => 'object', 'additionalProperties' => true, 'description' => 'RAW path: full Elementor settings object for this widget. When supplied, raw wins (curated params ignored). Required for non-curated widget_types.' ],
						'parent_id'        => [ 'type' => 'string', 'description' => 'Optional. Element ID to insert under. Must be a container, section, or column. If omitted, appended at document top level.' ],
						'position'         => [ 'type' => 'integer', 'description' => 'Optional. Zero-indexed position within parent. If omitted, appended at end.' ],
						'flex_direction'   => [ 'type' => 'string', 'enum' => [ 'row', 'column' ], 'description' => 'Curated container: row or column. Default column.' ],
						'content_width'    => [ 'type' => 'string', 'enum' => [ 'boxed', 'full' ], 'description' => 'Curated container: boxed or full. Default boxed.' ],
						'children'         => [
							'type'        => 'array',
							'description' => 'Curated container: inline child widget definitions. Each item is an object with widget_type + curated params or settings.',
							'items'       => [ 'type' => 'object', 'additionalProperties' => true ],
						],
						'title'            => [ 'type' => 'string', 'description' => 'Curated heading: title text.' ],
						'header_size'      => [ 'type' => 'string', 'description' => 'Curated heading: HTML tag (h1-h6, div, span, p). Default h2.' ],
						'editor'           => [ 'type' => 'string', 'description' => 'Curated text-editor: HTML content.' ],
						'text'             => [ 'type' => 'string', 'description' => 'Curated button: button label text.' ],
						'link_url'         => [ 'type' => 'string', 'description' => 'Curated button/image/image-box/icon-box: destination URL.' ],
						'link_target'      => [ 'type' => 'string', 'enum' => [ '_blank', '_self' ], 'description' => 'Curated button/image: link target. Default _self.' ],
						'image_url'        => [ 'type' => 'string', 'description' => 'Curated image/image-box: image URL.' ],
						'image_alt'        => [ 'type' => 'string', 'description' => 'Curated image/image-box: image alt text.' ],
						'title_text'       => [ 'type' => 'string', 'description' => 'Curated image-box/icon-box: title text.' ],
						'description_text' => [ 'type' => 'string', 'description' => 'Curated image-box/icon-box: description text.' ],
						'title_size'       => [ 'type' => 'string', 'description' => 'Curated image-box/icon-box: title HTML tag. Default h3.' ],
						'icon'             => [ 'type' => 'string', 'description' => 'Curated icon-box: FontAwesome icon class (e.g. fas fa-check). Library auto-derived from prefix.' ],
						'items'            => [
							'type'        => 'array',
							'description' => 'Curated icon-list: array of { text (required), icon?, link_url? } items.',
							'items'       => [
								'type'       => 'object',
								'properties' => [
									'text'     => [ 'type' => 'string' ],
									'icon'     => [ 'type' => 'string' ],
									'link_url' => [ 'type' => 'string' ],
								],
								'required'   => [ 'text' ],
							],
						],
						'video_url'        => [ 'type' => 'string', 'description' => 'Curated video: YouTube, Vimeo, or Dailymotion URL. Self-hosted / VideoPress require raw mode.' ],
						'aspect_ratio'     => [ 'type' => 'string', 'enum' => [ '169', '219', '43', '32', '11', '916' ], 'description' => 'Curated video: aspect ratio (169 = 16:9). Default 169.' ],
						'autoplay'         => [ 'type' => 'boolean', 'description' => 'Curated video: autoplay. Default false.' ],
						'weight'           => [ 'type' => 'integer', 'description' => 'Curated divider: border thickness in pixels. Default 1.' ],
						'color'            => [ 'type' => 'string', 'description' => 'Curated divider: border color hex (e.g. #000000).' ],
						'space'            => [ 'type' => 'integer', 'description' => 'Curated spacer: height in pixels. Default 50.' ],
						'force'                 => [ 'type' => 'boolean', 'description' => 'Write even though the page is open in an editor right now. Default false.' ],
					],
					'required'   => [ 'post_id', 'widget_type' ],
				],
			],
			[
				'name'        => 'elementor_apply_template_to_page',
				'description' => 'Insert an existing Elementor library template onto a target page. Bridges elementor_list_local_templates (enumerate) and the raw elementor_add_widget primitive with a single call — the same two-click workflow Elementor\'s editor exposes. position="top" prepends, "bottom" (default) appends, "after_element" inserts as sibling immediately after the given element id. Element IDs are regenerated so re-applying the same template multiple times never collides. Returns list of inserted element IDs + edit_url + view_url. Emits an undo token that restores the prior _elementor_data on the target, refused while the page has been edited since unless forced. Cap: edit_post on target_post_id + read_post on template_id.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'template_id'      => [ 'type' => 'integer', 'description' => 'Template post ID from elementor_list_local_templates (must be elementor_library CPT).' ],
						'target_post_id'   => [ 'type' => 'integer', 'description' => 'Page or post to insert the template into. Must be Elementor-edited (has _elementor_data) OR completely empty (will be seeded).' ],
						'position'         => [ 'type' => 'string', 'enum' => [ 'top', 'bottom', 'after_element' ], 'description' => 'Where to insert. Default bottom.' ],
						'after_element_id' => [ 'type' => 'string', 'description' => 'Required when position="after_element". Element id (from elementor_get_page_outline) to insert immediately after.' ],
						'include_unpublished' => [ 'type' => 'boolean', 'description' => 'Default false: only published or private templates are applied. true also applies a draft, pending or scheduled template (never one in the trash).' ],
						'force'                 => [ 'type' => 'boolean', 'description' => 'Write even though the page is open in an editor right now. Default false.' ],
					],
					'required'   => [ 'template_id', 'target_post_id' ],
				],
			],
			[
				'name'        => 'elementor_rebuild_post_content',
				'description' => 'Rebuild a post\'s post_content from its _elementor_data using Elementor\'s own render pipeline. Idempotent by default: skips posts that already have non-empty post_content unless force=true is passed. Fixes pages where post_content is empty (which breaks WP core search, RSS excerpts, SEO auto-descriptions, and read-after-write verification). Returns action=repaired with prior_length + new_length, or action=skipped_populated / no_elementor_data. Emits an undo token capturing prior post_content.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer', 'description' => 'Post/page ID to rebuild.' ],
						'force'   => [ 'type' => 'boolean', 'description' => 'Default false. When true, rebuild even if post_content is already non-empty (destructive — replaces existing content).' ],
					],
					'required'   => [ 'post_id' ],
				],
			],
			[
				'name'        => 'elementor_get_widget_schema',
				'description' => 'Return the control-schema for a single Elementor widget type — the settings vocabulary the widget accepts. Use before elementor_add_widget in RAW mode to know which settings keys are valid, what type each expects, and which are grouped under conditional controls. Response includes widget_type, title, categories, keywords, icon, and a controls array where each entry is { name, type, label, default, section, tab, options?, condition? }. Atomic widgets (prefixed a- or e-) surface as opaque with a note — their schemas are not publicly documented.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'widget_type' => [ 'type' => 'string', 'description' => 'Elementor widget slug (e.g. heading, button, image, icon-box).' ],
					],
					'required'   => [ 'widget_type' ],
				],
			],
			[
				'name'        => 'elementor_list_widget_schemas',
				'description' => 'Enumerate every widget type registered with Elementor on this site — core widgets, third-party plugin widgets, and Editor V4 atomic widgets. Returns { total, widgets } with one { widget_type, title, categories, keywords, icon, is_atomic } entry per widget. Optional category filter narrows to a single category (e.g. "basic", "general", "theme-elements", "woocommerce"). Use before elementor_get_widget_schema to discover what widgets are available, or before elementor_add_widget to confirm a widget_type is registered.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'category' => [ 'type' => 'string', 'description' => 'Optional category to filter by (e.g. "basic", "general", "pro-elements", "woocommerce-elements", "theme-elements").' ],
						'summary'  => [ 'type' => 'boolean', 'description' => 'Return only widget_type and title for each widget, for a much smaller reply. Default false.' ],
					],
				],
			],
			[
				'name'        => 'elementor_list_dynamic_tags',
				'description' => 'Enumerate Elementor dynamic tags registered on this site. Dynamic tags let widget settings pull runtime values (post title, ACF field, user meta, WooCommerce price, etc.) instead of holding a static string. Returns { total, tags } with one { name, title, group, categories } entry per tag. May be empty on sites without Elementor Pro — most dynamic tags ship in Pro. Read-only, no cap check beyond edit_posts.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
			[
				'name'        => 'elementor_rebuild_post_content_bulk',
				'description' => 'Find posts that have Elementor data but empty stored text (so search and SEO tools see nothing) and fill the text in from the Elementor layout, in batches. Pass dry_run=true to preview: it returns up to 200 candidates, the first 20 IDs, and may_be_more. A run repairs up to limit posts (default 50, max 200), lowest IDs first. A page that renders no text is listed under skipped with reason no_text_rendered and stays a candidate: pass after_id (the last_post_id of the reply) to go on past it. It only fills text that is empty; its undo token empties the stored text of the repaired pages again (pages edited since, or open in an editor, are left alone unless forced). Needs edit_posts; only posts the caller can edit are scanned and repaired.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'dry_run'   => [ 'type' => 'boolean', 'description' => 'Default false. When true, report what would be repaired without writing.' ],
						'limit'     => [ 'type' => 'integer', 'description' => 'Max posts to repair in this call. Default 50, max 200.' ],
						'post_type' => [ 'type' => 'string', 'description' => 'Optional post_type filter (e.g. "page" or "post"). Default: all post types.' ],
						'after_id'  => [ 'type' => 'integer', 'description' => 'Only posts with an ID above this one. Pass the last_post_id of the reply before to continue.' ],
					],
				],
			],
		];
	}

	/**
	 * What a post created by a tool looks like now (title, content, Elementor data,
	 * modified time), so its undo can tell whether someone edited it since.
	 */
	public static function created_fingerprint( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return '';
		}
		return md5( $post->post_title . "\0" . $post->post_content . "\0" . (string) get_post_meta( $post->ID, '_elementor_data', true ) . "\0" . $post->post_modified_gmt . ( metadata_exists( 'post', $post->ID, BeBuilder_Store::ITEMS ) ? BeBuilder_Store::fingerprint( $post->ID ) . BeBuilder_Store::options_fingerprint( $post->ID ) : '' ) );
	}

	/**
	 * Execute an Elementor MCP tool.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Tool arguments.
	 * @return mixed Result data.
	 * @throws \Exception If tool fails.
	 */
	public static function execute_tool( $name, $args ) {
		// Umbrella cap check runs BEFORE is_available for anti-fingerprint: unprivileged
		// callers get "no permission" not "Elementor is not active", so plugin presence
		// is not leaked to callers who couldn't use any tool anyway. Every Elementor tool
		// requires at least edit_posts (per-tool cap checks below tighten further for
		// object-level ops like read_post / edit_post on a specific ID).
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'You do not have permission to use Elementor tools.' );
		}

		if ( ! self::is_available() ) {
			throw new \Exception( 'Elementor is not active' );
		}
		if ( in_array( (string) $name, self::BUILDER_WRITE_TOOLS, true ) && self::editor_locked_out() ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'builder_not_allowed', 'Elementor\'s role manager keeps your role out of the Elementor editor, so its tools cannot change Elementor content for you either. Nothing was changed.' );
		}

		switch ( $name ) {
			case 'elementor_clone_page':
				return self::clone_page( $args );

			case 'elementor_replace_text':
				return self::replace_text( $args );

			case 'elementor_replace_image':
				return self::replace_image( $args );

			case 'elementor_get_page_outline':
				return self::get_page_outline( $args );

			case 'elementor_get_widget_settings':
				return self::get_widget_settings( $args );

			case 'elementor_list_local_templates':
				return self::list_local_templates( $args );

			case 'elementor_import_template':
				return self::import_template( $args );

			case 'elementor_add_widget':
				return self::add_widget( $args );

			case 'elementor_apply_template_to_page':
				return self::apply_template_to_page( $args );

			case 'elementor_rebuild_post_content':
				return self::rebuild_post_content( $args );

			case 'elementor_rebuild_post_content_bulk':
				return self::rebuild_post_content_bulk( $args );

			case 'elementor_get_widget_schema':
				return self::get_widget_schema( $args );

			case 'elementor_list_widget_schemas':
				return self::list_widget_schemas( $args );

			case 'elementor_list_dynamic_tags':
				return self::list_dynamic_tags( $args );

			default:
				throw new \Exception( 'Unknown Elementor tool: ' . esc_html( $name ) );
		}
	}

	// ============================================================
	// Tool implementations
	// ============================================================

	/**
	 * Clone an Elementor page or post as a new draft.
	 */
	private static function clone_page( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$source_id = (int) ( $args['source_post_id'] ?? 0 );
		$new_title = sanitize_text_field( $args['new_title'] ?? '' );
		$new_status = isset( $args['new_status'] ) ? sanitize_key( $args['new_status'] ) : 'draft';
		if ( ! in_array( $new_status, [ 'draft', 'publish', 'private', 'pending' ], true ) ) {
			$new_status = 'draft';
		}
		if ( $source_id <= 0 || $new_title === '' ) {
			throw new \Exception( 'source_post_id and new_title are required.' );
		}
		$source = get_post( $source_id );
		// One answer for a missing post and one the caller may not read.
		if ( ! $source || 'revision' === $source->post_type || ! \Royal_MCP\MCP\Support\Post_Access::can_read( $source ) ) {
			throw new \Exception( 'Source post not found.' );
		}
		if ( \Royal_MCP\MCP\Support\Post_Access::content_withheld( $source ) ) {
			throw new \Exception( 'This post is password protected; only users who can edit it may copy it.' );
		}
		// A copy carries every builder setting, so it needs edit rights on the source.
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			throw new \Exception( 'Only users who can edit the source page may copy it.' );
		}
		$create_refusal = \Royal_MCP\MCP\Support\Post_Access::create_refusal( $source->post_type, $new_status );
		if ( '' !== $create_refusal ) {
			throw new \Exception( esc_html( $create_refusal ) );
		}
		$elementor_data = get_post_meta( $source_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Source post does not have Elementor data — was it edited with Elementor?' );
		}

		// Parse, regenerate IDs, re-serialize.
		// Elementor stores _elementor_data as a JSON-encoded string (sometimes
		// already-decoded array depending on filter timing — handle both).
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse source _elementor_data as a JSON array.' );
		}
		$regenerated = self::regenerate_element_ids( $tree );

		// Create the new post.
		$new_post_data = [
			'post_title'   => $new_title,
			'post_status'  => $new_status,
			'post_type'    => $source->post_type,
			'post_author'  => get_current_user_id() ?: $source->post_author,
			// The page's own fields come along; WordPress makes the slug unique when it must.
			'post_excerpt' => wp_slash( (string) $source->post_excerpt ),
			'post_parent'  => (int) $source->post_parent,
			'menu_order'   => (int) $source->menu_order,
			'post_name'    => (string) $source->post_name,
		];
		$new_id = wp_insert_post( $new_post_data, true );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( $new_id->get_error_message() );
		}

		// Copy Elementor meta. _elementor_data is stored as a slashed JSON string;
		// re-encoding from our parsed array gives the same shape.
		// Important: wp_slash before update_post_meta because WP unslashes on read.
		update_post_meta( $new_id, '_elementor_data', wp_slash( wp_json_encode( self::sanitize_tree_for_user( $regenerated ) ) ) );

		// Copy structural Elementor meta to make the editor open cleanly.
		$meta_keys_to_copy = [
			'_elementor_edit_mode',
			'_elementor_template_type',
			'_elementor_version',
			'_elementor_pro_version',
			'_elementor_page_settings',
			'_elementor_page_assets',
		];
		foreach ( $meta_keys_to_copy as $key ) {
			$value = get_post_meta( $source_id, $key, true );
			if ( $value !== '' && $value !== null && $value !== false ) {
				update_post_meta( $new_id, $key, wp_slash( $value ) );
			}
		}

		// The WordPress page template (Elementor Canvas, Full Width and others live there).
		$source_template = get_post_meta( $source_id, '_wp_page_template', true );
		if ( is_string( $source_template ) && '' !== $source_template ) {
			update_post_meta( $new_id, '_wp_page_template', wp_slash( $source_template ) );
		}

		// Set edit mode = 'builder' if it wasn't on source (rare).
		if ( get_post_meta( $new_id, '_elementor_edit_mode', true ) === '' ) {
			update_post_meta( $new_id, '_elementor_edit_mode', 'builder' );
		}

		// Populate post_content from the just-copied _elementor_data. Elementor's
		// editor triggers this on save via Plugin::$instance->db->save_plain_text();
		// bypassing the editor bypasses that write, leaving the clone with an empty
		// post_content — which cascades to broken WP core search, empty auto-SEO
		// descriptions, empty RSS excerpts, and read-after-write verifiers that
		// see nothing on the clone.
		$content_populated = self::populate_post_content_from_elementor( (int) $new_id );

		$cp_undo_envelope = \Royal_MCP\MCP\Undo_Store::store( [
			'op'      => 'elementor_clone_page',
			'summary' => sprintf( 'Delete cloned %s %d ("%s")', $source->post_type, (int) $new_id, \Royal_MCP\MCP\Support\Change_View::clean_label( $new_title ) ),
			'target'  => [ 'new_post_id' => (int) $new_id, 'post_type' => $source->post_type ],
			'pre_op_state' => [
				'created_post_id'     => (int) $new_id,
				'created_fingerprint' => self::created_fingerprint( (int) $new_id ),
			],
		] );

		$cp_edit_url = admin_url( 'post.php?post=' . $new_id . '&action=elementor' );
		$cp_view_url = $new_status === 'publish' ? get_permalink( $new_id ) : get_preview_post_link( $new_id );
		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Cloned %s %d → new %s %d ("%s"). Edit: %s',
				$source->post_type,
				(int) $source_id,
				$source->post_type,
				(int) $new_id,
				$new_title,
				$cp_edit_url
			),
			[
				'new_post_id'       => (int) $new_id,
				'new_title'         => $new_title,
				'new_status'        => $new_status,
				'source_post_id'    => $source_id,
				'edit_url'          => $cp_edit_url,
				'view_url'          => $cp_view_url,
				'content_populated' => $content_populated,
			],
			$cp_undo_envelope
		);
	}

	/**
	 * Build an undo envelope for a mutation of _elementor_data on $post_id.
	 * Captures the prior blob compressed, plus a hash of the data as written
	 * (callers build it right after their write) so undo can tell when the
	 * page was edited since. Returns null if the reverse-state exceeds the
	 * undo size limit (caller then reports "undo not available" + suggests
	 * SiteVault snapshot).
	 */
	private static function build_elementor_data_undo( $op, $post_id, $prior_blob, $summary ) {
		if ( ! \Royal_MCP\MCP\Undo_Store::fits( [ 'prior_elementor_data' => $prior_blob ] ) ) {
			return null;
		}
		return \Royal_MCP\MCP\Undo_Store::store( [
			'op'      => $op,
			'summary' => $summary,
			'target'  => [ 'post_id' => (int) $post_id ],
			'pre_op_state' => [
				'prior_elementor_data' => $prior_blob,
				'written_sha256'       => hash( 'sha256', (string) get_post_meta( $post_id, '_elementor_data', true ) ),
			],
		] );
	}

	/**
	 * True when Elementor's plain-text pass gives no text for this post, so a
	 * rebuild would store nothing. False when it gives text; null when it
	 * cannot be asked.
	 */
	private static function renders_no_text( $post_id ) {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return null;
		}
		try {
			$plugin = \Elementor\Plugin::$instance ?? null;
			if ( ! $plugin || empty( $plugin->db ) || ! method_exists( $plugin->db, 'get_plain_text' ) ) {
				return null;
			}
			// Dynamic values are left out, as they are when Elementor stores the text.
			$tags = $plugin->dynamic_tags ?? null;
			$mode = null;
			if ( $tags && method_exists( $tags, 'get_parsing_mode' ) && method_exists( $tags, 'set_parsing_mode' ) && defined( '\\Elementor\\Core\\DynamicTags\\Manager::MODE_REMOVE' ) ) {
				$mode = $tags->get_parsing_mode();
				$tags->set_parsing_mode( \Elementor\Core\DynamicTags\Manager::MODE_REMOVE );
			}
			$buffers = ob_get_level();
			try {
				$text = (string) $plugin->db->get_plain_text( (int) $post_id );
			} finally {
				// A widget that throws while rendering leaves its output buffer open.
				while ( ob_get_level() > $buffers ) {
					ob_end_clean();
				}
				if ( null !== $mode ) {
					$tags->set_parsing_mode( $mode );
				}
			}
			return '' === trim( $text );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Render post_content from the target's _elementor_data using Elementor's
	 * own plain-text pipeline (Plugin::$instance->db->save_plain_text()). Returns
	 * true on success. Returns false if Elementor's Plugin singleton or its db
	 * component isn't reachable in this request context; caller then leaves
	 * post_content untouched.
	 */
	private static function populate_post_content_from_elementor( $post_id ) {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return false;
		}
		try {
			$plugin = \Elementor\Plugin::$instance ?? null;
			if ( ! $plugin || empty( $plugin->db ) || ! method_exists( $plugin->db, 'save_plain_text' ) ) {
				return false;
			}
			$plugin->db->save_plain_text( (int) $post_id );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Insert an existing Elementor library template onto a target page.
	 * Regenerates element ids so repeated applies never collide. Empty targets
	 * are seeded with _elementor_edit_mode = builder so the editor opens
	 * cleanly after the insert.
	 */
	/** Refuses a write to a page that is open in an editor right now, unless force is passed; previews are not refused. */
	private static function assert_no_open_editor( $post_id, $args ) {
		if ( ! is_array( $args ) || true === ( $args['force'] ?? null ) || \Royal_MCP\MCP\Server::wants_dry_run( (array) $args ) ) {
			return;
		}
		$session = \Royal_MCP\MCP\Support\Builder_Safety::detect_active_editor_session( (int) $post_id );
		if ( ! empty( $session['active'] ) ) {
			throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'builder_session_active', 'This page is open in an editor right now, so a change made here could be overwritten when that person saves. Close the editor, or pass force: true if the user asked to go ahead.', [ 'post_id' => (int) $post_id ] );
		}
	}

	private static function apply_template_to_page( $args ) {
		$template_id       = (int) ( $args['template_id'] ?? 0 );
		$target_post_id    = (int) ( $args['target_post_id'] ?? 0 );
		$position          = isset( $args['position'] ) ? sanitize_key( (string) $args['position'] ) : 'bottom';
		$after_element_id  = isset( $args['after_element_id'] ) ? (string) $args['after_element_id'] : '';

		if ( $template_id <= 0 || $target_post_id <= 0 ) {
			throw new \Exception( 'template_id and target_post_id are required.' );
		}
		if ( ! in_array( $position, [ 'top', 'bottom', 'after_element' ], true ) ) {
			throw new \Exception( 'position must be one of: top, bottom, after_element.' );
		}
		if ( $position === 'after_element' && $after_element_id === '' ) {
			throw new \Exception( 'after_element_id is required when position="after_element".' );
		}

		// Existence checks first so callers get friendly envelope errors instead
		// of thrown cap-check exceptions on non-existent IDs.
		$template_post = get_post( $template_id );
		// One answer for a missing template, one the caller may not read, and
		// a post that is not a library template.
		if ( ! $template_post || $template_post->post_type !== 'elementor_library' || ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $template_post ) ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'template_not_found',
				sprintf( 'No Elementor library template found with id %d.', $template_id ),
				[ 'template_id' => $template_id ]
			);
		}
		$target_post = get_post( $target_post_id );
		if ( ! $target_post ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'target_not_found',
				sprintf( 'No target post found with id %d.', $target_post_id ),
				[ 'target_post_id' => $target_post_id ]
			);
		}

		// Cap checks after existence checks — non-existent IDs already returned
		// friendly envelopes above; unreadable existing IDs still throw.
		if ( ! current_user_can( 'edit_post', $target_post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		self::assert_no_open_editor( $target_post_id, $args );
		self::assert_builder_post( $target_post_id );
		if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $template_id ) ) {
			throw new \Exception( 'read_post capability required on template.' );
		}
		// Only published (or private) library templates unless the caller asks for an unpublished one;
		// a template in the trash is never applied.
		$template_status = (string) $template_post->post_status;
		if ( in_array( $template_status, [ 'trash', 'auto-draft' ], true )
			|| ( ! in_array( $template_status, [ 'publish', 'private' ], true ) && true !== filter_var( $args['include_unpublished'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ) ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'template_not_published',
				'trash' === $template_status
					? sprintf( 'Template %d is in the trash. Nothing was written; restore it first.', $template_id )
					: ( 'auto-draft' === $template_status
						? sprintf( 'Template %d is an unsaved auto-draft, not a template yet. Nothing was written; save it in Elementor first.', $template_id )
						: sprintf( 'Template %d is %s, not published. Nothing was written. Pass include_unpublished: true to apply it anyway.', $template_id, $template_status ) ),
				[ 'template_id' => $template_id, 'status' => $template_status ]
			);
		}

		// Load template _elementor_data.
		$template_data = get_post_meta( $template_id, '_elementor_data', true );
		if ( empty( $template_data ) ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'template_data_invalid',
				sprintf( 'Template %d has no _elementor_data (empty or missing).', $template_id ),
				[ 'template_id' => $template_id ]
			);
		}
		$template_elements = is_string( $template_data ) ? json_decode( $template_data, true ) : $template_data;
		if ( ! is_array( $template_elements ) ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'template_data_invalid',
				sprintf( 'Template %d _elementor_data did not parse as JSON array.', $template_id ),
				[ 'template_id' => $template_id ]
			);
		}

		// Regenerate ids so repeated applies on the same target never collide.
		$template_elements = self::regenerate_element_ids( $template_elements );

		// Load target _elementor_data (empty target seeds to []).
		$target_data = get_post_meta( $target_post_id, '_elementor_data', true );
		$target_edit_mode = (string) get_post_meta( $target_post_id, '_elementor_edit_mode', true );
		$target_elements = [];
		$target_is_empty = true;
		if ( ! empty( $target_data ) ) {
			$decoded = is_string( $target_data ) ? json_decode( $target_data, true ) : $target_data;
			if ( is_array( $decoded ) ) {
				$target_elements = $decoded;
				$target_is_empty = empty( $decoded );
			}
		}
		// Capture prior blob string for the undo reverse-state.
		$prior_target_blob = is_string( $target_data ) ? $target_data : ( ! empty( $target_data ) ? (string) wp_json_encode( $target_data ) : '' );

		// target_not_elementor guard: post has classic post_content AND no Elementor
		// data AND edit_mode isn't builder → user hasn't opened it in the editor
		// yet, so inserting would silently shadow the post_content on save.
		if (
			$target_is_empty
			&& $target_edit_mode !== 'builder'
			&& strlen( (string) $target_post->post_content ) > 0
		) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'target_not_elementor',
				sprintf( 'Target post %d has classic content but has not been opened in Elementor. Open the page in Elementor once (which initializes _elementor_edit_mode and copies content into _elementor_data), then retry.', $target_post_id ),
				[
					'target_post_id'   => $target_post_id,
					'has_post_content' => true,
					'edit_mode'        => $target_edit_mode !== '' ? $target_edit_mode : null,
				]
			);
		}

		// Splice per position.
		if ( $position === 'top' ) {
			$merged = array_merge( $template_elements, $target_elements );
		} elseif ( $position === 'after_element' ) {
			$merged = self::insert_after_element_in_tree( $target_elements, $after_element_id, $template_elements );
			if ( $merged === null ) {
				return \Royal_MCP\MCP\Support\Envelope::error(
					'after_element_not_found',
					sprintf( 'after_element_id "%s" not found anywhere in target post %d.', $after_element_id, $target_post_id ),
					[ 'target_post_id' => $target_post_id, 'after_element_id' => $after_element_id ]
				);
			}
		} else { // bottom (default)
			$merged = array_merge( $target_elements, $template_elements );
		}

		self::refuse_if_stored_markup_would_be_removed( $target_post_id );
		update_post_meta( $target_post_id, '_elementor_data', wp_slash( wp_json_encode( self::sanitize_tree_for_user( $merged ) ) ) );

		// Seed edit_mode = builder if the target didn't have it — makes the
		// editor open cleanly on the freshly-populated page.
		$edit_mode_seeded = false;
		if ( $target_edit_mode !== 'builder' ) {
			update_post_meta( $target_post_id, '_elementor_edit_mode', 'builder' );
			$edit_mode_seeded = true;
		}
		Elementor_Atomic::clear_post_cache( $target_post_id );
		\Royal_MCP\MCP\Support\Post_Write_Hooks::trigger( $target_post_id );

		// Collect top-level inserted element ids for the response.
		$inserted_ids = [];
		foreach ( $template_elements as $el ) {
			if ( is_array( $el ) && isset( $el['id'] ) ) {
				$inserted_ids[] = (string) $el['id'];
			}
		}

		$template_type_terms = wp_get_post_terms( $template_id, 'elementor_library_type', [ 'fields' => 'slugs' ] );
		$template_type = is_array( $template_type_terms ) && ! is_wp_error( $template_type_terms ) && ! empty( $template_type_terms )
			? (string) $template_type_terms[0]
			: 'page';

		$undo_envelope = self::build_elementor_data_undo(
			'elementor_apply_template_to_page',
			$target_post_id,
			$prior_target_blob,
			sprintf( 'Remove template %d ("%s") from post %d (revert %d top-level insert(s))',
				$template_id,
				$template_post->post_title,
				$target_post_id,
				count( $inserted_ids )
			)
		);
		$warnings = [];
		if ( $undo_envelope === null ) {
			$warnings[] = 'undo not available: the earlier layout of the target is over the undo size limit. A SiteVault backup is the way back.';
		}

		$struct = [
			'target_post_id'         => $target_post_id,
			'template_id'            => $template_id,
			'template_title'         => (string) $template_post->post_title,
			'template_type'          => $template_type,
			'position'               => $position,
			'after_element_id'       => $after_element_id !== '' ? $after_element_id : null,
			'inserted_element_ids'   => $inserted_ids,
			'edit_mode_seeded'       => $edit_mode_seeded,
			'edit_url'               => admin_url( 'post.php?post=' . $target_post_id . '&action=elementor' ),
			'view_url'               => $target_post->post_status === 'publish' ? get_permalink( $target_post_id ) : get_preview_post_link( $target_post_id ),
		];
		if ( ! empty( $warnings ) ) {
			$struct['warnings'] = $warnings;
		}

		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Inserted template %d ("%s") into post %d at %s (%d top-level element(s)). Edit: %s',
				$template_id,
				$template_post->post_title,
				$target_post_id,
				$position,
				count( $inserted_ids ),
				$struct['edit_url']
			),
			$struct,
			$undo_envelope
		);
	}

	/**
	 * Insert $insert_elements into $tree as siblings immediately after the
	 * element whose id === $after_id, at whatever nesting level that element
	 * lives. Returns the modified tree, or null if $after_id was not found.
	 */
	private static function insert_after_element_in_tree( $tree, $after_id, $insert_elements ) {
		if ( ! is_array( $tree ) ) {
			return null;
		}
		$out = [];
		$hit_at_this_level = false;
		foreach ( $tree as $index => $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			// If this element itself is the target, append it + inserts + all remaining sibs, done.
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $after_id ) {
				$out[] = $el;
				foreach ( $insert_elements as $insert_el ) {
					$out[] = $insert_el;
				}
				$hit_at_this_level = true;
				// Copy remaining siblings unchanged.
				$tree_indexed = array_values( $tree );
				for ( $j = $index + 1; $j < count( $tree_indexed ); $j++ ) {
					$out[] = $tree_indexed[ $j ];
				}
				return $out;
			}
			// Otherwise recurse into children (if any).
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && ! empty( $el['elements'] ) ) {
				$child_result = self::insert_after_element_in_tree( $el['elements'], $after_id, $insert_elements );
				if ( $child_result !== null ) {
					$el['elements'] = $child_result;
					$out[] = $el;
					// Copy remaining siblings unchanged.
					$tree_indexed = array_values( $tree );
					for ( $j = $index + 1; $j < count( $tree_indexed ); $j++ ) {
						$out[] = $tree_indexed[ $j ];
					}
					return $out;
				}
			}
			$out[] = $el;
		}
		return $hit_at_this_level ? $out : null;
	}

	/**
	 * Repair a single post's post_content by re-running Elementor's render pipeline.
	 * Idempotent by default (skips populated posts unless force=true).
	 */
	private static function rebuild_post_content( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$force   = filter_var( $args['force'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		self::assert_builder_post( $post_id );
		$post = get_post( $post_id );
		if ( ! $post ) {
			throw new \Exception( 'Post not found.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'Post %d has no _elementor_data — nothing to rebuild from.', $post_id ),
				[
					'post_id' => $post_id,
					'action'  => 'no_elementor_data',
					'reason'  => 'Post has no _elementor_data — nothing to rebuild from.',
				]
			);
		}

		$prior_content = (string) $post->post_content;
		$prior_length  = strlen( $prior_content );

		if ( $prior_length > 0 && ! $force ) {
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'Post %d already has post_content (%d chars). Skipped. Pass force=true to rebuild anyway.', $post_id, $prior_length ),
				[
					'post_id'      => $post_id,
					'action'       => 'skipped_populated',
					'reason'       => 'post_content already non-empty. Pass force=true to rebuild anyway.',
					'prior_length' => $prior_length,
				]
			);
		}

		$ok = self::populate_post_content_from_elementor( $post_id );
		if ( ! $ok ) {
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'Post %d render failed — Elementor pipeline not reachable in this context.', $post_id ),
				[
					'post_id' => $post_id,
					'action'  => 'render_failed',
					'reason'  => 'Elementor plugin singleton or db component not reachable in this request context.',
				]
			);
		}

		clean_post_cache( $post_id );
		$new_length = strlen( (string) get_post( $post_id )->post_content ); // audit:null-chain-ok -- post just rebuilt, existence confirmed above

		// Undo envelope — restore prior post_content. Skip token if prior content
		// is over the undo size limit.
		$undo_envelope    = null;
		$warnings         = [];
		if ( ! \Royal_MCP\MCP\Undo_Store::fits( [ 'prior_content' => $prior_content ] ) ) {
			$warnings[] = 'undo not available: the earlier post_content is over the undo size limit. A SiteVault backup is the way back.';
		} else {
			$undo_envelope = \Royal_MCP\MCP\Undo_Store::store( [
				'op'      => 'elementor_rebuild_post_content',
				'summary' => sprintf( 'Restore prior post_content on post %d (%d chars)', $post_id, $prior_length ),
				'target'  => [ 'post_id' => $post_id ],
				'pre_op_state' => [
					'prior_content' => $prior_content,
				],
			] );
		}

		$struct = [
			'post_id'      => $post_id,
			'action'       => 'repaired',
			'prior_length' => $prior_length,
			'new_length'   => $new_length,
			'was_forced'   => $force && $prior_length > 0,
		];
		if ( ! empty( $warnings ) ) {
			$struct['warnings'] = $warnings;
		}

		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Rebuilt post_content on post %d (%d → %d chars)%s.',
				$post_id,
				$prior_length,
				$new_length,
				$undo_envelope !== null ? ', undo available' : ' (undo not available: prior content too large)'
			),
			$struct,
			$undo_envelope
		);
	}

	/**
	 * Scan for posts with _elementor_data + empty post_content and rebuild them
	 * in batch. Supports dry_run preview, limit, and optional post_type filter.
	 */
	private static function rebuild_post_content_bulk( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$dry_run   = \Royal_MCP\MCP\Server::wants_dry_run( (array) $args );
		$limit     = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50;
		$post_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		$after_id  = 0;
		if ( isset( $args['after_id'] ) ) {
			$raw_after = $args['after_id'];
			if ( is_int( $raw_after ) && $raw_after >= 0 ) {
				$after_id = $raw_after;
			} elseif ( is_string( $raw_after ) && preg_match( '/^\d{1,19}\z/', $raw_after ) ) {
				$after_id = (int) $raw_after;
			} else {
				throw new \Exception( 'after_id must be a post ID (a whole number, 0 or more): pass the last_post_id of the reply before. Nothing was changed.' );
			}
		}

		global $wpdb;
		$sql = "SELECT pm.post_id
			FROM {$wpdb->postmeta} pm
			JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			WHERE pm.meta_key = '_elementor_data'
			  AND pm.meta_value != ''
			  AND ( p.post_content = '' OR p.post_content IS NULL )
			  AND p.post_status IN ( 'publish', 'draft', 'private', 'pending', 'future' )";
		$params = [];
		if ( $post_type !== '' ) {
			$sql .= ' AND p.post_type = %s';
			$params[] = $post_type;
		}
		if ( $after_id > 0 ) {
			$sql     .= ' AND p.ID > %d';
			$params[] = $after_id;
		}
		$sql .= ' ORDER BY p.ID ASC LIMIT %d';
		$params[] = $dry_run ? 200 : $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is fixed SQL with placeholders; values bound by prepare()
		$prepared = $wpdb->prepare( $sql, $params );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $prepared comes from prepare() on the line above
		$candidate_ids = array_map( 'intval', (array) $wpdb->get_col( $prepared ) );
		// The query stops at its limit, so a full page means there may be more after its last ID.
		$may_be_more  = count( $candidate_ids ) >= ( $dry_run ? 200 : $limit );
		$last_scanned = $candidate_ids ? max( $candidate_ids ) : null;
		// Only posts the caller could repair, in the preview and in the results.
		$candidate_ids = array_values( array_filter( $candidate_ids, static function ( $pid ) {
			return current_user_can( 'edit_post', $pid ) && ! self::editor_locked_out( $pid );
		} ) );

		if ( $dry_run ) {
			$sample = array_slice( $candidate_ids, 0, 20 );
			$id_display = ! empty( $sample )
				? ' Sample post IDs: ' . implode( ', ', $sample ) . '.'
				: '';
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'Dry run: %d candidate(s) would be repaired.%s Preview only — no writes performed.',
					count( $candidate_ids ),
					$id_display
				),
				[
					'action'          => 'dry_run',
					'candidate_count' => count( $candidate_ids ),
					'may_be_more'     => $may_be_more,
					'last_post_id'    => $last_scanned,
					'sample_post_ids' => $sample,
					'note'            => 'Preview only — no writes performed. Re-run without dry_run to repair.',
				]
			);
		}

		$repaired = [];
		$written  = [];
		$skipped  = [];
		foreach ( $candidate_ids as $pid ) {
			if ( ! current_user_can( 'edit_post', $pid ) ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'edit_post capability missing' ];
				continue;
			}
			if ( self::editor_locked_out( $pid ) ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'Elementor does not let you edit this post with its editor' ];
				continue;
			}
			$post = get_post( $pid );
			if ( ! $post ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'post_not_found' ];
				continue;
			}
			// Re-verify empty on read (races between candidate SELECT and here).
			if ( strlen( (string) $post->post_content ) > 0 ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'post_content_now_populated' ];
				continue;
			}
			// Looked at before anything is saved, so a page with nothing to store is not touched,
			// and neither is one whose text Elementor cannot give.
			$no_text = self::renders_no_text( $pid );
			if ( true === $no_text ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'no_text_rendered' ];
				continue;
			}
			if ( null === $no_text ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'render_failed' ];
				continue;
			}
			$ok = self::populate_post_content_from_elementor( $pid );
			if ( ! $ok ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'render_failed' ];
				continue;
			}
			clean_post_cache( $pid );
			$new_length = strlen( (string) get_post( $pid )->post_content ); // audit:null-chain-ok -- populate_post_content_from_elementor returned true, row exists
			if ( 0 === $new_length ) {
				$skipped[] = [ 'post_id' => $pid, 'reason' => 'no_text_rendered' ];
				continue;
			}
			$repaired[] = [ 'post_id' => $pid, 'new_length' => $new_length ];
			$written[ $pid ] = md5( (string) get_post( $pid )->post_content ); // audit:null-chain-ok -- the post was just repaired
		}
		$bulk_undo = null;
		if ( $repaired ) {
			$bulk_undo = \Royal_MCP\MCP\Undo_Store::store( [
				'op'           => 'elementor_rebuild_post_content_bulk',
				'summary'      => sprintf( 'Empty the stored text of the %d page(s) this repair filled again: %s.', count( $repaired ), implode( ', ', array_keys( $written ) ) ),
				'target'       => [ 'post_ids' => array_keys( $written ) ],
				'pre_op_state' => [ 'written_md5' => $written ],
			] );
		}

		$repaired_ids = array_column( $repaired, 'post_id' );
		$repaired_display = ! empty( $repaired_ids )
			? ' Repaired IDs: ' . implode( ', ', $repaired_ids ) . '.'
			: '';
		$skipped_display = ! empty( $skipped )
			? ' Skipped ' . count( $skipped ) . ' (reasons in structured detail).'
			: '';
		$bulk_struct = [
				'action'           => 'bulk_repair',
				'scanned'          => count( $candidate_ids ),
				'repaired_count'   => count( $repaired ),
				'skipped_count'    => count( $skipped ),
				'repaired'         => $repaired,
				'skipped'          => $skipped,
				'post_type_filter' => $post_type !== '' ? $post_type : null,
				'limit_applied'    => $limit,
				'may_be_more'      => $may_be_more,
				'last_post_id'     => $last_scanned,
		];
		if ( null === $bulk_undo ) {
			$bulk_struct['undo_available'] = false;
			$bulk_struct['undo_reason']    = 'nothing_repaired';
		}
		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Bulk rebuild: %d repaired, %d skipped (scanned %d candidate(s)).%s%s%s',
				count( $repaired ),
				count( $skipped ),
				count( $candidate_ids ),
				$repaired_display,
				$skipped_display,
				null !== $bulk_undo ? ' Undo empties the stored text of the repaired pages again (pages edited since are left alone).' : ''
			),
			$bulk_struct,
			$bulk_undo
		);
	}

	/**
	 * Builder data written for a user without unfiltered_html gets the same
	 * filtering WordPress applies to that user's post content: HTML through
	 * wp_kses_post, link URLs through esc_url_raw.
	 *
	 * @param mixed  $value Element tree or any value inside it.
	 * @param string $key   Key the value is stored under.
	 * @return mixed
	 */
	public static function sanitize_tree_for_user( $value, $key = '' ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return self::without_remote_svg_sources( $value );
		}
		if ( self::is_custom_attributes( $key, $value ) ) {
			return self::without_custom_attributes( $value );
		}
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$value = self::local_svg_source_only( self::map_typed_link_addresses( $value, 'esc_url_raw' ) );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::sanitize_tree_for_user( $v, (string) $k );
			}
			return $value;
		}
		// Objects get the same filtering as arrays: plain objects keep their
		// shape (Elementor stores empty settings as {}), anything else is
		// turned into an array first.
		if ( $value instanceof \stdClass ) {
			foreach ( get_object_vars( $value ) as $k => $v ) {
				$value->$k = self::sanitize_tree_for_user( $v, (string) $k );
			}
			return $value;
		}
		if ( is_object( $value ) ) {
			$as_array = json_decode( (string) wp_json_encode( $value ), true );
			return is_array( $as_array ) ? self::sanitize_tree_for_user( $as_array, $key ) : '';
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( self::is_address_key( $key ) ) {
			return esc_url_raw( $value );
		}
		return wp_strip_all_tags( $value ) !== $value ? wp_kses_post( $value ) : $value;
	}

	/**
	 * Link addresses in a typed setting ({"$$type": ..., "value": ...}), each passed
	 * through $fix: the value of a url setting, and the destination of a link setting
	 * whether it is a plain string or a typed value of any type. Other nodes come back
	 * unchanged.
	 *
	 * @param array|\stdClass $node One node of the element tree.
	 * @param callable        $fix  Takes the address, returns the address to keep.
	 * @return array|\stdClass
	 */
	private static function map_typed_link_addresses( $node, callable $fix ) {
		$get = static function ( $from, $name ) {
			if ( is_array( $from ) ) {
				return array_key_exists( $name, $from ) ? $from[ $name ] : null;
			}
			return $from instanceof \stdClass && property_exists( $from, $name ) ? $from->$name : null;
		};
		$set = static function ( $in, $name, $new ) {
			if ( is_array( $in ) ) {
				$in[ $name ] = $new;
			} elseif ( $in instanceof \stdClass ) {
				$in->$name = $new;
			}
			return $in;
		};
		$type  = $get( $node, '$$type' );
		$inner = $get( $node, 'value' );
		if ( 'url' === $type && is_string( $inner ) ) {
			return $set( $node, 'value', (string) $fix( $inner ) );
		}
		if ( 'link' !== $type || ( ! is_array( $inner ) && ! $inner instanceof \stdClass ) ) {
			return $node;
		}
		$destination = $get( $inner, 'destination' );
		if ( is_string( $destination ) ) {
			return $set( $node, 'value', $set( $inner, 'destination', (string) $fix( $destination ) ) );
		}
		$address = $get( $destination, 'value' );
		if ( is_string( $address ) ) {
			return $set( $node, 'value', $set( $inner, 'destination', $set( $destination, 'value', (string) $fix( $address ) ) ) );
		}
		return $node;
	}

	/**
	 * An SVG source ({"$$type": "svg-src", "value": {"url": ..., "id": ...}}) keeps its address only
	 * when it is on this site: Elementor fetches the file on the server to inline it, so an outside
	 * address would make the site download whatever it points to. The media library id is kept.
	 *
	 * @param array|\stdClass $node One node of the element tree.
	 * @return array|\stdClass
	 */
	private static function local_svg_source_only( $node ) {
		if ( 'svg-src' !== self::node_get( $node, '$$type' ) ) {
			return $node;
		}
		$inner = self::node_get( $node, 'value' );
		$part  = self::node_get( $inner, 'url' );
		// The address is a plain string or a typed url value ({"$$type": "url", "value": ...}).
		$url = is_string( $part ) ? $part : self::node_get( $part, 'value' );
		if ( ! is_string( $url ) || '' === $url ) {
			return $node;
		}
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$ok   = '' !== $home && $host === $home && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), [ 'http', 'https' ], true );
		return $ok ? $node : self::node_set( $node, 'value', self::node_set( $inner, 'url', null ) );
	}

	/** The whole tree with every SVG source pointing outside this site emptied (see local_svg_source_only()). */
	private static function without_remote_svg_sources( $value ) {
		if ( is_array( $value ) ) {
			$value = self::local_svg_source_only( $value );
			foreach ( $value as $k => $v ) {
				if ( is_array( $v ) || $v instanceof \stdClass ) {
					$value[ $k ] = self::without_remote_svg_sources( $v );
				}
			}
		} elseif ( $value instanceof \stdClass ) {
			$value = self::local_svg_source_only( $value );
			foreach ( get_object_vars( $value ) as $k => $v ) {
				if ( is_array( $v ) || $v instanceof \stdClass ) {
					$value->$k = self::without_remote_svg_sources( $v );
				}
			}
		}
		return $value;
	}

	/** Whether a setting key holds a link address (url, any *_url, href, destination). */
	private static function is_address_key( $key ) {
		$key = (string) $key;
		return 'url' === $key || '_url' === substr( $key, -4 ) || 'href' === $key || 'destination' === $key;
	}

	/** A named part of a tree node that may be an array or a plain object; null when absent. */
	private static function node_get( $from, $name ) {
		if ( is_array( $from ) ) {
			return array_key_exists( $name, $from ) ? $from[ $name ] : null;
		}
		return $from instanceof \stdClass && property_exists( $from, $name ) ? $from->$name : null;
	}

	/** The node with a named part replaced. */
	private static function node_set( $in, $name, $new ) {
		if ( is_array( $in ) ) {
			$in[ $name ] = $new;
		} elseif ( $in instanceof \stdClass ) {
			$in->$name = $new;
		}
		return $in;
	}

	/**
	 * Whether a node holds custom HTML attributes: the setting named attributes in any
	 * shape, or a typed attributes setting anywhere.
	 *
	 * @param string $key  Key the node is stored under.
	 * @param mixed  $node Node of the element tree.
	 * @return bool
	 */
	private static function is_custom_attributes( $key, $node ) {
		if ( 'attributes' === $key ) {
			return true;
		}
		return 'attributes' === self::node_get( $node, '$$type' );
	}

	/** Whether a custom attributes node sets nothing. */
	private static function custom_attributes_empty( $node ) {
		if ( is_string( $node ) ) {
			return '' === trim( $node );
		}
		if ( null !== self::node_get( $node, '$$type' ) ) {
			$node = self::node_get( $node, 'value' );
		}
		return is_scalar( $node ) || null === $node ? '' === trim( (string) $node ) : [] === (array) $node;
	}

	/**
	 * The node with its custom attributes taken out, keeping its kind. Custom attributes
	 * are printed into the page as written, so only users who may save unfiltered HTML
	 * may set them.
	 *
	 * @param mixed $node Node of the element tree.
	 * @return mixed
	 */
	private static function without_custom_attributes( $node ) {
		if ( null !== self::node_get( $node, '$$type' ) ) {
			return self::node_set( $node, 'value', [] );
		}
		if ( $node instanceof \stdClass ) {
			return new \stdClass();
		}
		return is_array( $node ) ? [] : '';
	}

	/**
	 * Refuse a write by a user without unfiltered_html when the page already
	 * holds markup that filtering would remove (a script, iframe or form an
	 * administrator added). Saving any part of the page filters all of it, so
	 * the write would silently strip that markup.
	 *
	 * @param int $post_id Page whose stored builder data is checked.
	 * @throws \Exception When the write must not go ahead.
	 */
	private static function refuse_if_stored_markup_would_be_removed( $post_id ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return;
		}
		$stored = get_post_meta( (int) $post_id, '_elementor_data', true );
		$tree   = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
		if ( is_array( $tree ) && self::filtering_removes_markup( $tree ) ) {
			throw new \Exception( 'This page holds HTML your account may not save (for example a script, iframe or form added by an administrator). Editing it would remove that HTML, so nothing was changed. Ask an administrator to make this edit.' );
		}
	}

	/**
	 * True when sanitize_tree_for_user() would drop a tag, attribute or link
	 * protocol, or empty a link, anywhere in the value. Changes that only
	 * normalise markup (entities, quotes) do not count.
	 *
	 * @param mixed  $value Element tree or any value inside it.
	 * @param string $key   Key the value is stored under.
	 */
	private static function filtering_removes_markup( $value, $key = '' ) {
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$dropped = false;
			self::map_typed_link_addresses(
				$value,
				static function ( $address ) use ( &$dropped ) {
					$dropped = $dropped || ( '' !== trim( $address ) && '' === esc_url_raw( $address ) );
					return $address;
				}
			);
			if ( $dropped ) {
				return true;
			}
		}
		if ( self::is_custom_attributes( $key, $value ) ) {
			return ! self::custom_attributes_empty( $value );
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $k => $v ) {
				if ( self::filtering_removes_markup( $v, (string) $k ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}
		if ( self::is_address_key( $key ) ) {
			return '' === esc_url_raw( $value );
		}
		if ( wp_strip_all_tags( $value ) === $value ) {
			return false;
		}
		return self::kses_removes_something( $value );
	}

	/**
	 * Filter the HTML twice: with the post allowlist, and with that allowlist
	 * widened to every tag, attribute and protocol the HTML uses. Both passes
	 * normalise the same way, so any difference is something the post
	 * allowlist removed. Markup that cannot be scanned counts as removed.
	 */
	private static function kses_removes_something( $html ) {
		if ( false === preg_match_all( '/<\s*\/?\s*([a-z][a-z0-9-]*)/i', $html, $tags ) || false === preg_match_all( '/([a-z_:][-a-z0-9_:.]*)\s*=/i', $html, $attrs ) ) {
			return true;
		}
		$attr_set = array_fill_keys( array_map( 'strtolower', $attrs[1] ), true );
		$allowed  = wp_kses_allowed_html( 'post' );
		foreach ( array_unique( array_map( 'strtolower', $tags[1] ) ) as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) || ! is_array( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = [];
			}
		}
		foreach ( $allowed as $tag => $tag_attrs ) {
			$allowed[ $tag ] = array_merge( is_array( $tag_attrs ) ? $tag_attrs : [], $attr_set );
		}
		$filtered = wp_kses_post( $html );
		// A tag the filter could not parse comes back as visible text.
		$as_text = '/&lt;\s*\/?\s*[a-z]/i';
		if ( (int) preg_match_all( $as_text, $filtered ) > (int) preg_match_all( $as_text, $html ) ) {
			return true;
		}
		$protocols = array_unique( array_merge( wp_allowed_protocols(), [ 'javascript', 'vbscript', 'data' ] ) );
		return $filtered !== wp_kses( $html, $allowed, $protocols );
	}

	/**
	 * Walk an Elementor element tree and replace every element's id with a fresh random 8-char hex.
	 * Preserves all other fields. Recurses into nested elements.
	 *
	 * @param array $elements
	 * @return array
	 */
	private static function regenerate_element_ids( $elements ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			if ( isset( $el['id'] ) ) {
				$el['id'] = self::generate_element_id();
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::regenerate_element_ids( $el['elements'] );
			}
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Generate an 8-character hex element ID matching Elementor's format.
	 */
	private static function generate_element_id() {
		// random_bytes(4) → 4 bytes → bin2hex → 8 chars. Matches Elementor's
		// internal format (its editor generates IDs via random hex too).
		return bin2hex( random_bytes( 4 ) );
	}

	/**
	 * Replace text in known text-bearing widget settings.
	 */
	private static function replace_text( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$find = (string) ( $args['find'] ?? '' );
		$replace = (string) ( $args['replace'] ?? '' );
		$case_insensitive     = ! empty( $args['case_insensitive'] );
		$sync_attachment_meta = ! empty( $args['sync_attachment_meta'] );
		$dry_run              = \Royal_MCP\MCP\Server::wants_dry_run( (array) $args );
		$expected_count       = array_key_exists( 'expected_count', $args ) ? (int) $args['expected_count'] : null;
		if ( $post_id <= 0 || $find === '' ) {
			throw new \Exception( 'post_id and find are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		self::assert_no_open_editor( $post_id, $args );
		self::assert_builder_post( $post_id );
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$prior_blob = is_string( $elementor_data ) ? $elementor_data : (string) wp_json_encode( $elementor_data );
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		// The parts the reads hide are held apart: they are not searched, counted or changed.
		$parts   = new \Royal_MCP\MCP\Support\Hidden_Parts( $prior_blob, $find, $replace );
		$tree    = \Royal_MCP\MCP\Server::hold_elementor_tree( $parts, $post_id, $tree );
		// Each text is measured before it is changed, so a result over the size limit is never built.
		$counter = [ 'count' => 0, 'size' => new \Royal_MCP\MCP\Support\Result_Size( 'elementor_replace_text', sprintf( 'the Elementor layout of post %d', $post_id ), \Royal_MCP\MCP\Support\Field_Size::limit( '_elementor_data', 'elementor_replace_text' ), \Royal_MCP\MCP\Support\Result_Size::of_json( $parts->show( $tree ) ), true ) ];
		$attachment_alt_updates = [];
		$updated = self::walk_widgets_text( $tree, $find, $replace, $case_insensitive, $counter, $attachment_alt_updates );
		$match_count = (int) $counter['count'];

		// dry_run: return match count + sample context without writing.
		if ( $dry_run ) {
			$sample = $parts->show( (string) ( $counter['sample_before'] ?? '' ) );
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'Dry run: %d occurrence(s) of "%s" on post %d.', $match_count, $find, $post_id ),
				[
					'post_id'        => $post_id,
					'matches'        => $match_count,
					'find'           => $find,
					'replace'        => $replace,
					'written'        => false,
					'sample_context' => $sample,
					'note'           => 'Preview only — no writes performed. Omit dry_run to execute.',
				]
			);
		}

		// expected_count guard: abort without writing when actual match count
		// differs from what the caller pre-committed to.
		if ( $expected_count !== null && $match_count !== $expected_count ) {
			return \Royal_MCP\MCP\Support\Envelope::error(
				'expected_count_mismatch',
				sprintf( 'Expected %d match(es) for "%s" on post %d, found %d. No write performed.', $expected_count, $find, $post_id, $match_count ),
				[
					'post_id'        => $post_id,
					'find'           => $find,
					'expected_count' => $expected_count,
					'actual_count'   => $match_count,
					'written'        => false,
				]
			);
		}

		// Nothing matched: the page is not saved again.
		if ( 0 === (int) $match_count ) {
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'No occurrence of "%s" on post %d. Nothing was written.', $find, $post_id ),
				[
					'post_id'      => $post_id,
					'find'         => $find,
					'matches'      => 0,
					'replacements' => 0,
					'written'      => false,
				]
			);
		}

		self::refuse_if_stored_markup_would_be_removed( $post_id );
		$written_blob = self::tree_to_store( $post_id, $updated, $parts );
		update_post_meta( $post_id, '_elementor_data', wp_slash( $written_blob ) );
		Elementor_Atomic::clear_post_cache( $post_id );
		// Same save signal and modified date as Royal MCP's other post writes.
		\Royal_MCP\MCP\Support\Post_Write_Hooks::trigger( $post_id );

		// Sync attachment postmeta only when the caller explicitly opted in.
		// Blast-radius awareness: a single attachment used across many pages
		// will change alt sitewide — opt-in avoids surprising this caller's
		// scope.
		$synced_attachments = [];
		if ( $sync_attachment_meta && ! empty( $attachment_alt_updates ) ) {
			foreach ( $attachment_alt_updates as $attachment_id => $new_alt ) {
				$attachment_id = (int) $attachment_id;
				// The media tools return an alt text as stored, so one with a hidden part is not copied there.
				if ( $attachment_id <= 0 || $parts->holds( $new_alt ) ) {
					continue;
				}
				$attachment = get_post( $attachment_id );
				if ( ! $attachment || $attachment->post_type !== 'attachment' ) {
					continue;
				}
				if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
					continue;
				}
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( (string) $new_alt ) );
				$synced_attachments[] = $attachment_id;
			}
		}

		$undo_envelope = self::build_elementor_data_undo(
			'elementor_replace_text',
			$post_id,
			$prior_blob,
			sprintf( 'Restore _elementor_data on post %d (revert %d text replacement(s))', $post_id, $match_count )
		);
		$warnings = [];
		if ( $undo_envelope === null && $match_count > 0 ) {
			$warnings[] = 'undo not available: the earlier layout is over the undo size limit. A SiteVault backup is the way back.';
		}

		// Read-after-write verification: fetch fresh post_meta so the response
		// reflects what actually landed in the DB (WP core may transform via
		// filters; verify by measuring).
		wp_cache_delete( $post_id, 'post_meta' );
		$post_write_blob = (string) get_post_meta( $post_id, '_elementor_data', true );
		$verified        = $post_write_blob === $written_blob || json_decode( $post_write_blob, true ) === json_decode( $written_blob, true );

		// Sample context around the first hit for AI-visible confirmation.
		$sample = $match_count > 0 && $replace !== '' ? $parts->show( (string) ( $counter['sample_after'] ?? '' ) ) : '';

		// HTML entity hint: when the caller searched for a special character
		// with 0 matches, the blob likely stores it entity-encoded (& → &amp;
		// etc.). Surface a diagnostic without silently normalizing.
		$hint = null;
		if ( $match_count === 0 && preg_match( '/[<>&"\']/', $find ) === 1 ) {
			$hint = 'note: _elementor_data stores text with HTML entities (& → &amp;, < → &lt;, > → &gt;, " → &quot;, \' → &#39;). Retry with the HTML-encoded form of your search term.';
		}

		$struct = [
			'post_id'             => $post_id,
			'replacements'        => $match_count,
			'find'                => $find,
			'replace'             => $replace,
			'synced_attachments'  => $synced_attachments,
			'verified'            => $verified,
			'written'             => true,
			'sample'              => $sample,
		];
		if ( $hint !== null ) {
			$struct['hint'] = $hint;
		}
		if ( ! empty( $warnings ) ) {
			$struct['warnings'] = $warnings;
		}

		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Replaced %d occurrence(s) of "%s" on post %d%s.',
				$match_count,
				$find,
				$post_id,
				$undo_envelope !== null ? ', undo available' : ' (undo not available)'
			),
			$struct,
			$undo_envelope
		);
	}

	/**
	 * A changed tree as the JSON to store: hidden parts back in place, limited to what this user may
	 * save. Refused when that would change a hidden part.
	 */
	private static function tree_to_store( $post_id, array $tree, \Royal_MCP\MCP\Support\Hidden_Parts $parts ) {
		if ( ! $parts->survives( $tree, [ __CLASS__, 'sanitize_tree_for_user' ] ) ) {
			throw \Royal_MCP\MCP\Support\Hidden_Parts::would_change( sprintf( 'the Elementor layout of post %d', (int) $post_id ) );
		}
		return (string) wp_json_encode( self::sanitize_tree_for_user( $parts->release( $tree ) ) );
	}

	/**
	 * Recursively walk widgets and substitute text in known text-bearing fields.
	 * Elementor 4 atomic widgets are handled by Elementor_Atomic (their typed
	 * text props only).
	 */
	private static function walk_widgets_text( $elements, $find, $replace, $case_insensitive, &$counter, &$attachment_alt_updates = null ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		// Known text-bearing setting keys per widget type. Conservative list —
		// widgets not in this map have their settings left alone. Covers Container
		// model + legacy section/column model.
		$text_fields = [
			'heading'        => [ 'title' ],
			'text-editor'    => [ 'editor' ],
			'button'         => [ 'text' ],
			'image'          => [ 'caption' ],
			'image-box'      => [ 'title_text', 'description_text' ],
			'icon-box'       => [ 'title_text', 'description_text' ],
			'icon-list'      => [ 'icon_list' ], // array — handled per-item below
			'video'          => [ 'caption' ],
			'testimonial'    => [ 'testimonial_content', 'testimonial_name', 'testimonial_job' ],
			'tabs'           => [ 'tabs' ], // array
			'accordion'      => [ 'tabs' ], // array (Elementor calls them tabs internally)
			'toggle'         => [ 'tabs' ], // array
			'star-rating'    => [ 'title' ],
			'call-to-action' => [ 'title', 'description', 'button' ],
			'flip-box'       => [ 'title_text_a', 'description_text_a', 'title_text_b', 'description_text_b', 'button_text' ],
			'blockquote'     => [ 'author_name', 'blockquote_content' ],
		];

		// Image alt / title live nested inside the MEDIA control on image-bearing
		// widgets (settings.image.alt for single-image widgets; settings.<gallery-key>[*].alt
		// for gallery / carousel widgets). Walking the top-level allowlist above
		// alone silently skips these fields.
		$nested_media_paths = [
			'image'          => [ [ 'image' ] ],
			'image-box'      => [ [ 'image' ] ],
			'image-carousel' => [ [ 'carousel', '*' ] ],
			'image-gallery'  => [ [ 'gallery', '*' ], [ 'wp_gallery', '*' ] ],
			'basic-gallery'  => [ [ 'wp_gallery', '*' ] ],
		];
		$nested_media_string_keys = [ 'alt', 'title' ];

		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}

			if ( ( $el['elType'] ?? '' ) === 'widget' ) {
				$widget_type = (string) ( $el['widgetType'] ?? '' );

				// Skip atomic widgets — they live under a different schema in Editor V4
				// and we shouldn't blindly mutate their settings.
				$is_atomic = strpos( $widget_type, 'a-' ) === 0 || strpos( $widget_type, 'e-' ) === 0;

				if ( $is_atomic && isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
					$el['settings'] = Elementor_Atomic::replace_text( $el['settings'], $find, $replace, $case_insensitive, $counter, $widget_type );
				}

				if ( ! $is_atomic && isset( $text_fields[ $widget_type ] ) && isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
					foreach ( $text_fields[ $widget_type ] as $key ) {
						if ( ! isset( $el['settings'][ $key ] ) ) {
							continue;
						}
						$value = $el['settings'][ $key ];
						if ( is_string( $value ) ) {
							$new_value = self::str_replace_count( $find, $replace, $value, $case_insensitive, $counter );
							$el['settings'][ $key ] = $new_value;
						} elseif ( is_array( $value ) ) {
							// Repeater fields (icon-list, tabs, etc.) — walk one level into each item's text fields.
							foreach ( $value as $i => $item ) {
								if ( ! is_array( $item ) ) {
									continue;
								}
								foreach ( $item as $item_key => $item_value ) {
									if ( is_string( $item_value ) ) {
										$value[ $i ][ $item_key ] = self::str_replace_count( $find, $replace, $item_value, $case_insensitive, $counter );
									}
								}
							}
							$el['settings'][ $key ] = $value;
						}
					}
				}

				if ( ! $is_atomic && isset( $nested_media_paths[ $widget_type ] ) && isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
					foreach ( $nested_media_paths[ $widget_type ] as $path ) {
						$el['settings'] = self::apply_nested_media_replace(
							$el['settings'],
							$path,
							$nested_media_string_keys,
							$find,
							$replace,
							$case_insensitive,
							$counter,
							$attachment_alt_updates
						);
					}
				}
			}

			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_widgets_text( $el['elements'], $find, $replace, $case_insensitive, $counter, $attachment_alt_updates );
			}

			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Count-aware string replace. Increments $counter['count'] by the number of replacements.
	 * Case-insensitive path is multi-byte-aware (accented characters like é/É and other
	 * unicode case pairs match cross-case); falls back to native str_ireplace on invalid
	 * UTF-8 subject so Western behavior never regresses.
	 */
	private static function str_replace_count( $find, $replace, $subject, $case_insensitive, &$counter ) {
		if ( isset( $counter['size'] ) ) {
			$counter['size']->replacing( $subject, $find, $replace, $case_insensitive );
		}
		$c = 0;
		if ( $case_insensitive ) {
			$out = self::mb_str_ireplace( $find, $replace, $subject, $c );
		} else {
			$out = str_replace( $find, $replace, $subject, $c );
		}
		$counter['count'] += $c;
		if ( $c > 0 && ! isset( $counter['sample_before'] ) ) {
			// The sample shown to the caller is cut from the text setting that matched, never from the stored layout.
			$mb  = function_exists( 'mb_substr' ) && function_exists( 'mb_stripos' );
			$pos = $mb
				? ( $case_insensitive ? \Royal_MCP\MCP\Support\SafeText::ci_pos( $subject, $find ) : mb_strpos( $subject, $find ) )
				: ( $case_insensitive ? stripos( $subject, $find ) : strpos( $subject, $find ) );
			if ( false !== $pos ) {
				$from = max( 0, (int) $pos - 40 );
				$len  = static function ( $s ) use ( $mb ) { return min( 120, ( $mb ? mb_strlen( $s ) : strlen( $s ) ) + 80 ); };
				$counter['sample_before'] = $mb ? mb_substr( $subject, $from, $len( $find ) ) : substr( $subject, $from, $len( $find ) );
				$counter['sample_after']  = $mb ? mb_substr( $out, $from, $len( $replace ) ) : substr( $out, $from, $len( $replace ) );
			}
		}
		return $out;
	}

	/**
	 * Multi-byte-aware case-insensitive string replace. Signature matches
	 * native str_ireplace including byref $count.
	 */
	private static function mb_str_ireplace( $find, $replace, $subject, &$count = 0 ) {
		$count = 0;
		if ( $find === '' || $subject === '' ) {
			return $subject;
		}
		$pattern = '/' . preg_quote( $find, '/' ) . '/iu';
		$escaped_replace = str_replace( [ '\\', '$' ], [ '\\\\', '\\$' ], $replace );
		$result = preg_replace( $pattern, $escaped_replace, $subject, -1, $count );
		if ( $result === null ) {
			$count = 0;
			// mb-check-ignore: safe fallback for the mb-aware shim above.
			return str_ireplace( $find, $replace, $subject, $count );
		}
		return $result;
	}

	/**
	 * Apply find/replace to string sub-keys inside a nested media control.
	 *
	 * $path is a list of segments to descend before the string-key list is
	 * checked. A '*' segment means "iterate this array of items". Values that
	 * aren't arrays where an array is expected are left alone.
	 *
	 * When $attachment_alt_updates is passed (byref array), any replacement
	 * that modifies an `alt` sub-key AND has a sibling `id` (attachment id)
	 * records `[attachment_id => new_alt_string]` for the caller to sync
	 * to WP media library postmeta.
	 */
	private static function apply_nested_media_replace( $settings, $path, $string_keys, $find, $replace, $case_insensitive, &$counter, &$attachment_alt_updates = null ) {
		if ( empty( $path ) ) {
			if ( ! is_array( $settings ) ) {
				return $settings;
			}
			foreach ( $string_keys as $sk ) {
				if ( isset( $settings[ $sk ] ) && is_string( $settings[ $sk ] ) ) {
					$before = $settings[ $sk ];
					$settings[ $sk ] = self::str_replace_count( $find, $replace, $before, $case_insensitive, $counter );
					if (
						$sk === 'alt'
						&& is_array( $attachment_alt_updates )
						&& $settings[ $sk ] !== $before
						&& isset( $settings['id'] )
						&& ( is_int( $settings['id'] ) || ctype_digit( (string) $settings['id'] ) )
					) {
						$attachment_alt_updates[ (int) $settings['id'] ] = (string) $settings[ $sk ];
					}
				}
			}
			return $settings;
		}
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		$segment = array_shift( $path );
		if ( $segment === '*' ) {
			foreach ( $settings as $i => $item ) {
				$settings[ $i ] = self::apply_nested_media_replace( $item, $path, $string_keys, $find, $replace, $case_insensitive, $counter, $attachment_alt_updates );
			}
			return $settings;
		}
		if ( ! isset( $settings[ $segment ] ) ) {
			return $settings;
		}
		$settings[ $segment ] = self::apply_nested_media_replace( $settings[ $segment ], $path, $string_keys, $find, $replace, $case_insensitive, $counter, $attachment_alt_updates );
		return $settings;
	}

	/**
	 * Swap image URLs across image-bearing widget settings.
	 */
	private static function replace_image( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$old_url = esc_url_raw( $args['old_url'] ?? '' );
		$new_url = esc_url_raw( $args['new_url'] ?? '' );
		$old_id = isset( $args['old_id'] ) ? (int) $args['old_id'] : 0;
		$new_id = isset( $args['new_id'] ) ? (int) $args['new_id'] : 0;
		if ( $post_id <= 0 || $old_url === '' || $new_url === '' ) {
			throw new \Exception( 'post_id, old_url, and new_url are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		self::assert_no_open_editor( $post_id, $args );
		self::assert_builder_post( $post_id );
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$prior_blob = is_string( $elementor_data ) ? $elementor_data : (string) wp_json_encode( $elementor_data );
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		// An address the reads hide is not compared with old_url.
		$parts   = new \Royal_MCP\MCP\Support\Hidden_Parts( $prior_blob, $old_url, $new_url );
		$tree    = \Royal_MCP\MCP\Server::hold_elementor_tree( $parts, $post_id, $tree );
		$counter = [ 'count' => 0 ];
		$updated = self::walk_widgets_image( $tree, $old_url, $new_url, $old_id, $new_id, $counter );
		( new \Royal_MCP\MCP\Support\Result_Size( 'elementor_replace_image', sprintf( 'the Elementor layout of post %d', $post_id ), \Royal_MCP\MCP\Support\Field_Size::limit( '_elementor_data', 'elementor_replace_image' ), \Royal_MCP\MCP\Support\Result_Size::of_json( $parts->show( $tree ) ), true ) )->times( (int) $counter['count'], $old_url, $new_url );

		// Nothing matched: the page is not saved again.
		if ( 0 === (int) $counter['count'] ) {
			return \Royal_MCP\MCP\Support\Envelope::success(
				sprintf( 'No image matched on post %d. Nothing was written.', $post_id ),
				[
					'post_id'      => $post_id,
					'replacements' => 0,
					'written'      => false,
				]
			);
		}

		self::refuse_if_stored_markup_would_be_removed( $post_id );
		$written_blob = self::tree_to_store( $post_id, $updated, $parts );
		update_post_meta( $post_id, '_elementor_data', wp_slash( $written_blob ) );
		Elementor_Atomic::clear_post_cache( $post_id );
		\Royal_MCP\MCP\Support\Post_Write_Hooks::trigger( $post_id );

		$undo_envelope = self::build_elementor_data_undo(
			'elementor_replace_image',
			$post_id,
			$prior_blob,
			sprintf( 'Restore _elementor_data on post %d (revert %d image swap(s))', $post_id, $counter['count'] )
		);
		$warnings = [];
		if ( $undo_envelope === null && $counter['count'] > 0 ) {
			$warnings[] = 'undo not available: the earlier layout is over the undo size limit. A SiteVault backup is the way back.';
		}

		$struct = [
			'post_id'      => $post_id,
			'replacements' => $counter['count'],
			'old_url'      => $old_url,
			'new_url'      => $new_url,
		];
		if ( ! empty( $warnings ) ) {
			$struct['warnings'] = $warnings;
		}

		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Swapped %d image reference(s) on post %d%s.',
				$counter['count'],
				$post_id,
				$undo_envelope !== null ? ', undo available' : ' (undo not available)'
			),
			$struct,
			$undo_envelope
		);
	}

	/**
	 * Recursively walk widgets and swap image URLs in known image-bearing keys.
	 */
	private static function walk_widgets_image( $elements, $old_url, $new_url, $old_id, $new_id, &$counter ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}

			if ( Elementor_Atomic::is_atomic( $el ) ) {
				// Typed image values in settings, and background images in styles.
				foreach ( [ 'settings', 'styles' ] as $part ) {
					if ( isset( $el[ $part ] ) && is_array( $el[ $part ] ) ) {
						$el[ $part ] = Elementor_Atomic::replace_image( $el[ $part ], $old_url, $new_url, (int) $old_id, (int) $new_id, $counter );
					}
				}
			} elseif ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
				// Walk every settings key — if it's a dict with 'url' that matches, swap.
				// Covers image widget (settings.image.url), background images
				// (settings.background_image.url), and similar.
				$el['settings'] = self::swap_image_in_settings( $el['settings'], $old_url, $new_url, $old_id, $new_id, $counter );
			}

			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_widgets_image( $el['elements'], $old_url, $new_url, $old_id, $new_id, $counter );
			}

			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Walk a settings dict and replace image URL refs.
	 */
	private static function swap_image_in_settings( $settings, $old_url, $new_url, $old_id, $new_id, &$counter ) {
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				// Elementor image-shape: { 'url': '...', 'id': N, 'size': '...', ... }
				if ( isset( $value['url'] ) && is_string( $value['url'] ) && $value['url'] === $old_url ) {
					$settings[ $key ]['url'] = $new_url;
					$counter['count']++;
					if ( $old_id > 0 && $new_id > 0 && isset( $value['id'] ) && (int) $value['id'] === $old_id ) {
						$settings[ $key ]['id'] = $new_id;
					}
				} else {
					// Recurse — gallery items, repeaters, etc.
					$settings[ $key ] = self::swap_image_in_settings( $value, $old_url, $new_url, $old_id, $new_id, $counter );
				}
			}
		}
		return $settings;
	}

	/**
	 * Build a simplified outline of an Elementor page.
	 */
	private static function get_page_outline( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$include_styles = ! empty( $args['include_styles'] );
		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) ) {
			throw new \Exception( 'read_post capability required.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		$outline = self::build_outline( $tree, 0, $include_styles );
		$post = get_post( $post_id );

		return [
			'post_id'        => $post_id,
			'post_title'     => $post ? $post->post_title : '',
			'post_type'      => $post ? $post->post_type : '',
			'edit_mode'      => get_post_meta( $post_id, '_elementor_edit_mode', true ) ?: null,
			'template_type'  => get_post_meta( $post_id, '_elementor_template_type', true ) ?: null,
			'include_styles' => $include_styles,
			'outline'        => $outline,
		];
	}

	/** Read the full settings object for a single Elementor element. Read-only. */
	private static function get_widget_settings( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';

		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( '' === $element_id ) {
			throw new \Exception( 'element_id is required.' );
		}
		// Raw widget settings hold values the page never shows (form
		// recipients, webhook URLs, integration keys): editors of the page only,
		// as in Elementor's own editor.
		if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required to read widget settings.' );
		}

		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		$searched_count = 0;
		$found = self::find_element_with_depth( $tree, $element_id, 0, $searched_count );

		if ( null === $found ) {
			return [
				'post_id'        => $post_id,
				'element_id'     => $element_id,
				'found'          => false,
				'searched_count' => $searched_count,
			];
		}

		$el       = $found['element'];
		$depth    = $found['depth'];
		$el_type  = (string) ( $el['elType'] ?? 'unknown' );
		$children = ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) ? $el['elements'] : [];

		return [
			'post_id'      => $post_id,
			'element_id'   => $element_id,
			'found'        => true,
			'element_type' => $el_type,
			'widget_type'  => ( 'widget' === $el_type ) ? (string) ( $el['widgetType'] ?? '' ) : null,
			'depth'        => $depth,
			'has_children' => count( $children ) > 0,
			'child_count'  => count( $children ),
			'settings'     => isset( $el['settings'] ) && is_array( $el['settings'] ) ? self::without_form_secrets( $el['settings'] ) : ( $el['settings'] ?? new \stdClass() ),
		];
	}

	/**
	 * Widget settings without the integration keys and webhook addresses a
	 * form widget stores, as Elementor Pro's own template export leaves them out.
	 */
	private static function without_form_secrets( array $settings ) {
		static $keys = [
			'mailchimp_api_key', 'activecampaign_api_key', 'activecampaign_api_url', 'convertkit_custom_api_key',
			'getresponse_custom_api_key', 'mailerlite_custom_api_key', 'drip_custom_api_token', 'drip_api_token',
			'mailpoet_api_key', 'webhooks', 'slack_webhook', 'discord_webhook', 'recaptcha_secret_key',
		];
		foreach ( $keys as $k ) {
			if ( isset( $settings[ $k ] ) && '' !== $settings[ $k ] && [] !== $settings[ $k ] ) {
				$settings[ $k ] = '[REDACTED]';
			}
		}
		return $settings;
	}

	/**
	 * DFS-search an Elementor element tree for a matching element ID.
	 * Returns [ 'element' => array, 'depth' => int ] on hit, null on miss.
	 * Counts every element inspected into &$searched_count for diagnostic
	 * "wrong-ID" reporting on miss.
	 *
	 * Distinct from find_element_by_id (2-arg simple lookup used by
	 * add_widget's parent-resolution path) — this one carries the extra
	 * bookkeeping needed for the widget-settings diagnostic.
	 */
	private static function find_element_with_depth( $elements, $target_id, $depth = 0, &$searched_count = 0 ) {
		foreach ( (array) $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$searched_count++;
			if ( isset( $el['id'] ) && (string) $el['id'] === $target_id ) {
				return [ 'element' => $el, 'depth' => $depth ];
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && count( $el['elements'] ) > 0 ) {
				$hit = self::find_element_with_depth( $el['elements'], $target_id, $depth + 1, $searched_count );
				if ( null !== $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	/**
	 * Recursively build an outline summary.
	 */
	private static function build_outline( $elements, $depth, $include_styles = false ) {
		$out = [];
		if ( $depth > 6 ) {
			return [ '...deep nesting truncated...' ];
		}
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$el_type = (string) ( $el['elType'] ?? 'unknown' );
			$entry = [
				'elType' => $el_type,
			];
			if ( isset( $el['id'] ) && '' !== $el['id'] ) {
				$entry['id'] = (string) $el['id'];
			}
			if ( $el_type === 'widget' ) {
				$entry['widgetType'] = (string) ( $el['widgetType'] ?? 'unknown' );
				$snippet = self::widget_text_snippet( $el );
				if ( $snippet !== '' ) {
					$entry['snippet'] = $snippet;
				}
			} elseif ( $el_type === 'container' && isset( $el['settings']['flex_direction'] ) ) {
				$entry['flex_direction'] = (string) $el['settings']['flex_direction'];
			}
			if ( $include_styles ) {
				$styles = self::extract_style_settings( $el['settings'] ?? [] );
				if ( ! empty( $styles ) ) {
					$entry['styles'] = $styles;
				}
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && count( $el['elements'] ) > 0 ) {
				$entry['children'] = self::build_outline( $el['elements'], $depth + 1, $include_styles );
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Pull a compact "styles" summary from an Elementor settings blob.
	 *
	 * Cherry-picks the settings keys an AI most often reasons about (typography,
	 * color, spacing, background) rather than dumping the entire settings object.
	 * Returns an assoc array of the found style-ish settings, or [] if none are
	 * present. Handles Elementor's responsive breakpoint variants (_tablet /
	 * _mobile) transparently by flattening to a single value when the desktop
	 * variant is set.
	 */
	private static function extract_style_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return [];
		}
		$style_keys = [
			// Typography
			'typography_font_family',
			'typography_font_size',
			'typography_font_weight',
			'typography_line_height',
			'typography_letter_spacing',
			'typography_text_transform',
			// Colors
			'title_color',
			'text_color',
			'color',
			'link_color',
			'heading_color',
			// Background
			'background_color',
			'background_background',
			'background_image',
			// Spacing
			'padding',
			'margin',
			'space_between',
			// Border
			'border_color',
			'border_width',
			'border_radius',
			// Alignment
			'align',
			'text_align',
			'content_position',
		];
		$out = [];
		foreach ( $style_keys as $key ) {
			if ( isset( $settings[ $key ] ) && $settings[ $key ] !== '' && $settings[ $key ] !== [] ) {
				$out[ $key ] = $settings[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Extract a short text snippet from a widget for the outline (max 80 chars).
	 */
	private static function widget_text_snippet( $widget ) {
		$widget_type = (string) ( $widget['widgetType'] ?? '' );
		$s = $widget['settings'] ?? [];
		if ( ! is_array( $s ) ) {
			return '';
		}
		// Elementor 4 widgets keep their text as typed values: { $$type, value }.
		$atomic_text = [ 'e-heading' => 'title', 'e-paragraph' => 'paragraph', 'e-button' => 'text' ];
		if ( isset( $atomic_text[ $widget_type ] ) ) {
			$v = $s[ $atomic_text[ $widget_type ] ] ?? null;
			$v = is_array( $v ) ? ( $v['value'] ?? null ) : $v;
			// Elementor 4.0 wraps it once more: { content: { $$type, value }, children }.
			if ( is_array( $v ) && is_array( $v['content'] ?? null ) ) {
				$v = $v['content']['value'] ?? null;
			}
			return is_string( $v ) && '' !== $v ? \Royal_MCP\MCP\Support\SafeText::trim_width( wp_strip_all_tags( $v ), 80, '...' ) : '';
		}
		$snippet_candidates = [
			'heading'        => [ 'title' ],
			'text-editor'    => [ 'editor' ],
			'button'         => [ 'text' ],
			'image-box'      => [ 'title_text' ],
			'icon-box'       => [ 'title_text' ],
			'call-to-action' => [ 'title' ],
		];
		// Repeater widgets: [ repeater_key => item_text_key ].
		$repeater_candidates = [
			'icon-list' => [ 'repeater' => 'icon_list', 'field' => 'text' ],
			'tabs'      => [ 'repeater' => 'tabs',      'field' => 'tab_title' ],
			'accordion' => [ 'repeater' => 'tabs',      'field' => 'tab_title' ],
			'toggle'    => [ 'repeater' => 'tabs',      'field' => 'tab_title' ],
		];
		if ( isset( $snippet_candidates[ $widget_type ] ) ) {
			foreach ( $snippet_candidates[ $widget_type ] as $key ) {
				if ( isset( $s[ $key ] ) && is_string( $s[ $key ] ) && $s[ $key ] !== '' ) {
					$plain = wp_strip_all_tags( $s[ $key ] );
					return \Royal_MCP\MCP\Support\SafeText::trim_width( $plain, 80, '...' );
				}
			}
			return '';
		}
		if ( isset( $repeater_candidates[ $widget_type ] ) ) {
			$rep = $repeater_candidates[ $widget_type ]['repeater'];
			$fld = $repeater_candidates[ $widget_type ]['field'];
			if ( isset( $s[ $rep ] ) && is_array( $s[ $rep ] ) ) {
				$parts = [];
				foreach ( $s[ $rep ] as $item ) {
					if ( is_array( $item ) && isset( $item[ $fld ] ) && is_string( $item[ $fld ] ) && $item[ $fld ] !== '' ) {
						$parts[] = wp_strip_all_tags( $item[ $fld ] );
					}
					if ( count( $parts ) >= 6 ) {
						break;
					}
				}
				if ( ! empty( $parts ) ) {
					return \Royal_MCP\MCP\Support\SafeText::trim_width( implode( ' · ', $parts ), 80, '...' );
				}
			}
		}
		return '';
	}

	/**
	 * Enumerate saved templates from the Elementor Library CPT.
	 */
	private static function list_local_templates( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$type_filter = isset( $args['type'] ) ? sanitize_key( $args['type'] ) : '';
		$limit = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50;

		$query_args = [
			'post_type'      => 'elementor_library',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		];
		if ( $type_filter !== '' ) {
			// _elementor_template_type is the authoritative source across
			// every Elementor template type (kit / header / footer / single /
			// archive / popup have no taxonomy term).
			$query_args['meta_query'] = [
				[
					'key'   => '_elementor_template_type',
					'value' => $type_filter,
				],
			];
		}
		$posts = get_posts( $query_args );

		$templates = [];
		foreach ( $posts as $tpl ) {
			// Templates other people made are listed only to callers who can edit them.
			if ( ! current_user_can( 'edit_post', $tpl->ID ) ) {
				continue;
			}
			$meta_type = get_post_meta( $tpl->ID, '_elementor_template_type', true );
			if ( is_string( $meta_type ) && $meta_type !== '' ) {
				$type = $meta_type;
			} else {
				$terms = wp_get_post_terms( $tpl->ID, 'elementor_library_type', [ 'fields' => 'slugs' ] );
				$type  = ( is_array( $terms ) && ! is_wp_error( $terms ) && ! empty( $terms ) )
					? (string) $terms[0]
					: 'unknown';
			}
			$templates[] = [
				'id'            => (int) $tpl->ID,
				'name'          => $tpl->post_title,
				'type'          => $type,
				'date_modified' => \Royal_MCP\MCP\Server::iso_utc_date( $tpl->post_modified_gmt ),
			];
		}

		return [
			'count'     => count( $templates ),
			'templates' => $templates,
		];
	}

	/**
	 * Template types this site's Elementor can hold in its library. Theme
	 * Builder types appear only when Elementor Pro registers them; the site kit
	 * (global styles) is never a template a tool may create.
	 *
	 * @return string[]
	 */
	private static function library_template_types() {
		$known = [ 'page', 'section', 'container', 'loop-item', 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'popup', 'product', 'product-archive' ];
		$registered = null;
		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) && method_exists( \Elementor\Plugin::$instance->documents, 'get_document_types' ) ) {
			$registered = array_keys( (array) \Elementor\Plugin::$instance->documents->get_document_types() );
		}
		$types = null === $registered ? [ 'page', 'section', 'container' ] : array_values( array_intersect( $known, $registered ) );
		return $types ? $types : [ 'page', 'section' ];
	}

	/**
	 * Create a new Elementor template from a JSON payload.
	 */
	private static function import_template( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$title = sanitize_text_field( $args['title'] ?? '' );
		$template_type = isset( $args['template_type'] ) ? sanitize_key( $args['template_type'] ) : 'page';
		$allowed_types = self::library_template_types();
		if ( ! in_array( $template_type, $allowed_types, true ) ) {
			throw new \Exception( sprintf( 'template_type must be one of: %s.', esc_html( implode( ', ', $allowed_types ) ) ) );
		}
		$template_json = (string) ( $args['template_json'] ?? '' );
		if ( $title === '' || $template_json === '' ) {
			throw new \Exception( 'title and template_json are required.' );
		}
		// Imported templates are saved published, so the caller needs the
		// library post type's publish capability.
		$create_refusal = \Royal_MCP\MCP\Support\Post_Access::create_refusal( 'elementor_library', 'publish' );
		if ( '' !== $create_refusal ) {
			throw new \Exception( esc_html( $create_refusal ) );
		}

		$decoded = json_decode( $template_json, true );
		if ( ! is_array( $decoded ) ) {
			throw new \Exception( 'template_json must be a JSON-encoded array of Elementor elements.' );
		}
		// If the payload is the full Elementor export shape ({ 'content': [...], 'page_settings': {...}, ... })
		// extract content. Otherwise assume it's the bare elements array.
		$page_settings = [];
		if ( isset( $decoded['content'] ) && is_array( $decoded['content'] ) ) {
			$elements = $decoded['content'];
			if ( isset( $decoded['page_settings'] ) && is_array( $decoded['page_settings'] ) ) {
				$page_settings = self::sanitize_tree_for_user( $decoded['page_settings'] );
			}
		} else {
			$elements = $decoded;
		}

		// Regenerate element IDs so re-importing on the origin site doesn't collide with existing IDs.
		$elements = self::regenerate_element_ids( $elements );

		// Create the template post in the elementor_library CPT.
		$new_id = wp_insert_post( [
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_type'   => 'elementor_library',
			'post_author' => get_current_user_id(),
		], true );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( $new_id->get_error_message() );
		}

		// Set the template type taxonomy.
		wp_set_object_terms( $new_id, $template_type, 'elementor_library_type' );

		// Set Elementor meta.
		update_post_meta( $new_id, '_elementor_data', wp_slash( wp_json_encode( self::sanitize_tree_for_user( $elements ) ) ) );
		update_post_meta( $new_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $new_id, '_elementor_template_type', $template_type );
		// The export's page settings (layout, background, custom CSS) belong to the template too.
		$page_settings_saved = 0;
		if ( is_array( $page_settings ) && [] !== $page_settings ) {
			update_post_meta( $new_id, '_elementor_page_settings', wp_slash( $page_settings ) );
			$page_settings_saved = count( $page_settings );
		}

		$it_undo_envelope = \Royal_MCP\MCP\Undo_Store::store( [
			'op'      => 'elementor_import_template',
			'summary' => sprintf( 'Delete imported template %d ("%s")', (int) $new_id, \Royal_MCP\MCP\Support\Change_View::clean_label( (string) $title ) ),
			'target'  => [ 'template_id' => (int) $new_id ],
			'pre_op_state' => [
				'created_post_id'     => (int) $new_id,
				'created_fingerprint' => self::created_fingerprint( (int) $new_id ),
			],
		] );

		$it_edit_url = admin_url( 'post.php?post=' . $new_id . '&action=elementor' );
		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Imported template %d ("%s"). Edit: %s', (int) $new_id, $title, $it_edit_url ),
			[
				'template_id'   => (int) $new_id,
				'title'         => $title,
				'template_type' => $template_type,
				'edit_url'      => $it_edit_url,
				'page_settings_restored' => $page_settings_saved,
			],
			$it_undo_envelope
		);
	}

	// ============================================================
	// add_widget — dual-surface widget insertion
	// ============================================================

	/**
	 * Curated widget types — when widget_type is one of these and `settings` is
	 * not supplied, the tool builds the canonical settings object from flat
	 * curated params. When `settings` IS supplied, raw wins (curated params ignored).
	 */
	private static $curated_widget_types = [
		'container', 'heading', 'text-editor', 'button', 'image',
		'image-box', 'icon-box', 'icon-list', 'video', 'divider', 'spacer',
	];

	/**
	 * Main entry point — add a widget or container to an Elementor page.
	 */
	private static function add_widget( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$widget_type = isset( $args['widget_type'] ) ? sanitize_key( $args['widget_type'] ) : '';
		if ( $post_id <= 0 || $widget_type === '' ) {
			throw new \Exception( 'post_id and widget_type are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		self::assert_no_open_editor( $post_id, $args );
		self::assert_builder_post( $post_id );
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data — was it edited with Elementor?' );
		}
		$prior_blob = is_string( $elementor_data ) ? $elementor_data : (string) wp_json_encode( $elementor_data );
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		// Build the new element (raw vs curated, recursive for container children).
		$new_element = self::build_element_from_args( $args );

		// Targeting.
		$parent_id = isset( $args['parent_id'] ) ? (string) $args['parent_id'] : null;
		$position = isset( $args['position'] ) ? (int) $args['position'] : null;
		if ( $parent_id !== null ) {
			$parent = self::find_element_by_id( $tree, $parent_id );
			if ( $parent === null ) {
				throw new \Exception( 'parent_id not found in this page: ' . esc_html( $parent_id ) );
			}
			if ( ! isset( $parent['elType'] ) || ! in_array( $parent['elType'], [ 'container', 'section', 'column' ], true ) ) {
				throw new \Exception( 'parent_id must reference a container, section, or column. Found: ' . esc_html( $parent['elType'] ?? 'unknown' ) );
			}
			// If we're inserting a container under another container, mark as inner.
			if ( $new_element['elType'] === 'container' && $parent['elType'] === 'container' ) {
				$new_element['isInner'] = true;
			}
		}

		// Insert.
		$tree = self::insert_into_tree( $tree, $parent_id, $position, $new_element );

		// Save.
		self::refuse_if_stored_markup_would_be_removed( $post_id );
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( self::sanitize_tree_for_user( $tree ) ) ) );
		Elementor_Atomic::clear_post_cache( $post_id );
		\Royal_MCP\MCP\Support\Post_Write_Hooks::trigger( $post_id );

		$notice = ! empty( $args['settings'] ) && in_array( $widget_type, self::$curated_widget_types, true )
			? 'Raw settings supplied for a curated widget_type — curated params were ignored. To use curated, omit the settings parameter.'
			: null;

		$undo_envelope = self::build_elementor_data_undo(
			'elementor_add_widget',
			$post_id,
			$prior_blob,
			sprintf( 'Remove widget %s (%s) from post %d', (string) $new_element['id'], $widget_type, $post_id )
		);
		$warnings = [];
		if ( $undo_envelope === null ) {
			$warnings[] = 'undo not available: the earlier layout is over the undo size limit. A SiteVault backup is the way back.';
		}

		$struct = [
			'post_id'      => $post_id,
			'new_id'       => (string) $new_element['id'],
			'widget_type'  => $widget_type,
			'parent_id'    => $parent_id,
			'position'     => $position,
			'edit_url'     => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
		];
		if ( $notice !== null ) {
			$struct['notice'] = $notice;
		}
		if ( ! empty( $warnings ) ) {
			$struct['warnings'] = $warnings;
		}

		return \Royal_MCP\MCP\Support\Envelope::success(
			sprintf( 'Added widget %s (%s) to post %d. Edit: %s',
				(string) $new_element['id'],
				$widget_type,
				$post_id,
				$struct['edit_url']
			),
			$struct,
			$undo_envelope
		);
	}

	/**
	 * Build the element shape (recursive for container children) from args.
	 * Routes to raw or curated path based on whether `settings` was supplied.
	 */
	private static function build_element_from_args( $args ) {
		$widget_type = isset( $args['widget_type'] ) ? sanitize_key( $args['widget_type'] ) : '';
		if ( $widget_type === '' ) {
			throw new \Exception( 'widget_type is required for every element (including children).' );
		}

		// Raw path: explicit settings supplied → use them verbatim.
		// Curated path: settings absent + widget_type in curated list → build canonical settings.
		// Pure raw for unknown widget_types: settings required.
		$is_curated = in_array( $widget_type, self::$curated_widget_types, true );
		$has_settings = isset( $args['settings'] ) && is_array( $args['settings'] );

		if ( ! $is_curated && ! $has_settings ) {
			throw new \Exception( 'widget_type "' . esc_html( $widget_type ) . '" is not curated — supply a `settings` object directly.' );
		}

		// Raw path: a typo'd widget_type with any settings object would otherwise
		// serialize into _elementor_data and render as a silent empty placeholder.
		// Reject unknown slugs at the boundary so the caller sees the failure.
		if ( ! $is_curated && ! self::is_known_widget_type( $widget_type ) ) {
			throw new \Exception(
				'widget_type "' . esc_html( $widget_type ) . '" is not registered with Elementor on this site. '
				. 'Use a curated type (' . implode( ', ', self::$curated_widget_types ) . '), '
				. 'an Elementor V4 atomic widget (a-* / e-*), '
				. 'or any widget slug returned by Elementor\'s widget registry.'
			);
		}

		if ( $has_settings ) {
			// Raw path.
			$settings = $args['settings'];
			$el_type = $widget_type === 'container' ? 'container' : 'widget';
		} else {
			// Curated path.
			$settings = self::build_curated_settings( $widget_type, $args );
			$el_type = $widget_type === 'container' ? 'container' : 'widget';
		}

		$element = [
			'id'       => self::generate_element_id(),
			'elType'   => $el_type,
			'settings' => is_array( $settings ) ? $settings : (object) [],
			'elements' => [],
			'isInner'  => false,
		];
		if ( $el_type === 'widget' ) {
			$element['widgetType'] = $widget_type;
		}

		// Container children — both raw and curated paths support inline children.
		// Raw path: $args['children'] OR $settings does NOT carry children (children live at envelope level).
		// Curated path: $args['children'] populates the elements array recursively.
		if ( $widget_type === 'container' && isset( $args['children'] ) && is_array( $args['children'] ) ) {
			foreach ( $args['children'] as $child_args ) {
				if ( ! is_array( $child_args ) ) {
					continue;
				}
				$child = self::build_element_from_args( $child_args );
				if ( $child['elType'] === 'container' ) {
					$child['isInner'] = true;
				}
				$element['elements'][] = $child;
			}
		}

		return $element;
	}

	/**
	 * Whether the widget_type is one we'll let through the raw path: an Editor V4
	 * atomic widget (opaque passthrough by design — schema not publicly documented),
	 * or a slug currently registered with Elementor's widget manager (covers standard
	 * widgets, third-party widget plugins, and the wp-widget-* legacy bridge).
	 * Fail-open if the Elementor class or registry method is unreachable, so a
	 * transient autoloader miss can't block writes that would have succeeded before.
	 */
	private static function is_known_widget_type( $widget_type ) {
		if ( strpos( $widget_type, 'a-' ) === 0 || strpos( $widget_type, 'e-' ) === 0 ) {
			return true;
		}
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return true;
		}
		$manager = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance->widgets_manager : null;
		if ( ! $manager || ! method_exists( $manager, 'get_widget_types' ) ) {
			return true;
		}
		$registered = $manager->get_widget_types();
		return is_array( $registered ) && isset( $registered[ $widget_type ] );
	}

	/**
	 * Curated → settings dispatcher. Each curated widget has its own builder.
	 */
	private static function build_curated_settings( $widget_type, $args ) {
		switch ( $widget_type ) {
			case 'container':   return self::curated_container( $args );
			case 'heading':     return self::curated_heading( $args );
			case 'text-editor': return self::curated_text_editor( $args );
			case 'button':      return self::curated_button( $args );
			case 'image':       return self::curated_image( $args );
			case 'image-box':   return self::curated_image_box( $args );
			case 'icon-box':    return self::curated_icon_box( $args );
			case 'icon-list':   return self::curated_icon_list( $args );
			case 'video':       return self::curated_video( $args );
			case 'divider':     return self::curated_divider( $args );
			case 'spacer':      return self::curated_spacer( $args );
		}
		// Should be unreachable — caller pre-checks against the curated list.
		throw new \Exception( 'No curated builder for widget_type: ' . esc_html( $widget_type ) );
	}

	// ----- Curated builders -----

	private static function curated_container( $args ) {
		$flex_direction = isset( $args['flex_direction'] ) && in_array( $args['flex_direction'], [ 'row', 'column' ], true )
			? $args['flex_direction'] : 'column';
		$content_width = isset( $args['content_width'] ) && in_array( $args['content_width'], [ 'boxed', 'full' ], true )
			? $args['content_width'] : 'boxed';
		return [
			'content_width'  => $content_width,
			'flex_direction' => $flex_direction,
		];
	}

	private static function curated_heading( $args ) {
		$title = isset( $args['title'] ) ? (string) $args['title'] : '';
		if ( $title === '' ) {
			throw new \Exception( 'Curated heading requires `title`.' );
		}
		$header_size = isset( $args['header_size'] ) && in_array( $args['header_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['header_size'] : 'h2';
		return [
			'title'       => $title,
			'header_size' => $header_size,
		];
	}

	private static function curated_text_editor( $args ) {
		$editor = isset( $args['editor'] ) ? (string) $args['editor'] : '';
		if ( $editor === '' ) {
			throw new \Exception( 'Curated text-editor requires `editor` (HTML content).' );
		}
		return [ 'editor' => $editor ];
	}

	private static function curated_button( $args ) {
		$text = isset( $args['text'] ) ? (string) $args['text'] : '';
		$link_url = isset( $args['link_url'] ) ? esc_url_raw( $args['link_url'] ) : '';
		if ( $text === '' || $link_url === '' ) {
			throw new \Exception( 'Curated button requires `text` and `link_url`.' );
		}
		$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
		return [
			'text' => $text,
			'link' => self::wrap_link( $link_url, $target ),
		];
	}

	private static function curated_image( $args ) {
		$image_url = isset( $args['image_url'] ) ? esc_url_raw( $args['image_url'] ) : '';
		if ( $image_url === '' ) {
			throw new \Exception( 'Curated image requires `image_url`.' );
		}
		$image_alt = isset( $args['image_alt'] ) ? sanitize_text_field( $args['image_alt'] ) : '';
		$settings = [
			'image' => self::wrap_image( $image_url, $image_alt ),
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link_to'] = 'custom';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_image_box( $args ) {
		$image_url = isset( $args['image_url'] ) ? esc_url_raw( $args['image_url'] ) : '';
		$title_text = isset( $args['title_text'] ) ? (string) $args['title_text'] : '';
		if ( $image_url === '' || $title_text === '' ) {
			throw new \Exception( 'Curated image-box requires `image_url` and `title_text`.' );
		}
		$image_alt = isset( $args['image_alt'] ) ? sanitize_text_field( $args['image_alt'] ) : '';
		$description_text = isset( $args['description_text'] ) ? (string) $args['description_text'] : '';
		$title_size = isset( $args['title_size'] ) && in_array( $args['title_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['title_size'] : 'h3';
		$settings = [
			'image'            => self::wrap_image( $image_url, $image_alt ),
			'title_text'       => $title_text,
			'description_text' => $description_text,
			'title_size'       => $title_size,
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_icon_box( $args ) {
		$icon = isset( $args['icon'] ) ? (string) $args['icon'] : '';
		$title_text = isset( $args['title_text'] ) ? (string) $args['title_text'] : '';
		if ( $icon === '' || $title_text === '' ) {
			throw new \Exception( 'Curated icon-box requires `icon` and `title_text`.' );
		}
		$description_text = isset( $args['description_text'] ) ? (string) $args['description_text'] : '';
		$title_size = isset( $args['title_size'] ) && in_array( $args['title_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['title_size'] : 'h3';
		$settings = [
			'selected_icon'    => [
				'value'   => $icon,
				'library' => self::derive_icon_library( $icon ),
			],
			'title_text'       => $title_text,
			'description_text' => $description_text,
			'title_size'       => $title_size,
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_icon_list( $args ) {
		if ( empty( $args['items'] ) || ! is_array( $args['items'] ) ) {
			throw new \Exception( 'Curated icon-list requires `items` (array of {text, icon?, link_url?}).' );
		}
		$icon_list = [];
		foreach ( $args['items'] as $i => $item ) {
			if ( ! is_array( $item ) || empty( $item['text'] ) ) {
				throw new \Exception( 'icon-list item at index ' . (int) $i . ' missing required `text`.' );
			}
			$icon = isset( $item['icon'] ) && $item['icon'] !== '' ? (string) $item['icon'] : 'fas fa-check';
			$row = [
				'_id'           => self::generate_repeater_id(),
				'text'          => (string) $item['text'],
				'selected_icon' => [
					'value'   => $icon,
					'library' => self::derive_icon_library( $icon ),
				],
			];
			if ( ! empty( $item['link_url'] ) ) {
				$row['link'] = self::wrap_link( esc_url_raw( $item['link_url'] ), '_self' );
			}
			$icon_list[] = $row;
		}
		return [
			'icon_list' => $icon_list,
			'view'      => 'traditional',
		];
	}

	private static function curated_video( $args ) {
		$video_url = isset( $args['video_url'] ) ? (string) $args['video_url'] : '';
		if ( $video_url === '' ) {
			throw new \Exception( 'Curated video requires `video_url`.' );
		}
		$routed = self::route_video_url( $video_url );
		$aspect_ratio = isset( $args['aspect_ratio'] ) && in_array( $args['aspect_ratio'], [ '169', '219', '43', '32', '11', '916' ], true )
			? $args['aspect_ratio'] : '169';
		$settings = [
			'video_type'   => $routed['video_type'],
			$routed['url_field'] => $routed['url_value'],
			'aspect_ratio' => $aspect_ratio,
		];
		if ( ! empty( $args['autoplay'] ) ) {
			$settings['autoplay'] = 'yes';
		}
		return $settings;
	}

	private static function curated_divider( $args ) {
		$settings = [ 'style' => 'solid' ];
		if ( isset( $args['weight'] ) ) {
			$settings['weight'] = self::wrap_slider_px( (int) $args['weight'] );
		}
		if ( ! empty( $args['color'] ) ) {
			$settings['color'] = sanitize_hex_color( $args['color'] ) ?: (string) $args['color'];
		}
		return $settings;
	}

	private static function curated_spacer( $args ) {
		$space = isset( $args['space'] ) ? (int) $args['space'] : 50;
		return [ 'space' => self::wrap_slider_px( $space ) ];
	}

	// ----- Shape helpers -----

	/**
	 * Build an Elementor URL control object: { url, is_external, nofollow }.
	 */
	private static function wrap_link( $url, $target = '_self', $nofollow = false ) {
		return [
			'url'         => (string) $url,
			'is_external' => ( $target === '_blank' ) ? 'on' : '',
			'nofollow'    => $nofollow ? 'on' : '',
		];
	}

	/**
	 * Build an Elementor MEDIA control object: { url, id, alt, source, size }.
	 * External URLs use id='' (string) since there's no WP attachment.
	 */
	private static function wrap_image( $url, $alt = '' ) {
		return [
			'url'    => (string) $url,
			'id'     => '',
			'alt'    => (string) $alt,
			'source' => 'library',
			'size'   => '',
		];
	}

	/**
	 * Wrap an int as Elementor's SLIDER value shape: { size: N, unit: 'px' }.
	 */
	private static function wrap_slider_px( $size ) {
		return [ 'size' => (int) $size, 'unit' => 'px' ];
	}

	/**
	 * Derive the FontAwesome library identifier from an icon class.
	 * fas → fa-solid, far → fa-regular, fab → fa-brands. Unknown → fa-solid.
	 */
	private static function derive_icon_library( $icon_value ) {
		$icon_value = trim( (string) $icon_value );
		if ( strpos( $icon_value, 'fas ' ) === 0 ) {
			return 'fa-solid';
		}
		if ( strpos( $icon_value, 'far ' ) === 0 ) {
			return 'fa-regular';
		}
		if ( strpos( $icon_value, 'fab ' ) === 0 ) {
			return 'fa-brands';
		}
		return 'fa-solid';
	}

	/**
	 * Detect video source from URL and return matching Elementor field name + value.
	 * Supports youtube, vimeo, dailymotion. Self-hosted / VideoPress raise.
	 */
	private static function route_video_url( $url ) {
		if ( preg_match( '#(?:youtube\.com|youtu\.be)#i', $url ) ) {
			return [ 'video_type' => 'youtube', 'url_field' => 'youtube_url', 'url_value' => (string) $url ];
		}
		if ( preg_match( '#vimeo\.com#i', $url ) ) {
			return [ 'video_type' => 'vimeo', 'url_field' => 'vimeo_url', 'url_value' => (string) $url ];
		}
		if ( preg_match( '#dailymotion\.com#i', $url ) ) {
			return [ 'video_type' => 'dailymotion', 'url_field' => 'dailymotion_url', 'url_value' => (string) $url ];
		}
		throw new \Exception( 'Curated video supports YouTube, Vimeo, and Dailymotion URLs. For self-hosted or VideoPress, use the raw path with explicit settings (video_type + matching url field).' );
	}

	/**
	 * Generate a 7-char hex ID for repeater items. Elementor's editor uses
	 * 7-char hex IDs for icon-list repeater items (smaller than the 8-char
	 * element IDs used for elType=widget/container).
	 */
	private static function generate_repeater_id() {
		// 4 bytes = 8 hex chars; truncate to 7 to match Elementor's repeater convention.
		return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
	}

	// ----- Tree manipulation -----

	/**
	 * Recursively search the element tree for an element with the given ID.
	 * Returns the matching element by reference? No — returns a copy for
	 * inspection. The insert path uses insert_into_tree which walks again
	 * and modifies in-place.
	 */
	private static function find_element_by_id( $tree, $id ) {
		if ( ! is_array( $tree ) ) {
			return null;
		}
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $id ) {
				return $el;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$found = self::find_element_by_id( $el['elements'], $id );
				if ( $found !== null ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Insert a new element into the tree.
	 * If parent_id is null → append (or insert at $position) at top level.
	 * If parent_id is provided → recurse to that element and insert into its `elements`.
	 *
	 * Returns the mutated tree (not modified in place; rebuilt to preserve clean copy).
	 */
	private static function insert_into_tree( $tree, $parent_id, $position, $new_element ) {
		if ( $parent_id === null ) {
			return self::insert_at_position( $tree, $position, $new_element );
		}
		// Walk the tree, find parent, insert into its elements.
		return self::walk_and_insert( $tree, $parent_id, $position, $new_element );
	}

	private static function walk_and_insert( $tree, $parent_id, $position, $new_element ) {
		if ( ! is_array( $tree ) ) {
			return $tree;
		}
		$out = [];
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $parent_id ) {
				$children = isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : [];
				$el['elements'] = self::insert_at_position( $children, $position, $new_element );
				$out[] = $el;
				continue;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_and_insert( $el['elements'], $parent_id, $position, $new_element );
			}
			$out[] = $el;
		}
		return $out;
	}

	private static function insert_at_position( $list, $position, $new_element ) {
		$count = count( $list );
		if ( $position === null || $position >= $count ) {
			$list[] = $new_element;
			return $list;
		}
		if ( $position <= 0 ) {
			array_unshift( $list, $new_element );
			return $list;
		}
		array_splice( $list, $position, 0, [ $new_element ] );
		return $list;
	}

	// ============================================================
	// Discovery bundle — widget + dynamic-tag introspection
	// ============================================================

	/**
	 * Return the control-schema for a single Elementor widget type. Read-only.
	 *
	 * Atomic widgets (elType/widgetType prefixed a- or e-) return an opaque
	 * marker since their control shape is not publicly documented.
	 */
	private static function get_widget_schema( $args ) {
		$widget_type = isset( $args['widget_type'] ) ? (string) $args['widget_type'] : '';
		if ( $widget_type === '' ) {
			throw new \Exception( 'widget_type is required.' );
		}

		$is_atomic = ( strpos( $widget_type, 'a-' ) === 0 || strpos( $widget_type, 'e-' ) === 0 );
		if ( $is_atomic ) {
			return [
				'widget_type' => $widget_type,
				'is_atomic'   => true,
				'note'        => 'Atomic widget — control schema is not publicly documented. Use raw pass-through with a known-good settings blob captured from the editor.',
				'controls'    => [],
			];
		}

		$manager = self::widgets_manager();
		if ( ! $manager ) {
			throw new \Exception( 'Elementor widget manager unavailable.' );
		}

		$widget = $manager->get_widget_types( $widget_type );
		if ( ! $widget ) {
			throw new \Exception( 'Unknown widget_type: ' . esc_html( $widget_type ) );
		}

		$controls_raw = method_exists( $widget, 'get_controls' ) ? (array) $widget->get_controls() : [];
		$controls_out = [];
		foreach ( $controls_raw as $control_name => $control ) {
			if ( ! is_array( $control ) ) {
				continue;
			}
			$entry = [
				'name'  => (string) ( $control['name'] ?? $control_name ),
				'type'  => (string) ( $control['type'] ?? 'unknown' ),
				'label' => isset( $control['label'] ) ? (string) $control['label'] : '',
			];
			if ( array_key_exists( 'default', $control ) ) {
				$entry['default'] = $control['default'];
			}
			if ( isset( $control['section'] ) ) {
				$entry['section'] = (string) $control['section'];
			}
			if ( isset( $control['tab'] ) ) {
				$entry['tab'] = (string) $control['tab'];
			}
			if ( isset( $control['options'] ) && is_array( $control['options'] ) ) {
				$entry['options'] = $control['options'];
			}
			if ( isset( $control['condition'] ) ) {
				$entry['condition'] = $control['condition'];
			}
			$controls_out[] = $entry;
		}

		return [
			'widget_type' => $widget_type,
			'is_atomic'   => false,
			'title'       => method_exists( $widget, 'get_title' ) ? (string) $widget->get_title() : '',
			'icon'        => method_exists( $widget, 'get_icon' ) ? (string) $widget->get_icon() : '',
			'categories'  => method_exists( $widget, 'get_categories' ) ? array_values( (array) $widget->get_categories() ) : [],
			'keywords'    => method_exists( $widget, 'get_keywords' ) ? array_values( (array) $widget->get_keywords() ) : [],
			'controls'    => $controls_out,
		];
	}

	/**
	 * Enumerate every widget type registered with Elementor's widget manager.
	 * Optional category filter narrows to a single category.
	 */
	private static function list_widget_schemas( $args ) {
		$category_filter = isset( $args['category'] ) ? (string) $args['category'] : '';

		$manager = self::widgets_manager();
		if ( ! $manager ) {
			throw new \Exception( 'Elementor widget manager unavailable.' );
		}

		$widget_types = $manager->get_widget_types();
		if ( ! is_array( $widget_types ) ) {
			return [ 'widgets' => [], 'total' => 0 ];
		}

		$widgets = [];
		foreach ( $widget_types as $widget_name => $widget ) {
			$categories = method_exists( $widget, 'get_categories' ) ? array_values( (array) $widget->get_categories() ) : [];
			if ( $category_filter !== '' && ! in_array( $category_filter, $categories, true ) ) {
				continue;
			}
			$slug = (string) $widget_name;
			$widgets[] = [
				'widget_type' => $slug,
				'title'       => method_exists( $widget, 'get_title' ) ? (string) $widget->get_title() : '',
				'icon'        => method_exists( $widget, 'get_icon' ) ? (string) $widget->get_icon() : '',
				'categories'  => $categories,
				'keywords'    => method_exists( $widget, 'get_keywords' ) ? array_values( (array) $widget->get_keywords() ) : [],
				'is_atomic'   => ( strpos( $slug, 'a-' ) === 0 || strpos( $slug, 'e-' ) === 0 ),
			];
		}

		if ( ! empty( $args['summary'] ) ) {
			$widgets = array_map(
				static function ( $widget ) {
					return [ 'widget_type' => $widget['widget_type'], 'title' => $widget['title'] ];
				},
				$widgets
			);
		}

		return [
			'category_filter' => $category_filter !== '' ? $category_filter : null,
			'total'           => count( $widgets ),
			'widgets'         => $widgets,
		];
	}

	/**
	 * Enumerate Elementor dynamic tags registered on this site. Returns empty
	 * on installations that don't have a dynamic-tags manager (older Elementor
	 * versions or Free-only installs where no tags are registered).
	 */
	private static function list_dynamic_tags( $args ) {
		$plugin = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
		$manager = ( $plugin && isset( $plugin->dynamic_tags ) ) ? $plugin->dynamic_tags : null;

		if ( ! $manager ) {
			return [ 'tags' => [], 'total' => 0, 'note' => 'Dynamic tags manager unavailable — likely Elementor Free without any registered tags.' ];
		}

		$tags_out = [];

		// Preferred: get_tags_config() returns a flat name-keyed config array.
		if ( method_exists( $manager, 'get_tags_config' ) ) {
			$config = (array) $manager->get_tags_config();
			foreach ( $config as $name => $tag_cfg ) {
				if ( ! is_array( $tag_cfg ) ) {
					continue;
				}
				$tags_out[] = [
					'name'       => (string) $name,
					'title'      => (string) ( $tag_cfg['title'] ?? '' ),
					'group'      => (string) ( $tag_cfg['group'] ?? '' ),
					'categories' => isset( $tag_cfg['categories'] ) ? array_values( (array) $tag_cfg['categories'] ) : [],
				];
			}
		}

		return [
			'total' => count( $tags_out ),
			'tags'  => $tags_out,
		];
	}

	/**
	 * Return the Elementor widgets_manager instance, or null if unavailable.
	 */
	private static function widgets_manager() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return null;
		}
		$plugin = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
		if ( ! $plugin || ! isset( $plugin->widgets_manager ) ) {
			return null;
		}
		return $plugin->widgets_manager;
	}
}
