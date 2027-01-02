<?php
/**
 * Per-tool capability map for the WordPress Abilities API permission_callback.
 *
 * Ability-level cap is the FIRST gate (returns fast when caller lacks it).
 * Per-tool internal caps inside Server::execute_tool remain the SECOND, fine-grained
 * gate (e.g. read_post on a specific post ID). This map's job is to reject callers
 * who could never legitimately use the tool at all — not to duplicate object-level checks.
 *
 * Order of resolution:
 *   1. Explicit override in {@see $overrides}
 *   2. Prefix/verb heuristic in {@see infer_cap()}
 *   3. Conservative fallback: manage_options
 */

namespace Royal_MCP\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tool_Capabilities {

	/**
	 * Explicit per-tool overrides for atypical caps. Tools not listed fall through
	 * to {@see infer_cap()}. Keep this list tight — only tools whose cap can't be
	 * derived from the prefix + verb rules belong here.
	 */
	private static function overrides(): array {
		return array(
			// ==================== Core: options / admin ====================
			'wp_get_option'                 => 'manage_options',
			'wp_update_option'              => 'manage_options',
			'wp_get_plugin_settings'        => 'manage_options',
			'wp_get_permalink_structure'    => 'manage_options',
			'wp_update_permalink_structure' => 'manage_options',
			'wp_get_site_status'            => 'manage_options',
			'wp_get_mcp_coexistence'        => 'manage_options',
			'wp_security_triage'            => 'manage_options',
			'wp_audit_agent_readiness'      => 'manage_options',
			'wp_revoke_preview_links'       => 'edit_posts',
			'wp_clone_post_as_draft'        => 'edit_posts',
			'wp_get_php_errors'             => 'manage_options',
			'wp_get_error_log_tail'         => 'manage_options',
			'wp_get_cron_schedule'          => 'manage_options',
			'wp_get_plugins'                => 'activate_plugins',

			// ==================== Core: users ====================
			'wp_get_users' => 'list_users',
			'wp_get_user'  => 'list_users',

			// ==================== Core: themes + appearance ====================
			'wp_get_themes'       => 'switch_themes',
			'wp_get_active_theme' => 'switch_themes',
			'wp_get_theme_mods'   => 'edit_theme_options',
			'wp_get_theme_mod'    => 'edit_theme_options',
			'wp_get_widget'       => 'edit_theme_options',
			'wp_get_widgets'      => 'edit_theme_options',
			'wp_get_sidebars'     => 'edit_theme_options',
			'wp_update_widget'    => 'edit_theme_options',
			'wp_update_theme_mod' => 'edit_theme_options',
			'wp_get_custom_css'   => 'edit_theme_options',
			'wp_update_custom_css'=> 'edit_theme_options',

			// ==================== Core: menus ====================
			'wp_get_menus'          => 'edit_theme_options',
			'wp_get_menu_items'     => 'edit_theme_options',
			'wp_get_menu_item'      => 'edit_theme_options',
			'wp_create_menu_item'   => 'edit_theme_options',
			'wp_update_menu_item'   => 'edit_theme_options',
			'wp_delete_menu_item'   => 'edit_theme_options',
			'wp_delete_menu'        => 'edit_theme_options',
			'wp_update_global_styles'  => 'edit_theme_options',
			'wp_update_theme_design'   => 'edit_theme_options',
			'wp_update_block_template' => 'edit_theme_options',
			'wp_reorder_menu_items' => 'edit_theme_options',

			// ==================== Core: comments moderation ====================
			'wp_get_site_suggestions' => 'edit_posts',
			'wp_get_pending_comments' => 'moderate_comments',
			'wp_approve_comment'      => 'moderate_comments',
			'wp_spam_comment'         => 'moderate_comments',
			'wp_trash_comment'        => 'moderate_comments',
			'wp_delete_comment'       => 'moderate_comments',

			// ==================== Core: terms (write) ====================
			'wp_create_term'      => 'manage_categories',
			'wp_update_term'      => 'manage_categories',
			'wp_delete_term'      => 'manage_categories',
			'wp_get_term_meta'    => 'manage_categories',
			'wp_update_term_meta' => 'manage_categories',
			'wp_delete_term_meta' => 'manage_categories',
			'wp_get_terms'        => 'edit_posts', // Server.php:2042 uses edit_posts
			'wp_get_term'         => 'edit_posts', // term meta only for manage_categories, checked in the handler

			// ==================== Core: media ====================
			'wp_get_media'             => 'upload_files',
			'wp_get_media_item'        => 'upload_files',
			'wp_find_media'            => 'upload_files',
			'wp_count_media'           => 'upload_files',
			'wp_upload_media_from_url' => 'upload_files',
			'wp_upload_media'          => 'upload_files',

			// ==================== Core: pages (edit_pages, not edit_posts) ====================
			'wp_create_page' => 'edit_pages',
			'wp_update_page' => 'edit_pages',
			'wp_delete_page' => 'edit_pages',

			// ==================== Core: content find/replace ====================
			// 'replace' is not a verb infer_cap() knows, so both tools would
			// otherwise fall through to the manage_options fallback.
			'wp_replace_in_post' => 'edit_posts',
			'wp_replace_in_page' => 'edit_pages',

			// ==================== Core: revisions ====================
			// Revisions need edit_post on the parent, checked in the handler.
			'wp_diff_revisions' => 'edit_posts',

			// ==================== Core: site information any signed-in user may see ====================
			'wp_get_site_info'   => 'read',
			'wp_get_post_types'  => 'read',
			'wp_get_taxonomies'  => 'read',

			// ==================== Core: tool discovery and dispatch ====================
			// execute_tool runs the named tool through the same checks.
			'discover_tools' => 'read',
			'get_tool_info'  => 'read',
			'execute_tool'   => 'read',

			// ==================== Core: composed and page-check tools ====================
			'wp_publish_and_promote'  => 'publish_posts',
			'wp_verify_rendered_page' => 'edit_posts',
			'seo_audit_meta_tags'     => 'edit_posts',
			'rankmath_get_post_score' => 'edit_posts',
			'wp_audit_seo_bulk'       => 'manage_options',
			'wp_validate_schema'      => 'edit_posts',
			'wp_purge_and_verify_url' => 'manage_options',
			'wp_audit_application_passwords' => 'manage_options',
			'wp_set_maintenance_mode' => 'manage_options',
			'rlinks_get_top_links'    => 'manage_options',
			'wp_publish_and_launch' => 'publish_posts',
			'seo_optimize_for_launch' => 'edit_posts',
			'wp_prepare_for_launch' => 'manage_options',
			'wp_monthly_maintenance_report' => 'manage_options',
			'wp_migrate_theme_assets' => 'edit_others_posts',
			'wp_update_plugin' => 'update_plugins',
			'wp_update_theme' => 'update_themes',
			'wp_install_plugin' => 'install_plugins',
			'wp_install_theme' => 'install_themes',
			'wp_activate_plugin' => 'activate_plugins',
			'wp_deactivate_plugin' => 'activate_plugins',
			'wp_delete_plugin' => 'delete_plugins',
			'wp_switch_theme' => 'switch_themes',
			'wp_delete_theme' => 'delete_themes',
			'wp_set_plugin_auto_update' => 'update_plugins',
			'wp_set_theme_auto_update' => 'update_themes',
			'acf_create_field_group' => 'manage_options',
			'acf_clone_field_group' => 'manage_options',
			'acf_update_field_group' => 'manage_options',
			'acf_delete_field_group' => 'manage_options',
			'acf_import_field_group_json' => 'manage_options',
			'acf_export_field_group_json' => 'manage_options',
			'acf_add_field' => 'manage_options',
			'acf_update_field_definition' => 'manage_options',
			'acf_delete_field' => 'manage_options',
			'acf_reorder_fields' => 'manage_options',
			'acf_get_field_group_config' => 'manage_options',
			'acf_list_supported_field_types' => 'manage_options',
			'acf_register_post_type' => 'manage_options',
			'yoast_get_redirects'     => 'manage_options',

			// ==================== Core: connection health — any authenticated caller ====================
			'royal_mcp_connection_health' => 'read',

			// ==================== Core: blocks — per-post checks run in the handler ====================
			'wp_validate_blocks'         => 'edit_posts',
			'wp_list_block_types'        => 'edit_posts',
			'wp_insert_blocks'           => 'edit_posts',
			'wp_replace_block'           => 'edit_posts',
			'wp_move_block'              => 'edit_posts',
			'wp_replace_text_in_blocks'  => 'edit_posts',
			'wp_list_synced_patterns'    => 'edit_posts',
			'wp_get_synced_pattern'      => 'edit_posts',
			'wp_get_global_styles'       => 'edit_theme_options',
			'wp_get_theme_design'        => 'edit_theme_options',
			'spectra_get_global_styles'  => 'manage_options',
			'wp_list_block_templates'    => 'edit_theme_options',
			'wp_get_block_template'      => 'edit_theme_options',

			// ==================== Core: change history — each change is checked against its own capability ====================
			'mcp_list_recent_changes' => 'read',
			'mcp_get_change'          => 'read',
			'mcp_get_skill'           => 'read',
			// Undo only finds the caller's own changes and re-checks each operation's capability.
			'mcp_undo_last_operation' => 'read',

			// ==================== ForgeCache: admin ops ====================
			'fc_clear_cache'     => 'manage_options',
			'fc_get_cache_stats' => 'manage_options',
			'wpo_get_cache_status' => 'manage_options',
			'akismet_get_status' => 'manage_options',
			'fc_get_rum_stats'   => 'manage_options',
		);
	}

