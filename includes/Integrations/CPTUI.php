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
 * Custom Post Type UI MCP integration: list the post types and taxonomies it
 * registers, register new ones, and edit their labels, with dry run and undo.
 *
 * New entries are saved through Custom Post Type UI's own save functions with
 * a complete settings array, so they appear and stay editable in its screens.
 * Label edits change only the label keys of the stored entry and run its save
 * filters. A new post type or taxonomy is registered in the same request and
 * the rewrite rules are refreshed, so its addresses work at once.
 *
 * Not offered: deleting a post type or taxonomy, renaming a slug, changing
 * addresses, visibility or capabilities of an existing entry, and the settings
 * that name PHP callbacks or classes. An undo of a new entry is refused once
 * content of that type exists.
 */
class CPTUI {

	const PLUGIN = 'Custom Post Type UI';

	const POST_TYPE_LABELS = [
		'menu_name', 'all_items', 'add_new', 'add_new_item', 'edit_item', 'new_item', 'view_item', 'view_items', 'search_items',
		'not_found', 'not_found_in_trash', 'parent_item_colon', 'featured_image', 'set_featured_image', 'remove_featured_image',
		'use_featured_image', 'archives', 'insert_into_item', 'uploaded_to_this_item', 'filter_items_list', 'filter_by_date',
		'items_list_navigation', 'items_list', 'attributes', 'name_admin_bar', 'item_published', 'item_published_privately',
		'item_reverted_to_draft', 'item_trashed', 'item_scheduled', 'item_updated',
	];

	const TAXONOMY_LABELS = [
		'menu_name', 'all_items', 'edit_item', 'view_item', 'update_item', 'add_new_item', 'new_item_name', 'parent_item',
		'parent_item_colon', 'search_items', 'popular_items', 'separate_items_with_commas', 'add_or_remove_items',
		'choose_from_most_used', 'not_found', 'no_terms', 'filter_by_item', 'items_list_navigation', 'items_list',
		'back_to_items', 'name_field_description', 'parent_field_description', 'slug_field_description', 'desc_field_description',
	];

	/** Post type features, by argument value => stored value. */
	const SUPPORTS = [
		'title' => 'title', 'editor' => 'editor', 'thumbnail' => 'thumbnail', 'excerpt' => 'excerpts', 'author' => 'author',
		'comments' => 'comments', 'trackbacks' => 'trackbacks', 'custom-fields' => 'custom-fields', 'revisions' => 'revisions',
		'page-attributes' => 'page-attributes', 'post-formats' => 'post-formats',
	];

	const TOOL_ARGS = [
		'cptui_list_post_types'         => [ 'include_counts' ],
		'cptui_list_taxonomies'         => [ 'include_counts' ],
		'cptui_register_post_type'      => [ 'post_type_key', 'singular_label', 'plural_label', 'slug', 'description', 'supports', 'taxonomies', 'public', 'show_in_rest', 'has_archive', 'hierarchical', 'exclude_from_search', 'show_in_menu', 'menu_position', 'menu_icon', 'capability_type', 'dry_run' ],
		'cptui_register_taxonomy'       => [ 'taxonomy_key', 'singular_label', 'plural_label', 'object_types', 'slug', 'description', 'hierarchical', 'public', 'show_in_rest', 'show_admin_column', 'dry_run' ],
		'cptui_update_post_type_labels' => [ 'post_type_key', 'singular_label', 'plural_label', 'labels', 'description', 'dry_run' ],
		'cptui_update_taxonomy_labels'  => [ 'taxonomy_key', 'singular_label', 'plural_label', 'labels', 'description', 'dry_run' ],
	];

	public static function is_available() {
		return defined( 'CPTUI_VERSION' ) && function_exists( 'cptui_get_post_type_data' ) && function_exists( 'cptui_update_post_type' ) && function_exists( 'cptui_update_taxonomy' );
	}

