<?php
/**
 * Output schemas for Royal MCP core tools (wp_* + royal_mcp_*).
 *
 * Schemas are JSON Schema Draft-4-ish, matching WP core's rest_validate_value_from_schema
 * expectations. additionalProperties defaults to true because handler responses often
 * include host-supplied extras (e.g. WordPress caching layer adding fields) — strict
 * enforcement would false-positive on those. Where a tool's response shape is truly
 * stable and closed, additionalProperties is set explicitly to false.
 *
 * Partial helpers keep the file navigable — {@see post_summary_schema()} etc. are
 * reused across list/get/create/update responses that all return a post-shaped object.
 */

namespace Royal_MCP\Abilities\Output_Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Core {

	/**
	 * Public entry — Registry::get_for_tool() dispatches here for wp_* + royal_mcp_* tools.
	 */
	public static function get( string $tool_name ): ?array {
		$map = self::map();
		return $map[ $tool_name ] ?? null;
	}

	private static function map(): array {
		return array(

			// ==================== POSTS ====================
			'wp_get_posts'      => array(
				'type'  => 'array',
				'items' => self::post_summary_schema(),
			),
			'wp_get_post'       => self::post_full_schema(),
			'wp_create_post'     => self::post_write_response_schema(),
			'wp_update_post'     => self::post_write_response_schema(),
			'wp_replace_in_post' => self::replace_in_content_response_schema(),
			'wp_get_post_types' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'         => array( 'type' => 'string' ),
						'label'        => array( 'type' => 'string' ),
						'hierarchical' => array( 'type' => 'boolean' ),
						'public'       => array( 'type' => 'boolean' ),
					),
				),
			),
			'wp_delete_post'    => self::message_schema(),
			'wp_count_posts'    => array(
				'type'                 => 'object',
				'additionalProperties' => array( 'type' => 'integer' ),
			),

			// ==================== PAGES ====================
			'wp_get_pages'    => array(
				'type'  => 'array',
				'items' => self::post_summary_schema(),
			),
			'wp_get_page'     => self::post_full_schema(),
			'wp_create_page'     => self::post_write_response_schema(),
			'wp_update_page'     => self::post_write_response_schema(),
			'wp_replace_in_page' => self::replace_in_content_response_schema(),
			'wp_delete_page'  => self::message_schema(),

			// ==================== MEDIA ====================
			'wp_get_media'             => array(
				'type'  => 'array',
				'items' => self::media_summary_schema(),
			),
			'wp_get_media_item'        => self::media_full_schema(),
			'wp_find_media'            => array(
				'type'       => 'object',
				'properties' => array(
					'count'   => array( 'type' => 'integer' ),
					'matches' => array( 'type' => 'array', 'items' => self::media_full_schema() ),
				),
			),
			'wp_upload_media_from_url' => self::media_upload_response_schema(),
			'wp_upload_media'          => self::media_upload_response_schema(),
			'wp_set_featured_image'    => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'     => array( 'type' => 'integer' ),
					'media_id'    => array( 'type' => array( 'integer', 'null' ) ),
					'action'      => array( 'type' => 'string' ),
				),
			),
			'wp_update_media' => array(
				'type'       => 'object',
				'properties' => array(
					'id'      => array( 'type' => 'integer' ),
					'updated' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
			),
			'wp_delete_media' => self::message_schema(),
			'wp_count_media'  => array(
				'type'                 => 'object',
				'additionalProperties' => array( 'type' => 'integer' ),
			),

			// ==================== TERMS ====================
			'wp_get_categories' => array( 'type' => 'array', 'items' => self::term_summary_schema() ),
			'wp_get_tags'       => array( 'type' => 'array', 'items' => self::term_summary_schema() ),
			'wp_create_term'    => self::term_write_response_schema(),
			'wp_update_term'    => self::term_write_response_schema(),
			'wp_delete_term'    => self::message_schema(),
			'wp_add_post_terms' => self::message_schema(),
			'wp_get_terms'      => array(
				'type'       => 'object',
				'properties' => array(
					'terms'       => array( 'type' => 'array', 'items' => self::term_summary_schema() ),
					'total_count' => array( 'type' => 'integer' ),
					'page'        => array( 'type' => 'integer' ),
					'per_page'    => array( 'type' => 'integer' ),
				),
			),
			'wp_count_terms'    => array(
				'type'       => 'object',
				'properties' => array(
					'taxonomy' => array( 'type' => 'string' ),
					'count'    => array( 'type' => 'integer' ),
				),
			),
			'wp_get_taxonomies' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'         => array( 'type' => 'string' ),
						'label'        => array( 'type' => 'string' ),
						'hierarchical' => array( 'type' => 'boolean' ),
						'post_types'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					),
				),
			),

			// ==================== TERM META ====================
			'wp_get_term_meta'    => array(
				'type'       => 'object',
				'properties' => array(
					'term_id' => array( 'type' => 'integer' ),
					'key'     => array( 'type' => 'string' ),
					'value'   => array(), // any JSON type
				),
			),
			'wp_update_term_meta' => self::message_with_result_schema(),
			'wp_delete_term_meta' => self::message_schema(),

			// ==================== COMMENTS ====================
			'wp_get_comments'         => array(
				'type'  => 'array',
				'items' => self::comment_summary_schema(),
			),
			'wp_create_comment'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'      => array( 'type' => 'integer' ),
					'message' => array( 'type' => 'string' ),
				),
			),
			'wp_delete_comment'       => self::message_schema(),
			'wp_get_pending_comments' => array(
				'type'  => 'array',
				'items' => self::comment_summary_schema(),
			),
			'wp_approve_comment' => self::comment_status_change_schema(),
			'wp_spam_comment'    => self::comment_status_change_schema(),
			'wp_trash_comment'   => self::comment_status_change_schema(),

			// ==================== USERS ====================
			'wp_get_users' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'id'              => array( 'type' => 'integer' ),
						'display_name'    => array( 'type' => 'string' ),
						'roles'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'user_registered' => array( 'type' => 'string' ),
						'extra_caps'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					),
				),
			),
			'wp_get_user'  => array(
				'type'       => 'object',
				'properties' => array(
					'id'           => array( 'type' => 'integer' ),
					'display_name' => array( 'type' => 'string' ),
					'roles'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'registered'      => array( 'type' => 'string' ),
					'user_registered' => array( 'type' => 'string' ),
					'extra_caps'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
			),

			// ==================== POST META ====================
			// wp_get_post_meta returns either {key, value} OR a full meta map — union shape.
			'wp_get_post_meta'    => array(
				'type'                 => 'object',
				'additionalProperties' => true,
			),
			'wp_get_post_terms'   => array(
				'type'       => 'object',
				'properties' => array(
					'post_id'    => array( 'type' => 'integer' ),
					'post_type'  => array( 'type' => 'string' ),
					'taxonomies' => array( 'type' => 'object', 'additionalProperties' => true ),
				),
			),
			'wp_update_post_meta' => self::message_with_result_schema(),
			'wp_add_post_meta'    => array(
				'type'       => 'object',
				'properties' => array(
					'meta_id' => array( 'type' => array( 'integer', 'null' ) ),
					'created' => array( 'type' => 'boolean' ),
				),
			),
			'wp_delete_post_meta' => self::message_schema(),

			// ==================== SITE & SEARCH ====================
			'wp_get_site_info'   => array(
				'type'       => 'object',
				'properties' => array(
					'name'        => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'url'         => array( 'type' => 'string' ),
					'language'    => array( 'type' => 'string' ),
					'timezone'    => array( 'type' => 'string' ),
					'wp_version'  => array( 'type' => 'string' ),
					'core_update' => array( 'type' => 'object' ),
				),
			),
			'royal_mcp_connection_health' => array(
				'type'       => 'object',
				'properties' => array(
					'route'          => array( 'type' => 'string' ),
					'auth_method'    => array( 'type' => 'string' ),
					'access_level'   => array( 'type' => 'string', 'enum' => array( 'full', 'read-only', 'drafts-only' ) ),
					'access_reason'  => array( 'type' => array( 'string', 'null' ) ),
					'relay'          => array( 'type' => array( 'string', 'null' ) ),
					'token_ttl'      => array( 'type' => array( 'integer', 'null' ) ),
					'session_id'     => array( 'type' => array( 'string', 'null' ) ),
					'active_scopes'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'builders'       => array(
						'type'       => 'object',
						'properties' => array(
							'divi_active'      => array( 'type' => 'boolean' ),
							'elementor_active' => array( 'type' => 'boolean' ),
							'gutenberg_active' => array( 'type' => 'boolean' ),
						),
					),
					'oauth_sign_in'  => array(
						'type'       => 'object',
						'properties' => array(
							'available' => array( 'type' => 'boolean' ),
							'note'      => array( 'type' => 'string' ),
						),
					),
				),
			),
			// ==================== BLOCKS (reads) ====================
			'wp_get_block_outline' => array(
				'type'       => 'object',
				'properties' => array(
					'id'        => array( 'type' => 'integer' ),
					'post_type' => array( 'type' => 'string' ),
					'blocks'    => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'path' => array( 'type' => 'string' ), 'name' => array( 'type' => 'string' ), 'attributes' => array( 'type' => 'object' ), 'text' => array( 'type' => 'string' ), 'inner' => array( 'type' => 'integer' ), 'edit' => array( 'type' => 'string' ) ) ) ),
					'stats'     => array( 'type' => 'object', 'properties' => array( 'blocks' => array( 'type' => 'integer' ), 'by_namespace' => array( 'type' => 'object' ), 'core_html_blocks' => array( 'type' => 'integer' ), 'freeform_chars' => array( 'type' => 'integer' ) ) ),
					'truncated' => array( 'type' => 'boolean' ),
					'note'      => array( 'type' => 'string' ),
				),
			),
			'wp_list_block_types' => array(
				'type'       => 'object',
				'properties' => array(
					'count'       => array( 'type' => 'integer' ),
					'total'       => array( 'type' => 'integer' ),
					'truncated'   => array( 'type' => 'boolean' ),
					'block_types' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'name' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ), 'category' => array( 'type' => 'string' ), 'parent' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ), 'server_rendered' => array( 'type' => 'boolean' ), 'attributes' => array( 'type' => 'object' ) ) ) ),
					'note'        => array( 'type' => 'string' ),
				),
			),
			'wp_validate_blocks' => array(
				'type'       => 'object',
				'properties' => array(
					'ok'                => array( 'type' => 'boolean' ),
					'blocks'            => array( 'type' => 'integer' ),
					'block_names'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'unknown'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'editor_only'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'core_html_blocks'  => array( 'type' => 'integer' ),
					'freeform_chars'    => array( 'type' => 'integer' ),
					'broken_delimiters' => array( 'type' => 'boolean' ),
					'stable'            => array( 'type' => 'boolean' ),
					'problems'          => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'note'              => array( 'type' => 'string' ),
				),
			),
			'wp_list_synced_patterns' => array(
				'type'       => 'object',
				'properties' => array( 'count' => array( 'type' => 'integer' ), 'patterns' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ), 'status' => array( 'type' => 'string' ), 'synced' => array( 'type' => 'boolean' ), 'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ), 'content_length' => array( 'type' => 'integer' ) ) ) ) ),
			),
			'wp_get_synced_pattern' => array(
				'type'       => 'object',
				'properties' => array( 'id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ), 'status' => array( 'type' => 'string' ), 'synced' => array( 'type' => 'boolean' ), 'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ), 'content_length' => array( 'type' => 'integer' ), 'content' => array( 'type' => 'string' ), 'stats' => array( 'type' => 'object', 'properties' => array( 'blocks' => array( 'type' => 'integer' ), 'by_namespace' => array( 'type' => 'object' ), 'core_html_blocks' => array( 'type' => 'integer' ), 'freeform_chars' => array( 'type' => 'integer' ) ) ) ),
			),
			'wp_get_global_styles' => array(
				'type'       => 'object',
				'properties' => array( 'block_theme' => array( 'type' => 'boolean' ), 'theme' => array( 'type' => 'string' ), 'settings' => array( 'type' => 'object' ), 'styles' => array( 'type' => 'object' ) ),
			),
			'wp_list_block_templates' => array(
				'type'       => 'object',
				'properties' => array( 'count' => array( 'type' => 'integer' ), 'templates' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'string' ), 'type' => array( 'type' => 'string' ), 'slug' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ), 'area' => array( 'type' => 'string' ), 'source' => array( 'type' => 'string' ), 'customized' => array( 'type' => 'boolean' ), 'has_theme_file' => array( 'type' => 'boolean' ) ) ) ) ),
			),
			'wp_get_block_template' => array(
				'type'       => 'object',
				'properties' => array( 'id' => array( 'type' => 'string' ), 'type' => array( 'type' => 'string' ), 'slug' => array( 'type' => 'string' ), 'source' => array( 'type' => 'string' ), 'content' => array( 'type' => 'string' ), 'stats' => array( 'type' => 'object', 'properties' => array( 'blocks' => array( 'type' => 'integer' ), 'by_namespace' => array( 'type' => 'object' ), 'core_html_blocks' => array( 'type' => 'integer' ), 'freeform_chars' => array( 'type' => 'integer' ) ) ) ),
			),
			'mcp_list_recent_changes' => array(
				'type'       => 'object',
				'properties' => array(
					'changes'      => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => self::change_summary_properties() ) ),
					'count'        => array( 'type' => 'integer' ),
					'total'        => array( 'type' => 'integer' ),
					'window_hours' => array( 'type' => 'integer' ),
				),
			),
			'mcp_get_skill' => array(
				'type'       => 'object',
				'properties' => array(
					'skill'  => array( 'type' => 'string' ),
					'name'   => array( 'type' => 'string' ),
					'covers' => array( 'type' => 'string' ),
					'version'  => array( 'type' => 'string' ),
					'text'     => array( 'type' => 'string', 'description' => 'The core of the skill or the workflow asked for.' ),
					'section'  => array( 'type' => 'string', 'description' => 'The workflow returned, or empty for the core of the skill.' ),
					'sections' => array( 'type' => 'array', 'description' => 'The workflows of the skill.', 'items' => array( 'type' => 'object', 'properties' => array( 'section' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ), 'summary' => array( 'type' => 'string' ) ) ) ),
					'skills' => array( 'type' => 'array', 'description' => 'The loaded skills, when no id was given.', 'items' => array( 'type' => 'object', 'properties' => array( 'skill' => array( 'type' => 'string' ), 'name' => array( 'type' => 'string' ), 'covers' => array( 'type' => 'string' ) ) ) ),
					'count'  => array( 'type' => 'integer' ),
					'note'   => array( 'type' => 'string' ),
				),
			),
			'mcp_get_change' => array(
				'type'       => 'object',
				'properties' => self::change_summary_properties() + array(
					'fields'               => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'field'         => array( 'type' => 'string' ),
								'before'        => array( 'description' => 'Value before the change, any JSON type.' ),
								'after'         => array( 'description' => 'Value the change wrote, any JSON type.' ),
								'current'       => array( 'description' => 'Value now, any JSON type.' ),
								'absent'        => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'before', 'after', 'current' ) ) ),
								'changed_since' => array( 'type' => 'boolean' ),
								'truncated'     => array( 'type' => 'boolean' ),
							),
						),
					),
					'fields_truncated'     => array( 'type' => 'boolean' ),
					'unchanged_fields'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'diffs'                => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'field'     => array( 'type' => 'string' ),
								'compare'   => array( 'type' => 'string' ),
								'unified'   => array( 'type' => 'string' ),
								'added'     => array( 'type' => 'integer' ),
								'removed'   => array( 'type' => 'integer' ),
								'truncated' => array( 'type' => 'boolean' ),
							),
						),
					),
					'changed_since_change' => array( 'type' => 'boolean' ),
					'note'                 => array( 'type' => 'string' ),
				),
			),
			'wp_security_triage' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'properties'           => array(
					'summary'        => array( 'type' => 'string' ),
					'indicators'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'checks_run'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'checks_skipped' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'partial'        => array( 'type' => 'boolean' ),
					'guardpress'     => array( 'type' => 'object' ),
				),
			),
			'wp_get_mcp_coexistence' => array(
				'type'       => 'object',
				'properties' => array(
					'checked_at'        => array( 'type' => 'string' ),
					'royal_mcp'         => array( 'type' => 'object' ),
					'other_mcp_servers' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'shared_addresses'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'abilities'         => array( 'type' => 'object' ),
					'discovery'         => array( 'type' => 'object' ),
				),
				'required'   => array( 'checked_at', 'other_mcp_servers', 'shared_addresses', 'abilities' ),
			),
			'wp_get_site_suggestions' => array(
				'type'       => 'object',
				'properties' => array(
					'suggestions' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'not_listed'  => array( 'type' => 'integer' ),
					'not_checked' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'put_off'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'access'      => array( 'type' => 'string' ),
					'note'        => array( 'type' => 'string' ),
					'checked_at'  => array( 'type' => 'string' ),
				),
			),
			'wp_get_site_status' => array(
				'type'       => 'object',
				'properties' => array(
					'wp_version'          => array( 'type' => 'string' ),
					'php_version'         => array( 'type' => 'string' ),
					'mysql_version'       => array( 'type' => array( 'string', 'null' ) ),
					'is_multisite'        => array( 'type' => 'boolean' ),
					'active_plugin_count' => array( 'type' => 'integer' ),
					'active_theme'        => array(
						'type'       => 'object',
						'properties' => array(
							'name'       => array( 'type' => 'string' ),
							'stylesheet' => array( 'type' => 'string' ),
							'template'   => array( 'type' => 'string' ),
							'version'    => array( 'type' => 'string' ),
						),
					),
					'memory_limit'        => array( 'type' => 'string' ),
					'max_upload_size'     => array( 'type' => 'string' ),
					'max_execution_time'  => array( 'type' => 'integer' ),
					'timezone'            => array( 'type' => 'string' ),
					'debug_log_enabled'   => array( 'type' => 'boolean' ),
					'disk_free_bytes'     => array( 'type' => array( 'integer', 'null' ) ),
					'disk_free_human'     => array( 'type' => array( 'string', 'null' ) ),
					'install_age_days'    => array( 'type' => array( 'integer', 'null' ) ),
					'site_url'            => array( 'type' => 'string' ),
					'home_url'            => array( 'type' => 'string' ),
				),
			),
			'wp_get_php_errors' => array(
				'type'       => 'object',
				'properties' => array(
					'capture_enabled' => array( 'type' => 'boolean' ),
					'captured_since'  => array( 'type' => array( 'string', 'null' ) ),
					'errors'          => array( 'type' => 'array' ),
					'paused_plugins'  => array( 'type' => 'array' ),
					'paused_themes'   => array( 'type' => 'array' ),
				),
			),
			'wp_get_error_log_tail' => array(
				'type'       => 'object',
				'properties' => array(
					'status'         => array( 'type' => 'string' ),
					'message'        => array( 'type' => 'string' ),
					'path'           => array( 'type' => 'string' ),
					'filesize_bytes' => array( 'type' => 'integer' ),
					'window_bytes'   => array( 'type' => 'integer' ),
					'truncated'      => array( 'type' => 'boolean' ),
					'filter'         => array( 'type' => 'string' ),
					'total_returned' => array( 'type' => 'integer' ),
					'lines'          => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
			),
			'wp_get_cron_schedule' => array(
				'type'       => 'object',
				'properties' => array(
					'events'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'hook'          => array( 'type' => 'string' ),
								'next_run_ts'   => array( 'type' => 'integer' ),
								'next_run_iso'  => array( 'type' => 'string' ),
								'seconds_until' => array( 'type' => 'integer' ),
								'is_overdue'    => array( 'type' => 'boolean' ),
								'recurrence'    => array( 'type' => array( 'string', 'null' ) ),
								'args'          => array( 'type' => 'array' ),
							),
						),
					),
					'total_count' => array( 'type' => 'integer' ),
					'now_ts'      => array( 'type' => 'integer' ),
					'now_iso'     => array( 'type' => 'string' ),
				),
			),
			'wp_search' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'title'   => array( 'type' => 'string' ),
						'type'    => array( 'type' => 'string' ),
						'url'     => array( 'type' => 'string' ),
						'slug'    => array( 'type' => 'string' ),
						'snippet' => array( 'type' => 'string' ),
						'content_length' => array( 'type' => 'integer' ),
					),
				),
			),

			// ==================== OPTIONS ====================
			'wp_get_option'          => array(
				'type'       => 'object',
				'properties' => array(
					'name'  => array( 'type' => 'string' ),
					'value' => array(), // any JSON type
				),
			),
			'wp_get_plugin_settings' => array(
				'type'       => 'object',
				'properties' => array(
					'slug'    => array( 'type' => 'string' ),
					'options' => array( 'type' => 'object', 'additionalProperties' => true ),
				),
			),
			'wp_update_option'       => array(
				'type'       => 'object',
				'properties' => array(
					'name'     => array( 'type' => 'string' ),
					'updated'  => array( 'type' => 'boolean' ),
					'previous' => array(), // any JSON type
				),
			),

			// ==================== MENUS ====================
			'wp_get_menus'      => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'id'        => array( 'type' => 'integer' ),
						'name'      => array( 'type' => 'string' ),
						'slug'      => array( 'type' => 'string' ),
						'count'     => array( 'type' => 'integer' ),
						'locations' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					),
				),
			),
			'wp_get_menu_items' => array(
				'type'  => 'array',
				'items' => self::menu_item_schema(),
			),
			'wp_create_menu_item' => self::menu_item_write_response_schema(),
			'wp_update_menu_item' => self::menu_item_write_response_schema(),
			'wp_delete_menu_item' => array(
				'type'       => 'object',
				'properties' => array(
					'success'      => array( 'type' => 'boolean' ),
					'menu_item_id' => array( 'type' => 'integer' ),
				),
			),
			'wp_reorder_menu_items' => array(
				'type'       => 'object',
				'properties' => array(
					'success'   => array( 'type' => 'boolean' ),
					'menu_id'   => array( 'type' => 'integer' ),
					'count'     => array( 'type' => 'integer' ),
					'reordered' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
					'skipped'   => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'menu_item_id' => array( 'type' => 'integer' ),
								'reason'       => array( 'type' => 'string' ),
							),
						),
					),
				),
			),

			// ==================== PLUGINS & THEMES ====================
			'wp_get_plugins' => array(
				'type'       => 'object',
				'properties' => array(
					'results'            => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'type'                => array( 'type' => 'string', 'enum' => array( 'regular', 'must_use', 'dropin' ) ),
								'name'                => array( 'type' => 'string' ),
								'version'             => array( 'type' => 'string' ),
								'active'              => array( 'type' => 'boolean' ),
								'network_active'      => array( 'type' => 'boolean' ),
								'modified_at'         => array( 'type' => array( 'string', 'null' ) ),
								'author'              => array( 'type' => 'string' ),
								'requires_wp'         => array( 'type' => array( 'string', 'null' ) ),
								'requires_php'        => array( 'type' => array( 'string', 'null' ) ),
								'tested_up_to'        => array( 'type' => array( 'string', 'null' ) ),
								'update_available'    => array( 'type' => 'boolean' ),
								'new_version'         => array( 'type' => array( 'string', 'null' ) ),
								'update_tested_up_to' => array( 'type' => array( 'string', 'null' ) ),
								'update_requires_php' => array( 'type' => array( 'string', 'null' ) ),
								'update_requires_wp'  => array( 'type' => array( 'string', 'null' ) ),
								'auto_update'         => array( 'type' => 'boolean' ),
							),
						),
					),
					'updates_checked_at' => array( 'type' => array( 'string', 'null' ) ),
				),
			),
			'wp_get_themes' => array(
				'type'       => 'object',
				'properties' => array(
					'results'            => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'slug'    => array( 'type' => 'string' ),
								'name'    => array( 'type' => 'string' ),
								'version' => array( 'type' => 'string' ),
								'active'  => array( 'type' => 'boolean' ),
								'author'  => array( 'type' => 'string' ),
							),
						),
					),
					'updates_checked_at' => array( 'type' => array( 'string', 'null' ) ),
				),
			),

			// ==================== THEME & APPEARANCE ====================
			'wp_get_active_theme' => array(
				'type'       => 'object',
				'properties' => array(
					'name'           => array( 'type' => 'string' ),
					'slug'           => array( 'type' => 'string' ),
					'template'       => array( 'type' => 'string' ),
					'stylesheet'     => array( 'type' => 'string' ),
					'version'        => array( 'type' => 'string' ),
					'author'         => array( 'type' => 'string' ),
					'description'    => array( 'type' => 'string' ),
					'parent_slug'    => array( 'type' => array( 'string', 'null' ) ),
					'screenshot_url' => array( 'type' => array( 'string', 'boolean' ) ),
					'status'         => array( 'type' => 'string' ),
				),
			),
			'wp_get_theme_mods'   => array(
				'type'                 => 'object',
				'additionalProperties' => true,
			),
			'wp_update_theme_mod' => array(
				'type'       => 'object',
				'properties' => array(
					'mod_name'       => array( 'type' => 'string' ),
					'previous_value' => array(),
					'new_value'      => array(),
				),
			),
			'wp_get_custom_css'    => array(
				'type'       => 'object',
				'properties' => array(
					'css'        => array( 'type' => 'string' ),
					'theme_slug' => array( 'type' => 'string' ),
					'post_id'    => array( 'type' => 'integer' ),
				),
			),
			'wp_update_custom_css' => array(
				'type'       => 'object',
				'properties' => array(
					'success'    => array( 'type' => 'boolean' ),
					'post_id'    => array( 'type' => 'integer' ),
					'theme_slug' => array( 'type' => 'string' ),
					'byte_count' => array( 'type' => 'integer' ),
				),
			),

			// ==================== SEO META ====================
			// Response varies by detected plugin (yoast/rankmath/none); loose object schema.
			'wp_get_seo_meta' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'properties'           => array(
					'plugin'                => array( 'type' => 'string' ),
					'post_id'               => array( 'type' => 'integer' ),
					'og_image'              => array( 'type' => array( 'string', 'null' ) ),
					'og_image_id'           => array( 'type' => array( 'integer', 'null' ) ),
					'twitter_image'         => array( 'type' => array( 'string', 'null' ) ),
					'twitter_image_id'      => array( 'type' => array( 'integer', 'null' ) ),
					'canonical'             => array( 'type' => array( 'string', 'null' ) ),
					'nofollow'              => array( 'type' => array( 'boolean', 'null' ) ),
					'primary_category'      => array( 'type' => array( 'integer', 'null' ) ),
					'primary_category_name' => array( 'type' => array( 'string', 'null' ) ),
					'unsupported_fields'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
			),
			'wp_update_seo_meta' => array(
				'type'       => 'object',
				'properties' => array(
					'plugin'       => array( 'type' => 'string' ),
					'post_id'      => array( 'type' => 'integer' ),
					'saved_fields' => array( 'type' => 'object', 'additionalProperties' => true ),
					'fields'       => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'       => 'object',
							'properties' => array(
								'before'    => array(),
								'requested' => array(),
								'saved'     => array(),
								'verified'  => array( 'type' => 'boolean' ),
							),
						),
					),
					'unsupported_fields' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'linked_meta'        => array( 'type' => 'object', 'additionalProperties' => true ),
				),
			),

			// ==================== PERMALINK STRUCTURE ====================
			'wp_get_permalink_structure' => array(
				'type'       => 'object',
				'properties' => array(
					'permalink_structure' => array( 'type' => 'string' ),
					'category_base'       => array( 'type' => 'string' ),
					'tag_base'            => array( 'type' => 'string' ),
				),
			),
			'wp_update_permalink_structure' => array(
				'type'       => 'object',
				'properties' => array(
					'success'  => array( 'type' => 'boolean' ),
					'previous' => array( 'type' => 'string' ),
					'current'  => array( 'type' => 'string' ),
				),
			),

			// ==================== POST REVISIONS ====================
			'wp_get_post_revisions' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'revision_id' => array( 'type' => 'integer' ),
						'parent_id'   => array( 'type' => 'integer' ),
						'author_id'   => array( 'type' => 'integer' ),
						'author_name' => array( 'type' => 'string' ),
						'date'        => array( 'type' => 'string' ),
						'title'       => array( 'type' => 'string' ),
						'word_count'  => array( 'type' => 'integer' ),
					),
				),
			),
			'wp_get_revision_content' => self::revision_content_response_schema(),
			'wp_diff_revisions'       => self::revision_diff_response_schema(),
			'wp_restore_revision' => array(
				'type'       => 'object',
				'properties' => array(
					'success'              => array( 'type' => 'boolean' ),
					'parent_id'            => array( 'type' => 'integer' ),
					'restored_revision_id' => array( 'type' => 'integer' ),
				),
			),
		);
	}

	// =============================================================
	// PARTIAL SCHEMAS — reused across multiple tools
	// =============================================================

	/** Fields of one change row, shared by the list and the detail view. */
	private static function change_summary_properties(): array {
		return array(
			'change_id'     => array( 'type' => 'string' ),
			'time'          => array( 'type' => 'string' ),
			'tool'          => array( 'type' => 'string' ),
			'target_label'  => array( 'type' => 'string' ),
			'undo_summary'  => array( 'type' => 'string' ),
			'target'        => array( 'type' => 'object' ),
			'connection'    => array(
				'type'       => 'object',
				'properties' => array(
					'type'      => array( 'type' => 'string', 'enum' => array( 'oauth-client', 'api-key', 'local-cli', 'other-mcp-server', 'browser-agent', 'none', 'unknown' ) ),
					'label'     => array( 'type' => 'string' ),
					'client_id' => array( 'type' => 'string' ),
				),
			),
			'status'        => array( 'type' => 'string', 'enum' => array( 'active', 'undone', 'expired', 'not_found' ) ),
			'undo_possible' => array( 'type' => 'boolean' ),
			'expires_at'    => array( 'type' => 'string' ),
			'undone_at'     => array( 'type' => 'string' ),
			'undo_token'    => array( 'type' => 'string' ),
			'user'          => array(
				'type'       => 'object',
				'properties' => array(
					'id'    => array( 'type' => 'integer' ),
					'login' => array( 'type' => 'string' ),
				),
			),
		);
	}

	private static function revision_content_response_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'revision_id'    => array( 'type' => 'integer' ),
				'parent_id'      => array( 'type' => 'integer' ),
				'date'           => array( 'type' => 'string' ),
				'author_name'    => array( 'type' => 'string' ),
				'title'          => array( 'type' => 'string' ),
				'content'        => array( 'type' => 'string' ),
				'excerpt'        => array( 'type' => 'string' ),
				'content_length' => array( 'type' => 'integer' ),
			),
		);
	}

	private static function revision_diff_response_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'from'          => array( 'type' => 'string' ),
				'to'            => array( 'type' => 'string' ),
				'identical'     => array( 'type' => 'boolean' ),
				'diff'          => array( 'type' => 'string' ),
				'lines_added'   => array( 'type' => 'integer' ),
				'lines_removed' => array( 'type' => 'integer' ),
				'truncated'     => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * Post/page summary shape returned by list endpoints (wp_get_posts, wp_get_pages).
	 * Loose additionalProperties=true because list handlers may include extras like
	 * featured_media_url that are host/plugin dependent.
	 */
	private static function post_summary_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'     => array( 'type' => 'integer' ),
				'title'  => array( 'type' => 'string' ),
				'status' => array( 'type' => 'string' ),
				'url'    => array( 'type' => 'string' ),
				'date'   => array( 'type' => 'string' ),
				'modified' => array( 'type' => array( 'string', 'null' ) ),
				'content_length' => array( 'type' => 'integer' ),
			),
		);
	}

	/**
	 * Full post/page shape returned by wp_get_post / wp_get_page. Loose because
	 * post arrays include a large surface of author/meta/taxonomy fields we don't
	 * enumerate exhaustively.
	 */
	private static function post_full_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'      => array( 'type' => 'integer' ),
				'title'   => array( 'type' => 'string' ),
				'content' => array( 'type' => 'string' ),
				'status'  => array( 'type' => 'string' ),
				'date'    => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Post write response — carries the actual saved values from a read-after-write
	 * verification to catch silent-drop / silent-modify failure classes.
	 */
	private static function post_write_response_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'              => array( 'type' => 'integer' ),
				'saved_fields'    => array( 'type' => 'object', 'additionalProperties' => true ),
				'modified_by_wp'  => array( 'type' => 'object', 'additionalProperties' => true ),
				'message'         => array( 'type' => 'string' ),
			),
		);
	}

	private static function replace_in_content_response_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'                    => array( 'type' => 'integer' ),
				'occurrences'           => array( 'type' => 'integer' ),
				'replaced'              => array( 'type' => 'integer' ),
				'verified'              => array( 'type' => 'boolean' ),
				'dry_run'               => array( 'type' => 'boolean' ),
				'content_length'        => array( 'type' => 'integer' ),
				'content_length_before' => array( 'type' => 'integer' ),
				'content_length_after'  => array( 'type' => 'integer' ),
				'modified_by_wp'        => array( 'type' => 'object', 'additionalProperties' => true ),
				'message'               => array( 'type' => 'string' ),
			),
		);
	}

	private static function message_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'message' => array( 'type' => 'string' ),
			),
		);
	}

	private static function message_with_result_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'message' => array( 'type' => 'string' ),
				'result'  => array(), // meta update result varies (bool | int meta_id)
			),
		);
	}

	private static function term_summary_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'          => array( 'type' => 'integer' ),
				'name'        => array( 'type' => 'string' ),
				'slug'        => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
				'count'       => array( 'type' => 'integer' ),
				'parent'      => array( 'type' => 'integer' ),
			),
		);
	}

	private static function term_write_response_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'term_id' => array( 'type' => 'integer' ),
				'message' => array( 'type' => 'string' ),
			),
		);
	}

	private static function comment_summary_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'      => array( 'type' => 'integer' ),
				'post_id' => array( 'type' => 'integer' ),
				'author'  => array( 'type' => 'string' ),
				'content' => array( 'type' => 'string' ),
				'date'    => array( 'type' => 'string' ),
				'status'  => array( 'type' => 'string' ),
			),
		);
	}

	private static function comment_status_change_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'comment_id' => array( 'type' => 'integer' ),
				'new_status' => array( 'type' => 'string' ),
			),
		);
	}

	private static function media_summary_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'         => array( 'type' => 'integer' ),
				'title'      => array( 'type' => 'string' ),
				'source_url' => array( 'type' => 'string' ),
				'alt_text'   => array( 'type' => 'string' ),
				'mime_type'  => array( 'type' => 'string' ),
				'date'       => array( 'type' => 'string' ),
			),
		);
	}

	private static function media_full_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'         => array( 'type' => 'integer' ),
				'title'      => array( 'type' => 'string' ),
				'source_url' => array( 'type' => 'string' ),
				'alt_text'   => array( 'type' => 'string' ),
				'mime_type'  => array( 'type' => 'string' ),
				'file_size'  => array( 'type' => array( 'integer', 'null' ) ),
				'width'      => array( 'type' => array( 'integer', 'null' ) ),
				'height'     => array( 'type' => array( 'integer', 'null' ) ),
				'sha256'     => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	private static function media_upload_response_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'properties'           => array(
				'id'         => array( 'type' => 'integer' ),
				'source_url' => array( 'type' => 'string' ),
			),
		);
	}

	private static function menu_item_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'     => array( 'type' => 'integer' ),
				'title'  => array( 'type' => 'string' ),
				'url'    => array( 'type' => 'string' ),
				'parent'    => array( 'type' => array( 'integer', 'string' ) ),
				'order'     => array( 'type' => 'integer' ),
				'type'      => array( 'type' => 'string' ),
				'object'    => array( 'type' => 'string' ),
				'object_id' => array( 'type' => 'integer' ),
				'target'    => array( 'type' => 'string' ),
			),
		);
	}

	private static function menu_item_write_response_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'menu_item_id' => array( 'type' => 'integer' ),
				'menu_id'      => array( 'type' => 'integer' ),
			),
		);
	}
}