	/**
	 * Resolve the capability required to call a tool via the Abilities API.
	 */
	public static function for_tool( string $tool_name ): string {
		$overrides = self::overrides();
		if ( isset( $overrides[ $tool_name ] ) ) {
			return $overrides[ $tool_name ];
		}
		return self::infer_cap( $tool_name );
	}

	/**
	 * Prefix + verb heuristic for tools not in the override map.
	 * Order matters: match longest / most-specific prefix first.
	 */
	private static function infer_cap( string $tool_name ): string {
		// Content reads need edit_posts; each handler then checks the object.
		if ( preg_match( '/^(wp|royal_mcp)_(get|count|list|search)/', $tool_name ) ) {
			return 'edit_posts';
		}
		// Core write verbs default to edit_posts (loosest content-write cap).
		if ( preg_match( '/^wp_(create|update|delete|add|set|restore)_/', $tool_name ) ) {
			return 'edit_posts';
		}
		// Integration-namespace defaults inherit each integration's baseline.
		if ( strpos( $tool_name, 'wc_' ) === 0 )        return \Royal_MCP\Integrations\WooCommerce::is_available() ? 'manage_woocommerce' : 'manage_options';
		if ( strpos( $tool_name, 'elementor_' ) === 0 ) return 'edit_posts';
		if ( strpos( $tool_name, 'bebuilder_' ) === 0 ) return 'edit_posts';
		if ( strpos( $tool_name, 'fc_' ) === 0 )        return 'edit_posts';
		if ( strpos( $tool_name, 'sv_' ) === 0 )        return 'manage_options';
		if ( strpos( $tool_name, 'gp_' ) === 0 )        return 'manage_options';
		if ( strpos( $tool_name, 'rl_' ) === 0 )        return 'manage_options';
		if ( strpos( $tool_name, 'raif_' ) === 0 )      return 'manage_options';
		if ( strpos( $tool_name, 'rlinks_' ) === 0 )    return 'edit_posts';
		if ( strpos( $tool_name, 'acf_' ) === 0 )       return 'edit_posts';
		if ( strpos( $tool_name, 'divi_' ) === 0 )      return 'edit_posts';
		if ( strpos( $tool_name, 'yoast_' ) === 0 )     return 'edit_posts';
		if ( strpos( $tool_name, 'redirection_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'eps301_' ) === 0 ) return 'manage_options';
		// Events are public content, so reading needs no more than wp_get_posts; writing uses the plugin's own capabilities.
		if ( strpos( $tool_name, 'tec_' ) === 0 && ! \Royal_MCP\Integrations\EventsCalendar::is_available() ) return 'manage_options';
		if ( preg_match( '/^tec_(get|list)_/', $tool_name ) ) return 'read';
		if ( strpos( $tool_name, 'tec_' ) === 0 )  return \Royal_MCP\Integrations\EventsCalendar::cap( \Royal_MCP\Integrations\EventsCalendar::EVENT, 'edit_posts' );
		// TablePress's own capabilities, which exist only while TablePress is active;
		// each handler then checks the table.
		if ( strpos( $tool_name, 'tablepress_' ) === 0 && ! \Royal_MCP\Integrations\TablePress::is_available() ) return 'manage_options';
		if ( 'tablepress_create_table' === $tool_name ) return 'tablepress_add_tables';
		if ( 'tablepress_copy_table' === $tool_name )   return 'tablepress_copy_tables';
		if ( 'tablepress_update_cells' === $tool_name ) return 'tablepress_edit_tables';
		if ( 'tablepress_export_table' === $tool_name ) return 'tablepress_export_tables';
		if ( 'tablepress_get_table' === $tool_name )    return 'tablepress_edit_tables';
		if ( strpos( $tool_name, 'tablepress_' ) === 0 ) return 'tablepress_list_tables';
		if ( strpos( $tool_name, 'wpcode_' ) === 0 )     return \Royal_MCP\Integrations\WPCode::is_available() ? 'wpcode_edit_snippets' : 'manage_options';
		if ( strpos( $tool_name, 'complianz_' ) === 0 )  return \Royal_MCP\Integrations\Complianz::cap();
		if ( strpos( $tool_name, 'cookieyes_' ) === 0 )  return 'manage_options';
		if ( strpos( $tool_name, 'cookie_notice_' ) === 0 ) return \Royal_MCP\Integrations\CookieNotice::cap();
		if ( strpos( $tool_name, 'cptui_' ) === 0 )      return 'manage_options';
		if ( strpos( $tool_name, 'relevanssi_' ) === 0 ) return \Royal_MCP\Integrations\Relevanssi::cap_for( $tool_name );
		// Form entries hold personal data: administrators only.
		if ( strpos( $tool_name, 'ninjaforms_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'fluentform_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'formforge_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'rafp_' ) === 0 ) return 'manage_options';
		// Subscriber data and sending: administrators only (each tool also needs MailPoet's own permission).
		if ( strpos( $tool_name, 'mailpoet_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'image_optimisation_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'jetpack_' ) === 0 && 'jetpack_get_backup_status' !== $tool_name ) return 'manage_options';
		if ( strpos( $tool_name, 'rsssl_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'wpo_' ) === 0 ) return 'edit_posts';
		if ( strpos( $tool_name, 'wpmailsmtp_' ) === 0 ) return 'manage_options';
		// JetEngine field values on a post: anyone who can edit posts (each call checks that post); everything else is configuration.
		if ( 'jetengine_get_post_fields' === $tool_name || 'jetengine_update_post_fields' === $tool_name ) return 'edit_posts';
		if ( strpos( $tool_name, 'jetengine_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'fluentsmtp_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'mc4wp_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'akismet_' ) === 0 ) return 'moderate_comments';
		if ( strpos( $tool_name, 'llar_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'loginizer_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'aios_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'forminator_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'sg_security_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'sucuri_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'siteguard_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'cfdb7_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'metform_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'sureforms_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'formidable_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'simplehistory_' ) === 0 ) return 'edit_pages';
		if ( strpos( $tool_name, 'disable_comments_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'easywpsmtp_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'gosmtp_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'postsmtp_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'wpstatistics_' ) === 0 ) {
			// Administrators, or the capability WP Statistics' "view statistics" setting names.
			return ( current_user_can( 'manage_options' ) || ! class_exists( '\\Royal_MCP\\Integrations\\WPStatistics' ) ) ? 'manage_options' : \Royal_MCP\Integrations\WPStatistics::cap();
		}
		if ( strpos( $tool_name, 'wpal_' ) === 0 ) return 'manage_options';
		if ( strpos( $tool_name, 'snippets_' ) === 0 ) {
			if ( function_exists( '\Code_Snippets\code_snippets' ) ) {
				return \Code_Snippets\code_snippets()->get_cap();
			}
			return is_multisite() ? 'manage_network_options' : 'manage_options';
		}

		// Unknown prefix — conservative default.
		return 'manage_options';
	}
}