	public static function get_tools() {
		$dry_run = [ 'type' => 'boolean', 'description' => 'true checks everything and returns what would be saved, and changes nothing (no undo token). Default false.' ];
		$labels  = static function ( array $keys ) {
			$props = [];
			foreach ( $keys as $k ) {
				$props[ $k ] = [ 'type' => 'string' ];
			}
			return [ 'type' => 'object', 'additionalProperties' => false, 'properties' => $props, 'description' => 'Individual labels to set; an empty string goes back to the default label.' ];
		};
		$counts = [ 'type' => 'boolean', 'description' => 'Include post or term counts (default true).' ];
		return [
			[
				'name'        => 'cptui_list_post_types',
				'description' => 'List the post types Custom Post Type UI registers: key, singular and plural labels, description, public, show in UI and REST (with REST base), archive, hierarchy, address (rewrite) settings, supported features, attached taxonomies, menu icon and position, all labels, whether it is registered now, and post counts. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => [ 'include_counts' => $counts ] ],
			],
			[
				'name'        => 'cptui_list_taxonomies',
				'description' => 'List the taxonomies Custom Post Type UI registers: key, singular and plural labels, the post types they attach to, public, hierarchy, show in UI, REST and admin column, address (rewrite) settings, all labels, whether it is registered now, and the term count. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'additionalProperties' => false, 'properties' => [ 'include_counts' => $counts ] ],
			],
			[
				'name'        => 'cptui_register_post_type',
				'description' => 'Register a new custom post type through Custom Post Type UI, so it shows and stays editable in its screens. It is registered at once and the rewrite rules are refreshed, so its addresses work straight away. Refused when the key is reserved by WordPress or Custom Post Type UI, already registered (by WordPress, a plugin, the theme or Custom Post Type UI), matches a page address, or the address slug is used by another post type. Defaults follow Custom Post Type UI\'s own: public, shown in REST, no archive (has_archive false), not hierarchical, features title, editor and featured image. dry_run true checks and returns the entry that would be saved. Returns the admin URL and an undo token; the undo is refused once posts of the type exist or the entry was changed since. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'post_type_key', 'singular_label', 'plural_label' ],
					'properties'           => [
						'post_type_key'       => [ 'type' => 'string', 'description' => 'Post type key: lowercase letters, numbers, hyphens and underscores, at most 20 characters (e.g. "project").' ],
						'singular_label'      => [ 'type' => 'string', 'description' => 'Singular label (e.g. "Project").' ],
						'plural_label'        => [ 'type' => 'string', 'description' => 'Plural label (e.g. "Projects").' ],
						'slug'                => [ 'type' => 'string', 'description' => 'Address base. Default: the post type key.' ],
						'description'         => [ 'type' => 'string', 'description' => 'Short description.' ],
						'supports'            => [ 'type' => 'array', 'items' => [ 'type' => 'string', 'enum' => array_keys( self::SUPPORTS ) ], 'description' => 'Features. Default ["title", "editor", "thumbnail"].' ],
						'taxonomies'          => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'description' => 'Existing taxonomies to attach (e.g. ["category", "post_tag"]).' ],
						'public'              => [ 'type' => 'boolean', 'description' => 'Visible on the site and in admin. Default true.' ],
						'show_in_rest'        => [ 'type' => 'boolean', 'description' => 'REST API and block editor. Default true.' ],
						'has_archive'         => [ 'type' => 'boolean', 'description' => 'Archive page at the slug. Default false (Custom Post Type UI\'s default).' ],
						'hierarchical'        => [ 'type' => 'boolean', 'description' => 'Parent and child entries, like pages. Default false.' ],
						'exclude_from_search' => [ 'type' => 'boolean', 'description' => 'Leave out of site search. Default false.' ],
						'show_in_menu'        => [ 'type' => 'boolean', 'description' => 'Own admin menu item. Default true.' ],
						'menu_position'       => [ 'type' => 'integer', 'description' => 'Position in the admin menu (0-1000).' ],
						'menu_icon'           => [ 'type' => 'string', 'description' => 'Dashicon name (e.g. "dashicons-portfolio") or an https image address.' ],
						'capability_type'     => [ 'type' => 'string', 'enum' => [ 'post', 'page' ], 'description' => 'Permissions like posts or like pages. Default post.' ],
						'dry_run'             => $dry_run,
					],
				],
			],
			[
				'name'        => 'cptui_register_taxonomy',
				'description' => 'Register a new taxonomy through Custom Post Type UI for one or more existing post types, so it shows and stays editable in its screens. It is registered at once and the rewrite rules are refreshed. Refused when the key is reserved by WordPress or Custom Post Type UI or already registered, or a post type does not exist. Defaults follow Custom Post Type UI\'s own: public, shown in REST, not hierarchical (tags), no admin column. dry_run true checks and returns the entry that would be saved. Returns an undo token; the undo is refused once terms of the taxonomy exist or the entry was changed since. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'taxonomy_key', 'singular_label', 'plural_label', 'object_types' ],
					'properties'           => [
						'taxonomy_key'      => [ 'type' => 'string', 'description' => 'Taxonomy key: lowercase letters, numbers, hyphens and underscores, at most 32 characters (e.g. "genre").' ],
						'singular_label'    => [ 'type' => 'string', 'description' => 'Singular label (e.g. "Genre").' ],
						'plural_label'      => [ 'type' => 'string', 'description' => 'Plural label (e.g. "Genres").' ],
						'object_types'      => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'description' => 'Existing post types the taxonomy attaches to (e.g. ["project"]).' ],
						'slug'              => [ 'type' => 'string', 'description' => 'Address base. Default: the taxonomy key.' ],
						'description'       => [ 'type' => 'string', 'description' => 'Short description.' ],
						'hierarchical'      => [ 'type' => 'boolean', 'description' => 'Parent and child terms, like categories. Default false.' ],
						'public'            => [ 'type' => 'boolean', 'description' => 'Visible on the site. Default true.' ],
						'show_in_rest'      => [ 'type' => 'boolean', 'description' => 'REST API and block editor. Default true.' ],
						'show_admin_column' => [ 'type' => 'boolean', 'description' => 'Column in the post list. Default false.' ],
						'dry_run'           => $dry_run,
					],
				],
			],
			[
				'name'        => 'cptui_update_post_type_labels',
				'description' => 'Change the labels and description of a post type registered by Custom Post Type UI: singular_label, plural_label, any of the individual labels (menu name, add new, edit item, ...) and description. Pass only what changes; an empty individual label goes back to the default. Key, address, visibility and features are not changed. dry_run true previews. Returns an undo token; the undo is refused when those labels changed again since. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'post_type_key' ],
					'properties'           => [
						'post_type_key'  => [ 'type' => 'string', 'description' => 'Post type key from cptui_list_post_types.' ],
						'singular_label' => [ 'type' => 'string', 'description' => 'New singular label.' ],
						'plural_label'   => [ 'type' => 'string', 'description' => 'New plural label.' ],
						'labels'         => $labels( self::POST_TYPE_LABELS ),
						'description'    => [ 'type' => 'string', 'description' => 'New short description.' ],
						'dry_run'        => $dry_run,
					],
				],
			],
			[
				'name'        => 'cptui_update_taxonomy_labels',
				'description' => 'Change the labels and description of a taxonomy registered by Custom Post Type UI: singular_label, plural_label, any of the individual labels (menu name, add new item, search items, ...) and description. Pass only what changes; an empty individual label goes back to the default. Key, address, post types and the default term are not changed. dry_run true previews. Returns an undo token; the undo is refused when those labels changed again since. Administrators only.',
				'inputSchema' => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'taxonomy_key' ],
					'properties'           => [
						'taxonomy_key'   => [ 'type' => 'string', 'description' => 'Taxonomy key from cptui_list_taxonomies.' ],
						'singular_label' => [ 'type' => 'string', 'description' => 'New singular label.' ],
						'plural_label'   => [ 'type' => 'string', 'description' => 'New plural label.' ],
						'labels'         => $labels( self::TAXONOMY_LABELS ),
						'description'    => [ 'type' => 'string', 'description' => 'New short description.' ],
						'dry_run'        => $dry_run,
					],
				],
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		// The capability check comes first, so callers who could never use these
		// tools are not told whether Custom Post Type UI is installed.
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to use Custom Post Type UI tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Custom Post Type UI is not active' );
		}
		if ( ! isset( self::TOOL_ARGS[ $name ] ) ) {
			throw new \Exception( 'Unknown Custom Post Type UI tool: ' . esc_html( (string) $name ) );
		}
		$args = is_array( $args ) ? $args : [];
		CachePlugins::check_args( $args, self::TOOL_ARGS[ $name ] );
		switch ( $name ) {
			case 'cptui_list_post_types':
				return self::list_post_types( $args );
			case 'cptui_list_taxonomies':
				return self::list_taxonomies( $args );
			case 'cptui_register_post_type':
				return self::register_post_type( $args );
			case 'cptui_register_taxonomy':
				return self::register_taxonomy( $args );
			case 'cptui_update_post_type_labels':
				return self::update_labels( 'post_type', $args );
			default:
				return self::update_labels( 'taxonomy', $args );
		}
	}

	// ============ Reads ============

	private static function list_post_types( array $args ) {
		$counts = ! array_key_exists( 'include_counts', $args ) || CachePlugins::flag( $args, 'include_counts', true );
		$out    = [];
		foreach ( self::entries( 'post_type' ) as $key => $e ) {
			$out[] = self::post_type_row( (string) $key, $e, $counts );
		}
		return [ 'post_types' => $out, 'total' => count( $out ) ];
	}

	private static function list_taxonomies( array $args ) {
		$counts = ! array_key_exists( 'include_counts', $args ) || CachePlugins::flag( $args, 'include_counts', true );
		$out    = [];
		foreach ( self::entries( 'taxonomy' ) as $key => $e ) {
			$out[] = self::taxonomy_row( (string) $key, $e, $counts );
		}
		return [ 'taxonomies' => $out, 'total' => count( $out ) ];
	}

	private static function post_type_row( $key, array $e, $counts ) {
		$has_archive = self::bool( $e['has_archive'] ?? 'false' );
		$archive_str = trim( (string) ( $e['has_archive_string'] ?? '' ) );
		$row = [
			'post_type_key'  => $key,
			'singular_label' => self::text( $e['singular_label'] ?? '' ),
			'plural_label'   => self::text( $e['label'] ?? '' ),
			'description'    => (string) ( $e['description'] ?? '' ),
			'public'         => self::bool( $e['public'] ?? 'true' ),
			'show_ui'        => self::bool( $e['show_ui'] ?? 'true' ),
			'show_in_rest'   => self::bool( $e['show_in_rest'] ?? 'true' ),
			'rest_base'      => (string) ( $e['rest_base'] ?? '' ),
			'has_archive'    => $has_archive && '' !== $archive_str ? $archive_str : $has_archive,
			'hierarchical'   => self::bool( $e['hierarchical'] ?? 'false' ),
			'exclude_from_search' => self::bool( $e['exclude_from_search'] ?? 'false' ),
			'rewrite'        => [
				'enabled'    => self::bool( $e['rewrite'] ?? 'true' ),
				'slug'       => '' !== trim( (string) ( $e['rewrite_slug'] ?? '' ) ) ? (string) $e['rewrite_slug'] : $key,
				'with_front' => self::bool( $e['rewrite_withfront'] ?? 'true' ),
			],
			'supports'       => array_values( array_map( static function ( $s ) { return 'excerpts' === $s ? 'excerpt' : (string) $s; }, (array) ( $e['supports'] ?? [] ) ) ),
			'taxonomies'     => array_values( array_map( 'strval', (array) ( $e['taxonomies'] ?? [] ) ) ),
			'menu_icon'      => isset( $e['menu_icon'] ) && is_string( $e['menu_icon'] ) ? $e['menu_icon'] : null,
			'menu_position'  => isset( $e['menu_position'] ) && '' !== (string) $e['menu_position'] ? (int) $e['menu_position'] : null,
			'labels'         => self::labels_out( (array) ( $e['labels'] ?? [] ) ),
			'registered'     => post_type_exists( $key ),
		];
		if ( $counts ) {
			$row['post_counts'] = self::post_counts( $key );
		}
		return $row;
	}

	private static function taxonomy_row( $key, array $e, $counts ) {
		$row = [
			'taxonomy_key'      => $key,
			'singular_label'    => self::text( $e['singular_label'] ?? '' ),
			'plural_label'      => self::text( $e['label'] ?? '' ),
			'description'       => (string) ( $e['description'] ?? '' ),
			'object_types'      => array_values( array_map( 'strval', (array) ( $e['object_types'] ?? [] ) ) ),
			'public'            => self::bool( $e['public'] ?? 'true' ),
			'hierarchical'      => self::bool( $e['hierarchical'] ?? 'false' ),
			'show_ui'           => self::bool( $e['show_ui'] ?? 'true' ),
			'show_in_rest'      => self::bool( $e['show_in_rest'] ?? 'true' ),
			'show_admin_column' => self::bool( $e['show_admin_column'] ?? 'false' ),
			'rewrite'           => [
				'enabled'      => self::bool( $e['rewrite'] ?? 'true' ),
				'slug'         => '' !== trim( (string) ( $e['rewrite_slug'] ?? '' ) ) ? (string) $e['rewrite_slug'] : $key,
				'with_front'   => self::bool( $e['rewrite_withfront'] ?? '1' ),
				'hierarchical' => self::bool( $e['rewrite_hierarchical'] ?? '0' ),
			],
			'labels'            => self::labels_out( (array) ( $e['labels'] ?? [] ) ),
			'registered'        => taxonomy_exists( $key ),
		];
		if ( $counts ) {
			$row['term_count'] = self::term_count( $key );
		}
		return $row;
	}

	// ============ Register ============

	private static function register_post_type( array $args ) {
		$key = self::key_arg( $args, 'post_type_key', 20 );
		list( $singular, $plural ) = self::name_labels( $args );
		$all = self::entries( 'post_type' );
		self::refuse_taken_post_type( $key, $all );

		$slug = self::slug_arg( $args, $key );
		self::refuse_slug_collision( $slug );
		$supports = [ 'title', 'editor', 'thumbnail' ];
		if ( array_key_exists( 'supports', $args ) ) {
			if ( ! is_array( $args['supports'] ) ) {
				throw new Tool_Refusal( 'invalid_argument', 'supports must be a list.' );
			}
			$supports = [];
			foreach ( $args['supports'] as $s ) {
				if ( ! is_string( $s ) || ! isset( self::SUPPORTS[ $s ] ) ) {
					throw new Tool_Refusal( 'invalid_supports_value', sprintf( 'Unknown supports value. Allowed: %s.', implode( ', ', array_keys( self::SUPPORTS ) ) ) );
				}
				$supports[] = $s;
			}
		}
		$taxes = self::existing_list( $args, 'taxonomies', 'taxonomy_exists', 'unknown_taxonomy', 'taxonomy' );
		$public = self::flag( $args, 'public', true );
		$icon   = '';
		if ( isset( $args['menu_icon'] ) && '' !== $args['menu_icon'] ) {
			$icon = is_string( $args['menu_icon'] ) ? trim( $args['menu_icon'] ) : '';
			$ok   = preg_match( '/^dashicons-[a-z0-9-]{1,60}$/', $icon ) || ( 0 === strpos( $icon, 'https://' ) && strlen( $icon ) <= 500 && false !== wp_http_validate_url( $icon ) );
			if ( ! $ok ) {
				throw new Tool_Refusal( 'invalid_menu_icon', 'menu_icon must be a dashicon name such as dashicons-portfolio, or an https image address.' );
			}
			$icon = 0 === strpos( $icon, 'https://' ) ? esc_url_raw( $icon ) : $icon;
		}
		$position = '';
		if ( array_key_exists( 'menu_position', $args ) && null !== $args['menu_position'] ) {
			if ( ! is_int( $args['menu_position'] ) && ! ( is_string( $args['menu_position'] ) && ctype_digit( $args['menu_position'] ) ) ) {
				throw new Tool_Refusal( 'invalid_argument', 'menu_position must be a whole number from 0 to 1000.' );
			}
			$position = (string) max( 0, min( 1000, (int) $args['menu_position'] ) );
		}
		$cap = isset( $args['capability_type'] ) ? (string) $args['capability_type'] : 'post';
		if ( ! in_array( $cap, [ 'post', 'page' ], true ) ) {
			throw new Tool_Refusal( 'invalid_argument', 'capability_type must be post or page.' );
		}
		$description = self::description_arg( $args );

		$b    = static function ( $v ) { return $v ? 'true' : 'false'; };
		$form = [
			'name'                  => $key,
			'label'                 => $plural,
			'singular_label'        => $singular,
			'description'           => '',
			'public'                => $b( $public ),
			'publicly_queryable'    => $b( $public ),
			'show_ui'               => 'true',
			'show_in_nav_menus'     => $b( $public ),
			'delete_with_user'      => 'false',
			'show_in_rest'          => $b( self::flag( $args, 'show_in_rest', true ) ),
			'rest_base'             => '',
			'rest_controller_class' => '',
			'rest_namespace'        => '',
			'has_archive'           => $b( self::flag( $args, 'has_archive', false ) ),
			'has_archive_string'    => '',
			'exclude_from_search'   => $b( self::flag( $args, 'exclude_from_search', false ) ),
			'capability_type'       => $cap,
			'hierarchical'          => $b( self::flag( $args, 'hierarchical', false ) ),
			'can_export'            => 'false',
			'rewrite'               => 'true',
			'rewrite_slug'          => $slug === $key ? '' : $slug,
			'rewrite_withfront'     => 'true',
			'query_var'             => 'true',
			'query_var_slug'        => '',
			'menu_position'         => $position,
			'show_in_menu'          => $b( self::flag( $args, 'show_in_menu', true ) ),
			'show_in_menu_string'   => '',
			'menu_icon'             => $icon,
			'register_meta_box_cb'  => '',
			'custom_supports'       => '',
			'enter_title_here'      => '',
		];
		$stored_supports = array_values( array_map( static function ( $s ) { return self::SUPPORTS[ $s ]; }, $supports ) );
		$data = [
			'cpt_custom_post_type' => wp_slash( $form ),
			'cpt_labels'           => [],
			'cpt_supports'         => $stored_supports,
			'cpt_addon_taxes'      => $taxes,
			'cpt_original'         => '',
			'cpt_type_status'      => 'new',
			'update_post_types'    => '',
		];
		$planned = array_merge( $form, [
			'label'          => self::stored_label( $plural ),
			'singular_label' => self::stored_label( $singular ),
			'description'    => $description,
			'menu_icon'      => '' === $icon ? null : $icon,
			'register_meta_box_cb' => null,
			'supports'       => $stored_supports,
			'taxonomies'     => $taxes,
			'labels'         => [],
		] );
		if ( self::dry_run( $args ) ) {
			return Envelope::success(
				sprintf( '[dry-run] Post type "%s" (%s) can be registered; nothing was saved.', $singular, $key ),
				[ 'dry_run' => true, 'post_type_key' => $key, 'slug' => $slug, 'entry' => self::post_type_row( $key, $planned, false ) ]
			);
		}

		$set_description = static function ( $types, $name ) use ( $key, $description ) {
			if ( $name === $key && isset( $types[ $key ] ) && is_array( $types[ $key ] ) ) {
				$types[ $key ]['description'] = $description;
			}
			return $types;
		};
		add_filter( 'cptui_pre_save_post_type', $set_description, 1, 2 );
		$callbacks = self::error_callbacks();
		try {
			$result = self::without_form_input( static function () use ( $data ) {
				return cptui_update_post_type( $data );
			} );
		} finally {
			remove_filter( 'cptui_pre_save_post_type', $set_description, 1 );
		}
		$entry = self::entries( 'post_type' )[ $key ] ?? null;
		if ( 'error' === $result || ! is_array( $entry ) ) {
			throw new Tool_Refusal( 'cptui_refused', sprintf( 'Custom Post Type UI did not save the post type: %s Nothing was registered.', self::cptui_message( $callbacks ) ) );
		}
		if ( ! post_type_exists( $key ) ) {
			cptui_register_single_post_type( array_merge( [ 'map_meta_cap' => true ], $entry ) );
		}
		self::refresh_rewrites();
		$undo = Undo_Store::store( [
			'op'           => 'cptui_register_post_type',
			'summary'      => sprintf( 'Remove the post type "%s" (%s) registered through Custom Post Type UI', \Royal_MCP\MCP\Support\Change_View::clean_label( $singular ), $key ),
			'target'       => [ 'post_type_key' => $key ],
			'pre_op_state' => [ 'entry_hash' => self::entry_hash( $entry ) ],
		] );
		return Envelope::success(
			sprintf( 'Registered post type "%s" (%s) in Custom Post Type UI; it is live now and its addresses work.', $singular, $key ),
			[
				'dry_run'        => false,
				'post_type_key'  => $key,
				'slug'           => $slug,
				'registered'     => post_type_exists( $key ),
				'rewrite_ready'  => self::rewrite_ready( $slug ),
				'admin_url'      => admin_url( 'edit.php?post_type=' . $key ),
				'cptui_edit_url' => admin_url( 'admin.php?page=cptui_manage_post_types&action=edit&cptui_post_type=' . $key ),
				'entry'          => self::post_type_row( $key, $entry, false ),
			],
			$undo ?: null
		);
	}

	private static function register_taxonomy( array $args ) {
		$key = self::key_arg( $args, 'taxonomy_key', 32 );
		list( $singular, $plural ) = self::name_labels( $args );
		$all = self::entries( 'taxonomy' );
		if ( isset( $all[ $key ] ) ) {
			throw new Tool_Refusal( 'taxonomy_exists', sprintf( 'Custom Post Type UI already has a taxonomy "%s". Edit it there instead. Nothing was registered.', $key ) );
		}
		if ( taxonomy_exists( $key ) ) {
			throw new Tool_Refusal( 'taxonomy_exists', sprintf( 'A taxonomy "%s" is already registered on this site (by WordPress, a plugin or the theme). Nothing was registered.', $key ) );
		}
		$reserved = function_exists( 'cptui_reserved_taxonomies' ) ? (array) cptui_reserved_taxonomies() : [];
		if ( in_array( $key, array_merge( $reserved, self::wp_reserved_terms() ), true ) ) {
			throw new Tool_Refusal( 'reserved_taxonomy_key', sprintf( 'taxonomy_key "%s" is reserved by WordPress or Custom Post Type UI. Nothing was registered.', $key ) );
		}
		if ( true === self::without_form_input( static function () use ( $key, $all ) { return apply_filters( 'cptui_taxonomy_slug_exists', false, $key, $all ); } ) ) {
			throw new Tool_Refusal( 'taxonomy_exists', sprintf( 'Custom Post Type UI refuses the key "%s" as already in use. Nothing was registered.', $key ) );
		}
		if ( ! isset( $args['object_types'] ) || ! is_array( $args['object_types'] ) || [] === $args['object_types'] ) {
			throw new Tool_Refusal( 'missing_argument', 'object_types must list at least one existing post type.' );
		}
		$types = self::existing_list( $args, 'object_types', 'post_type_exists', 'unknown_post_type', 'post type' );
		$slug  = self::slug_arg( $args, $key );
		self::refuse_slug_collision( $slug );
		$public = self::flag( $args, 'public', true );
		$description = self::description_arg( $args );
		$b    = static function ( $v ) { return $v ? 'true' : 'false'; };
		$form = [
			'name'                  => $key,
			'label'                 => $plural,
			'singular_label'        => $singular,
			'description'           => $description,
			'public'                => $b( $public ),
			'publicly_queryable'    => $b( $public ),
			'hierarchical'          => $b( self::flag( $args, 'hierarchical', false ) ),
			'show_ui'               => 'true',
			'show_in_menu'          => 'true',
			'show_in_nav_menus'     => $b( $public ),
			'query_var'             => 'true',
			'query_var_slug'        => '',
			'rewrite'               => 'true',
			'rewrite_slug'          => $slug === $key ? '' : $slug,
			'rewrite_withfront'     => '1',
			'rewrite_hierarchical'  => '0',
			'show_admin_column'     => $b( self::flag( $args, 'show_admin_column', false ) ),
			'show_in_rest'          => $b( self::flag( $args, 'show_in_rest', true ) ),
			'show_tagcloud'         => 'true',
			'sort'                  => 'false',
			'show_in_quick_edit'    => '',
			'rest_base'             => '',
			'rest_controller_class' => '',
			'rest_namespace'        => '',
			'meta_box_cb'           => '',
			'default_term'          => '',
		];
		$data = [
			'cpt_custom_tax'  => wp_slash( $form ),
			'cpt_tax_labels'  => [],
			'cpt_post_types'  => $types,
			'tax_original'    => '',
			'cpt_tax_status'  => 'new',
			'update_taxonomy' => '',
		];
		if ( self::dry_run( $args ) ) {
			$planned = array_merge( $form, [ 'label' => self::stored_label( $plural ), 'singular_label' => self::stored_label( $singular ), 'labels' => [], 'object_types' => $types ] );
			return Envelope::success(
				sprintf( '[dry-run] Taxonomy "%s" (%s) can be registered; nothing was saved.', $singular, $key ),
				[ 'dry_run' => true, 'taxonomy_key' => $key, 'slug' => $slug, 'entry' => self::taxonomy_row( $key, $planned, false ) ]
			);
		}
		$callbacks = self::error_callbacks();
		$result    = self::without_form_input( static function () use ( $data ) {
			return cptui_update_taxonomy( $data );
		} );
		$entry = self::entries( 'taxonomy' )[ $key ] ?? null;
		if ( 'error' === $result || ! is_array( $entry ) ) {
			throw new Tool_Refusal( 'cptui_refused', sprintf( 'Custom Post Type UI did not save the taxonomy: %s Nothing was registered.', self::cptui_message( $callbacks ) ) );
		}
		if ( ! taxonomy_exists( $key ) ) {
			cptui_register_single_taxonomy( $entry );
		}
		self::refresh_rewrites();
		$undo = Undo_Store::store( [
			'op'           => 'cptui_register_taxonomy',
			'summary'      => sprintf( 'Remove the taxonomy "%s" (%s) registered through Custom Post Type UI', \Royal_MCP\MCP\Support\Change_View::clean_label( $singular ), $key ),
			'target'       => [ 'taxonomy_key' => $key ],
			'pre_op_state' => [ 'entry_hash' => self::entry_hash( $entry ) ],
		] );
		return Envelope::success(
			sprintf( 'Registered taxonomy "%s" (%s) in Custom Post Type UI for %s; it is live now.', $singular, $key, implode( ', ', $types ) ),
			[
				'dry_run'        => false,
				'taxonomy_key'   => $key,
				'slug'           => $slug,
				'registered'     => taxonomy_exists( $key ),
				'rewrite_ready'  => self::rewrite_ready( $slug ),
				'admin_url'      => admin_url( 'edit-tags.php?taxonomy=' . $key ),
				'cptui_edit_url' => admin_url( 'admin.php?page=cptui_manage_taxonomies&action=edit&cptui_taxonomy=' . $key ),
				'entry'          => self::taxonomy_row( $key, $entry, false ),
			],
			$undo ?: null
		);
	}

	// ============ Labels ============

	private static function update_labels( $kind, array $args ) {
		$key_arg = 'post_type' === $kind ? 'post_type_key' : 'taxonomy_key';
		$key     = isset( $args[ $key_arg ] ) && is_string( $args[ $key_arg ] ) ? strtolower( trim( $args[ $key_arg ] ) ) : '';
		$all     = self::entries( $kind );
		if ( '' === $key || ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
			throw new Tool_Refusal( 'post_type' === $kind ? 'unknown_post_type' : 'unknown_taxonomy', sprintf( 'Custom Post Type UI has no %s with that key (see %s).', 'post_type' === $kind ? 'post type' : 'taxonomy', 'post_type' === $kind ? 'cptui_list_post_types' : 'cptui_list_taxonomies' ) );
		}
		$changes = self::label_changes( $kind, $args );
		if ( [] === $changes ) {
			throw new Tool_Refusal( 'missing_argument', 'Pass singular_label, plural_label, labels or description.' );
		}
		$entry  = $all[ $key ];
		$before = self::label_values( $entry, $changes );
		$new    = self::apply_label_changes( $entry, $changes );
		$after  = self::label_values( $new, $changes );
		$noun   = 'post_type' === $kind ? 'post type' : 'taxonomy';
		if ( self::dry_run( $args ) ) {
			return Envelope::success(
				sprintf( '[dry-run] The labels of %s %s would change. Nothing was changed.', $noun, $key ),
				[ 'dry_run' => true, $key_arg => $key, 'changed' => $after !== $before, 'before' => self::label_values_out( $before ), 'after' => self::label_values_out( $after ) ]
			);
		}
		if ( $after === $before ) {
			return Envelope::success( sprintf( 'The %s %s already has these labels; nothing changed.', $noun, $key ), [ 'dry_run' => false, $key_arg => $key, 'changed' => false ] );
		}
		self::save_entry( $kind, $key, $new );
		$saved = self::entries( $kind )[ $key ] ?? [];
		$after = self::label_values( is_array( $saved ) ? $saved : [], $changes );
		$undo  = Undo_Store::store( [
			'op'           => 'post_type' === $kind ? 'cptui_update_post_type_labels' : 'cptui_update_taxonomy_labels',
			'summary'      => sprintf( 'Restore the labels of the %s %s', $noun, $key ),
			'target'       => [ $key_arg => $key ],
			'pre_op_state' => [ 'prior_values' => $before, 'applied_values' => $after ],
		] );
		return Envelope::success(
			sprintf( 'Updated the labels of the %s %s in Custom Post Type UI.', $noun, $key ),
			[ 'dry_run' => false, $key_arg => $key, 'changed' => true, 'before' => self::label_values_out( $before ), 'after' => self::label_values_out( $after ) ],
			$undo ?: null
		);
	}

	/** Changes keyed as stored: label (plural), singular_label, description, labels => [ key => value or null ]. */
	private static function label_changes( $kind, array $args ) {
		$changes = [];
		foreach ( [ 'singular_label' => 'singular_label', 'plural_label' => 'label' ] as $arg => $stored ) {
			if ( ! array_key_exists( $arg, $args ) ) {
				continue;
			}
			if ( ! is_string( $args[ $arg ] ) || strlen( $args[ $arg ] ) > 200 || '' === trim( sanitize_text_field( $args[ $arg ] ) ) ) {
				throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be non-empty text of at most 200 characters.', $arg ) );
			}
			$changes[ $stored ] = self::stored_label( sanitize_text_field( $args[ $arg ] ) );
		}
		if ( array_key_exists( 'description', $args ) ) {
			$changes['description'] = self::description_arg( $args );
		}
		if ( array_key_exists( 'labels', $args ) ) {
			$labels = is_object( $args['labels'] ) ? get_object_vars( $args['labels'] ) : $args['labels'];
			if ( ! is_array( $labels ) ) {
				throw new Tool_Refusal( 'invalid_argument', 'labels must be an object of label name => text.' );
			}
			$allowed = 'post_type' === $kind ? self::POST_TYPE_LABELS : self::TAXONOMY_LABELS;
			foreach ( $labels as $k => $v ) {
				if ( ! in_array( (string) $k, $allowed, true ) ) {
					throw new Tool_Refusal( 'unknown_label', sprintf( 'Unknown label "%s". Allowed: %s.', esc_html( mb_substr( (string) $k, 0, 60 ) ), implode( ', ', $allowed ) ) );
				}
				if ( ! is_string( $v ) || strlen( $v ) > 200 ) {
					throw new Tool_Refusal( 'invalid_argument', sprintf( 'Label %s must be text of at most 200 characters.', esc_html( (string) $k ) ) );
				}
				$clean = self::stored_label( sanitize_text_field( $v ) );
				$changes['labels'][ (string) $k ] = '' === $clean ? null : $clean;
			}
		}
		return $changes;
	}

	private static function label_values( array $entry, array $changes ) {
		$out = [];
		foreach ( $changes as $k => $v ) {
			if ( 'labels' === $k ) {
				foreach ( (array) $v as $lk => $unused ) {
					$cur                 = (array) ( $entry['labels'] ?? [] );
					$out['labels'][ $lk ] = isset( $cur[ $lk ] ) && '' !== (string) $cur[ $lk ] ? (string) $cur[ $lk ] : null;
				}
			} else {
				$out[ $k ] = (string) ( $entry[ $k ] ?? '' );
			}
		}
		return $out;
	}

	/** Label values for a reply: plural as plural_label, stored entities decoded. */
	private static function label_values_out( array $values ) {
		$out = [];
		foreach ( $values as $k => $v ) {
			if ( 'labels' === $k ) {
				$out['labels'] = array_map( static function ( $x ) { return null === $x ? null : self::text( $x ); }, (array) $v );
			} elseif ( 'label' === $k ) {
				$out['plural_label'] = self::text( $v );
			} elseif ( 'singular_label' === $k ) {
				$out['singular_label'] = self::text( $v );
			} else {
				$out[ $k ] = (string) $v;
			}
		}
		return $out;
	}

	private static function apply_label_changes( array $entry, array $changes ) {
		foreach ( $changes as $k => $v ) {
			if ( 'labels' === $k ) {
				$labels = isset( $entry['labels'] ) && is_array( $entry['labels'] ) ? $entry['labels'] : [];
				foreach ( (array) $v as $lk => $lv ) {
					if ( null === $lv ) {
						unset( $labels[ $lk ] );
					} else {
						$labels[ $lk ] = (string) $lv;
					}
				}
				$entry['labels'] = $labels;
			} else {
				$entry[ $k ] = (string) $v;
			}
		}
		return $entry;
	}

	/**
	 * Save one changed entry the way Custom Post Type UI saves an edit: its
	 * before / after actions, its pre-save filter, and its storage filter (add-ons
	 * may keep the settings elsewhere), falling back to its own option.
	 */
	private static function save_entry( $kind, $key, array $entry ) {
		$all         = self::entries( $kind );
		$all[ $key ] = $entry;
		if ( 'post_type' === $kind ) {
			$form = [ 'cpt_custom_post_type' => $entry, 'cpt_original' => $key, 'cpt_type_status' => 'edit' ];
			do_action( 'cptui_before_update_post_type', $form );
			$all = apply_filters( 'cptui_pre_save_post_type', $all, $key );
			if ( false === apply_filters( 'cptui_post_type_update_save', false, $all, $form ) ) {
				update_option( 'cptui_post_types', $all );
			}
			do_action( 'cptui_after_update_post_type', $form );
			$saved = self::entries( 'post_type' )[ $key ] ?? null;
			if ( is_array( $saved ) && post_type_exists( $key ) ) {
				cptui_register_single_post_type( array_merge( [ 'map_meta_cap' => true ], $saved ) );
			}
		} else {
			$form = [ 'cpt_custom_tax' => $entry, 'tax_original' => $key, 'cpt_tax_status' => 'edit', 'cpt_post_types' => (array) ( $entry['object_types'] ?? [] ) ];
			do_action( 'cptui_before_update_taxonomy', $form );
			$all = apply_filters( 'cptui_pre_save_taxonomy', $all, $key );
			if ( false === apply_filters( 'cptui_taxonomy_update_save', false, $all, $form ) ) {
				update_option( 'cptui_taxonomies', $all );
			}
			do_action( 'cptui_after_update_taxonomy', $form );
			$saved = self::entries( 'taxonomy' )[ $key ] ?? null;
			if ( is_array( $saved ) && taxonomy_exists( $key ) ) {
				cptui_register_single_taxonomy( $saved );
			}
		}
	}

	// ============ Undo ============

	public static function undo( array $snapshot ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Tool_Refusal( 'insufficient_caps', 'You do not have permission to change Custom Post Type UI settings.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Custom Post Type UI is no longer active, so this change cannot be undone.' );
		}
		$op     = (string) ( $snapshot['op'] ?? '' );
		$target = (array) ( $snapshot['target'] ?? [] );
		$pre    = (array) ( $snapshot['pre_op_state'] ?? [] );

		if ( 'cptui_register_post_type' === $op || 'cptui_register_taxonomy' === $op ) {
			$is_type = 'cptui_register_post_type' === $op;
			$kind    = $is_type ? 'post_type' : 'taxonomy';
			$key     = (string) ( $target[ $is_type ? 'post_type_key' : 'taxonomy_key' ] ?? '' );
			$entry   = self::entries( $kind )[ $key ] ?? null;
			if ( '' === $key || ! is_array( $entry ) ) {
				throw new \Exception( sprintf( 'Custom Post Type UI no longer has the %s %s, so there is nothing to undo.', $is_type ? 'post type' : 'taxonomy', esc_html( $key ) ) );
			}
			if ( self::entry_hash( $entry ) !== (string) ( $pre['entry_hash'] ?? '' ) ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: the %s %s was changed in Custom Post Type UI after it was registered. Nothing was changed.', $is_type ? 'post type' : 'taxonomy', $key ) );
			}
			$content = $is_type ? self::post_total( $key ) : self::term_count( $key );
			if ( $content > 0 ) {
				throw new Tool_Refusal( 'content_exists', sprintf( 'Cannot undo: %d %s of %s %s exist now, and removing the registration would hide them. Nothing was changed.', $content, $is_type ? 'post(s)' : 'term(s)', $is_type ? 'post type' : 'taxonomy', $key ), [ 'count' => $content ] );
			}
			self::without_form_input( static function () use ( $is_type, $key ) {
				return $is_type ? cptui_delete_post_type( [ 'name' => $key ] ) : cptui_delete_taxonomy( [ 'name' => $key ] );
			} );
			if ( isset( self::entries( $kind )[ $key ] ) ) {
				throw new \Exception( 'Custom Post Type UI did not remove the entry, so nothing was undone.' );
			}
			if ( $is_type && post_type_exists( $key ) ) {
				unregister_post_type( $key );
			} elseif ( ! $is_type && taxonomy_exists( $key ) ) {
				unregister_taxonomy( $key );
			}
			self::refresh_rewrites();
			return Envelope::success( sprintf( 'Removed the %s %s that the tracked change registered.', $is_type ? 'post type' : 'taxonomy', $key ), [ 'undone' => true, 'op' => $op, ( $is_type ? 'post_type_key' : 'taxonomy_key' ) => $key ] );
		}

		if ( 'cptui_update_post_type_labels' === $op || 'cptui_update_taxonomy_labels' === $op ) {
			$is_type = 'cptui_update_post_type_labels' === $op;
			$kind    = $is_type ? 'post_type' : 'taxonomy';
			$key     = (string) ( $target[ $is_type ? 'post_type_key' : 'taxonomy_key' ] ?? '' );
			$entry   = self::entries( $kind )[ $key ] ?? null;
			if ( '' === $key || ! is_array( $entry ) ) {
				throw new \Exception( sprintf( 'Custom Post Type UI no longer has the %s %s, so there is nothing to undo.', $is_type ? 'post type' : 'taxonomy', esc_html( $key ) ) );
			}
			$applied = self::only_label_keys( (array) ( $pre['applied_values'] ?? [] ) );
			$prior   = self::only_label_keys( (array) ( $pre['prior_values'] ?? [] ) );
			if ( self::label_values( $entry, $applied ) !== $applied ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: the labels of the %s %s changed after the tracked change. Nothing was changed.', $is_type ? 'post type' : 'taxonomy', $key ) );
			}
			self::save_entry( $kind, $key, self::apply_label_changes( $entry, $prior ) );
			return Envelope::success( sprintf( 'Restored the labels of the %s %s.', $is_type ? 'post type' : 'taxonomy', $key ), [ 'undone' => true, 'op' => $op, ( $is_type ? 'post_type_key' : 'taxonomy_key' ) => $key ] );
		}

		throw new \Exception( 'Unsupported Custom Post Type UI undo.' );
	}

	// ============ Helpers ============

	private static function only_label_keys( array $values ) {
		$out = array_intersect_key( $values, array_flip( [ 'label', 'singular_label', 'description', 'labels' ] ) );
		if ( isset( $out['labels'] ) ) {
			$out['labels'] = is_array( $out['labels'] ) ? $out['labels'] : [];
		}
		return $out;
	}

	/** Stored entries keyed by slug, through Custom Post Type UI's own getters (add-ons may supply them). */
	private static function entries( $kind ) {
		$data = 'post_type' === $kind ? cptui_get_post_type_data() : cptui_get_taxonomy_data();
		return is_array( $data ) ? $data : [];
	}

	private static function key_arg( array $args, $name, $max ) {
		$raw = isset( $args[ $name ] ) && is_string( $args[ $name ] ) ? strtolower( trim( $args[ $name ] ) ) : '';
		if ( '' === $raw ) {
			throw new Tool_Refusal( 'missing_argument', sprintf( '%s is required.', $name ) );
		}
		if ( ! preg_match( '/^[a-z0-9_-]+$/', $raw ) ) {
			throw new Tool_Refusal( 'post_type_key' === $name ? 'invalid_post_type_key' : 'invalid_taxonomy_key', sprintf( '%s may only use lowercase letters, numbers, hyphens and underscores.', $name ) );
		}
		if ( strlen( $raw ) > $max ) {
			throw new Tool_Refusal( 'post_type_key' === $name ? 'invalid_post_type_key' : 'invalid_taxonomy_key', sprintf( '%s is longer than %d characters (the WordPress limit).', $name, (int) $max ) );
		}
		return $raw;
	}

	private static function name_labels( array $args ) {
		$out = [];
		foreach ( [ 'singular_label', 'plural_label' ] as $k ) {
			$v = isset( $args[ $k ] ) && is_string( $args[ $k ] ) ? trim( sanitize_text_field( $args[ $k ] ) ) : '';
			if ( '' === $v || strlen( $v ) > 200 ) {
				throw new Tool_Refusal( 'missing_argument', sprintf( '%s is required (text of at most 200 characters).', $k ) );
			}
			$out[] = $v;
		}
		return $out;
	}

	private static function slug_arg( array $args, $key ) {
		if ( ! isset( $args['slug'] ) || '' === $args['slug'] ) {
			return $key;
		}
		if ( ! is_string( $args['slug'] ) || strlen( $args['slug'] ) > 200 || preg_match( '/[\'"]/', $args['slug'] ) ) {
			throw new Tool_Refusal( 'invalid_slug', 'slug must be address text of at most 200 characters, without quotes.' );
		}
		$slug = implode( '/', array_filter( array_map( 'sanitize_title', explode( '/', $args['slug'] ) ), 'strlen' ) );
		if ( '' === $slug ) {
			throw new Tool_Refusal( 'invalid_slug', 'slug has no usable characters.' );
		}
		return $slug;
	}

	private static function description_arg( array $args ) {
		if ( ! array_key_exists( 'description', $args ) || null === $args['description'] ) {
			return '';
		}
		if ( ! is_string( $args['description'] ) || strlen( $args['description'] ) > 2000 ) {
			throw new Tool_Refusal( 'invalid_argument', 'description must be text of at most 2000 characters.' );
		}
		return trim( wp_kses_post( (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $args['description'] ) ) );
	}

	/** A list argument whose every item must already exist (taxonomies, post types). */
	private static function existing_list( array $args, $name, callable $exists, $code, $noun ) {
		if ( ! array_key_exists( $name, $args ) ) {
			return [];
		}
		if ( ! is_array( $args[ $name ] ) ) {
			throw new Tool_Refusal( 'invalid_argument', sprintf( '%s must be a list.', $name ) );
		}
		$out = [];
		foreach ( $args[ $name ] as $v ) {
			$v = is_string( $v ) ? sanitize_key( $v ) : '';
			if ( '' === $v || ! $exists( $v ) ) {
				throw new Tool_Refusal( $code, sprintf( 'Every item of %s must be an existing %s. Nothing was registered.', $name, $noun ) );
			}
			$out[] = $v;
		}
		return array_values( array_unique( $out ) );
	}

	private static function refuse_taken_post_type( $key, array $all ) {
		if ( isset( $all[ $key ] ) ) {
			throw new Tool_Refusal( 'post_type_exists', sprintf( 'Custom Post Type UI already has a post type "%s". Edit it there instead. Nothing was registered.', $key ) );
		}
		if ( post_type_exists( $key ) ) {
			throw new Tool_Refusal( 'post_type_exists', sprintf( 'A post type "%s" is already registered on this site (by WordPress, a plugin or the theme). Nothing was registered.', $key ) );
		}
		$reserved = function_exists( 'cptui_reserved_post_types' ) ? (array) cptui_reserved_post_types() : [];
		if ( in_array( $key, array_merge( $reserved, self::wp_reserved_terms() ), true ) ) {
			throw new Tool_Refusal( 'reserved_post_type_key', sprintf( 'post_type_key "%s" is reserved by WordPress or Custom Post Type UI. Nothing was registered.', $key ) );
		}
		if ( true === self::without_form_input( static function () use ( $key, $all ) { return apply_filters( 'cptui_post_type_slug_exists', false, $key, $all ); } ) ) {
			throw new Tool_Refusal( 'post_type_exists', sprintf( 'Custom Post Type UI refuses the key "%s" as already in use. Nothing was registered.', $key ) );
		}
	}

	/**
	 * Refuses an address slug that another part of the site already answers:
	 * a page at that path, the rewrite slug of a post type or taxonomy, or a word
	 * WordPress uses for its own addresses.
	 */
	private static function refuse_slug_collision( $slug ) {
		$slug  = trim( (string) $slug, '/' );
		$first = explode( '/', $slug )[0];
		$bases = [ 'page', 'feed', 'comments', 'search', 'author', 'embed', 'attachment', 'trackback', 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login.php' ];
		if ( function_exists( 'rest_get_url_prefix' ) ) {
			$bases[] = (string) rest_get_url_prefix();
		}
		if ( in_array( $first, $bases, true ) || in_array( $slug, self::wp_reserved_terms(), true ) ) {
			throw new Tool_Refusal( 'slug_in_use', sprintf( 'The address slug "%s" is reserved by WordPress for its own addresses. Pass another slug. Nothing was registered.', $slug ) );
		}
		if ( null !== get_page_by_path( $slug ) || ( function_exists( 'cptui_check_page_slugs' ) && cptui_check_page_slugs( $slug ) ) ) {
			throw new Tool_Refusal( 'slug_in_use', sprintf( 'A page already uses the address "%s"; it would clash with it. Pass another slug. Nothing was registered.', $slug ) );
		}
		foreach ( get_post_types( [], 'objects' ) as $type ) {
			$used = is_array( $type->rewrite ?? null ) ? trim( (string) ( $type->rewrite['slug'] ?? '' ), '/' ) : '';
			if ( '' !== $used && $used === $slug ) {
				throw new Tool_Refusal( 'slug_in_use', sprintf( 'The address slug "%s" is already used by the post type "%s". Pass another slug. Nothing was registered.', $slug, $type->name ) );
			}
		}
		foreach ( get_taxonomies( [], 'objects' ) as $tax ) {
			$used = is_array( $tax->rewrite ?? null ) ? trim( (string) ( $tax->rewrite['slug'] ?? '' ), '/' ) : '';
			if ( '' !== $used && $used === $slug ) {
				throw new Tool_Refusal( 'slug_in_use', sprintf( 'The address slug "%s" is already used by the taxonomy "%s". Pass another slug. Nothing was registered.', $slug, $tax->name ) );
			}
		}
	}

	/** Words WordPress reserves for its own queries, which a post type or taxonomy key must not take. */
	private static function wp_reserved_terms() {
		global $wp;
		$vars = is_object( $wp ) && isset( $wp->public_query_vars ) && is_array( $wp->public_query_vars ) ? $wp->public_query_vars : [];
		return array_values( array_unique( array_merge( array_map( 'strval', $vars ), [
			'attachment', 'attachment_id', 'author', 'author_name', 'calendar', 'cat', 'category', 'category__and', 'category__in',
			'category__not_in', 'category_name', 'comments_per_page', 'comments_popup', 'custom', 'customize_messenger_channel',
			'customized', 'cpage', 'day', 'debug', 'embed', 'error', 'exact', 'feed', 'fields', 'hour', 'link_category', 'm', 'minute',
			'monthnum', 'more', 'name', 'nav_menu', 'nonce', 'nopaging', 'offset', 'order', 'orderby', 'p', 'page', 'page_id', 'paged',
			'pagename', 'pb', 'perm', 'post', 'post__in', 'post__not_in', 'post_format', 'post_mime_type', 'post_status', 'post_tag',
			'post_type', 'posts', 'posts_per_archive_page', 'posts_per_page', 'preview', 'robots', 's', 'search', 'second', 'sentence',
			'showposts', 'static', 'status', 'subpost', 'subpost_id', 'tag', 'tag__and', 'tag__in', 'tag__not_in', 'tag_id', 'tag_slug__and',
			'tag_slug__in', 'taxonomy', 'tb', 'term', 'terms', 'theme', 'title', 'type', 'types', 'w', 'withcomments', 'withoutcomments', 'year',
		] ) ) );
	}

	/**
	 * Run a Custom Post Type UI save or check without any form fields of the
	 * current request: some of its checks read those fields directly, and only
	 * the values passed here may decide the outcome.
	 */
	private static function without_form_input( callable $fn ) {
		$saved = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- set aside and put back unchanged
		$_POST = [];
		try {
			return $fn();
		} finally {
			$_POST = $saved;
		}
	}

	/** The callbacks on Custom Post Type UI's error message filter, keyed by priority and id. */
	private static function error_callbacks() {
		global $wp_filter;
		$out  = [];
		$hook = $wp_filter['cptui_custom_error_message'] ?? null;
		if ( is_object( $hook ) && isset( $hook->callbacks ) && is_array( $hook->callbacks ) ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( (array) $callbacks as $id => $cb ) {
					$out[ $priority . '|' . $id ] = [ $cb['function'] ?? null, (int) $priority ];
				}
			}
		}
		return $out;
	}

	/**
	 * The reason Custom Post Type UI gave for refusing a save. Only the message
	 * callbacks it added during that save are removed afterwards.
	 */
	private static function cptui_message( array $before ) {
		$msg = apply_filters( 'cptui_custom_error_message', '' );
		foreach ( array_diff_key( self::error_callbacks(), $before ) as $cb ) {
			if ( null !== $cb[0] ) {
				remove_filter( 'cptui_custom_error_message', $cb[0], $cb[1] );
			}
		}
		$msg = trim( wp_strip_all_tags( is_string( $msg ) ? $msg : '' ) );
		return '' !== $msg ? rtrim( $msg, '.' ) . '.' : 'it gave no reason.';
	}

	/** Soft rewrite refresh in this request, so the new addresses work now. */
	private static function refresh_rewrites() {
		flush_rewrite_rules( false );
		delete_transient( 'cptui_flush_rewrite_rules' );
	}

	private static function rewrite_ready( $slug ) {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) ) {
			return false;
		}
		foreach ( array_keys( $rules ) as $pattern ) {
			if ( 0 === strpos( (string) $pattern, $slug . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Custom Post Type UI's own label cleaning: no double quotes, special characters as entities. */
	private static function stored_label( $value ) {
		return trim( htmlspecialchars( str_replace( '"', '', htmlspecialchars_decode( (string) $value ) ), ENT_QUOTES ) );
	}

	private static function text( $value ) {
		return wp_specialchars_decode( (string) $value, ENT_QUOTES );
	}

	private static function labels_out( array $labels ) {
		$out = [];
		foreach ( $labels as $k => $v ) {
			if ( is_scalar( $v ) && '' !== (string) $v ) {
				$out[ (string) $k ] = self::text( $v );
			}
		}
		return $out;
	}

	private static function entry_hash( array $entry ) {
		return md5( (string) wp_json_encode( $entry ) );
	}

	private static function post_counts( $key ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counts across all statuses, including types no longer registered
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_status, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft' GROUP BY post_status", $key ) );
		$out  = [ 'publish' => 0, 'draft' => 0, 'total' => 0 ];
		foreach ( $rows as $r ) {
			$n = (int) $r->n;
			if ( isset( $out[ $r->post_status ] ) ) {
				$out[ $r->post_status ] = $n;
			}
			$out['total'] += $n;
		}
		return $out;
	}

	private static function post_total( $key ) {
		return (int) self::post_counts( $key )['total'];
	}

	private static function term_count( $key ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counts terms even when the taxonomy is not registered in this request
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $key ) );
	}

	private static function bool( $v ) {
		return function_exists( 'get_disp_boolean' ) ? (bool) get_disp_boolean( $v ) : ! in_array( (string) $v, [ '', '0', 'false' ], true );
	}

	private static function flag( array $args, $key, $default ) {
		return CachePlugins::flag( $args, $key, $default );
	}

	private static function dry_run( array $args ) {
		return array_key_exists( 'dry_run', $args ) && CachePlugins::flag( $args, 'dry_run' );
	}
}
