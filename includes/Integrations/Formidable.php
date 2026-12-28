<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Undo_Store;
use Royal_MCP\MCP\Server;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Form_Entry_Privacy;
use Royal_MCP\MCP\Support\SafeText;
use Royal_MCP\MCP\Support\Tool_Refusal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

/**
 * Formidable Forms: forms, their fields and their entries, and a form's name,
 * description and status.
 *
 * Administrators only. Personal answers are masked, and the submitter's IP
 * address, browser and user account are left out unless the site opts in with
 * the royal_mcp_form_entry_fields filter. Unfinished entries and spam are
 * only counted, never returned.
 */
class Formidable {

	const PLUGIN = 'formidable';

	const DEFAULT_LIMIT = 20;
	const MAX_LIMIT     = 100;

	/** Entry statuses as Formidable stores them in is_draft. */
	const SUBMITTED = 0;
	const SPAM      = 4;

	/** Field types that take no answer. */
	const NON_INPUT = [ 'divider', 'end_divider', 'html', 'captcha', 'break', 'submit', 'summary', 'form' ];

	/** Formidable field type => the type name the privacy rules know it by. */
	const PRIVACY_TYPES = [
		'credit_card' => 'creditcard',
		'rte'         => 'textarea',
		'image'       => 'file',
	];

	/** Field types that are personal whatever their label says. */
	const FLAGGED_TYPES = [ 'gdpr', 'user_id', 'ssa-appointment' ];

	public static function is_available() {
		return class_exists( '\FrmForm' ) && class_exists( '\FrmField' ) && class_exists( '\FrmFieldsHelper' ) && class_exists( '\FrmAppHelper' );
	}

	public static function get_tools() {
		$form_id = [ 'type' => 'integer', 'minimum' => 1, 'description' => 'ID of the Formidable form.' ];
		$masking = ' Personal answers (name, email, phone, address, consent, hidden, password, file, signature, payment, and fields whose label names personal data) come back masked, and email addresses and phone numbers inside other answers are hidden.';
		$schema  = static function ( array $properties, array $required = [] ) {
			$out = [ 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false ];
			return $required ? $out + [ 'required' => $required ] : $out;
		};
		return [
			[
				'name'        => 'formidable_list_forms',
				'description' => 'List Formidable forms: form_id, name, status, field count, number of submitted entries, shortcode and creation date, newest first. Trashed forms and templates are left out. Read-only.',
				'inputSchema' => $schema( [
					'status' => [ 'type' => 'string', 'enum' => [ 'any', 'published', 'draft' ], 'description' => 'Only published or only draft forms. Default any.' ],
					'search' => [ 'type' => 'string', 'description' => 'Only forms whose name contains this.' ],
					'limit'  => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Page size, 1-' . self::MAX_LIMIT . '. Default ' . self::DEFAULT_LIMIT . '.' ],
					'page'   => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number, from 1. Default 1.' ],
				] ),
			],
			[
				'name'        => 'formidable_get_form',
				'description' => 'Get one Formidable form: name, description, status, shortcode, and its fields in order with type, label, whether they are required, and their choices. Email addresses and phone numbers in form texts are hidden. Read-only.',
				'inputSchema' => $schema( [ 'form_id' => $form_id ], [ 'form_id' ] ),
			],
			[
				'name'        => 'formidable_count_entries',
				'description' => 'Count the entries of one Formidable form: submitted, unfinished and spam, and when the last one was submitted. No answers are returned. Read-only.',
				'inputSchema' => $schema( [ 'form_id' => $form_id ], [ 'form_id' ] ),
			],
			[
				'name'        => 'formidable_list_entries',
				'description' => 'List the submitted entries of one Formidable form, newest first: entry_id, date and fields (name, label, type, value, masked). Unfinished entries and spam are left out.' . $masking . ' Read-only.',
				'inputSchema' => $schema( [
					'form_id' => $form_id,
					'limit'   => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'Entries to return, 1-' . self::MAX_LIMIT . '. Default ' . self::DEFAULT_LIMIT . '.' ],
					'offset'  => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Entries to skip. Default 0.' ],
				], [ 'form_id' ] ),
			],
			[
				'name'        => 'formidable_get_entry',
				'description' => 'Get one submitted Formidable entry by entry ID: form, date, fields, and how many notes it has (their text is not returned).' . $masking . ' Read-only.',
				'inputSchema' => $schema( [ 'entry_id' => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Entry ID.' ] ], [ 'entry_id' ] ),
			],
			[
				'name'        => 'formidable_update_form_details',
				'description' => 'Change the name, description or status (published or draft) of a Formidable form. Only the values given change; fields, notifications and other settings are not touched. dry_run true shows the change without saving. Returns an undo token.',
				'inputSchema' => $schema( [
					'form_id'     => $form_id,
					'name'        => [ 'type' => 'string', 'maxLength' => 255, 'description' => 'New form name.' ],
					'description' => [ 'type' => 'string', 'description' => 'New form description, shown above the form when the form displays it. HTML as in post content. Empty removes it.' ],
					'status'      => [ 'type' => 'string', 'enum' => [ 'published', 'draft' ], 'description' => 'A draft form is not shown to visitors, also where it is already embedded.' ],
					'dry_run'     => [ 'type' => 'boolean', 'description' => 'Preview the change without saving it. Default false.' ],
				], [ 'form_id' ] ),
			],
		];
	}

	public static function execute_tool( $name, $args ) {
		self::check_access();
		$args = is_array( $args ) ? $args : [];
		switch ( $name ) {
			case 'formidable_list_forms':
				self::only_args( $args, [ 'status', 'search', 'limit', 'page' ] );
				return self::list_forms( $args );
			case 'formidable_get_form':
				self::only_args( $args, [ 'form_id' ] );
				return self::get_form( self::form( $args ) );
			case 'formidable_count_entries':
				self::only_args( $args, [ 'form_id' ] );
				return self::count_entries( self::form( $args ) );
			case 'formidable_list_entries':
				self::only_args( $args, [ 'form_id', 'limit', 'offset' ] );
				return self::list_entries( $args );
			case 'formidable_get_entry':
				self::only_args( $args, [ 'entry_id' ] );
				return self::get_entry( $args );
			case 'formidable_update_form_details':
				self::only_args( $args, [ 'form_id', 'name', 'description', 'status', 'dry_run' ] );
				return self::update_details( $args );
			default:
				throw new Tool_Refusal( 'unknown_tool', 'Unknown Formidable tool: ' . sanitize_key( (string) $name ) );
		}
	}

	// ------------------------------------------------------------------
	// Access and arguments
	// ------------------------------------------------------------------

	public static function check_access() {
		if ( ! current_user_can( 'manage_options' ) || ( is_multisite() && ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) ) {
			throw new Tool_Refusal( 'forbidden', 'Formidable tools need an administrator.' );
		}
		if ( ! self::is_available() ) {
			throw new Tool_Refusal( 'not_available', 'Formidable Forms is not active on this site.' );
		}
	}

	public static function only_args( array $args, array $allowed ) {
		$unknown = array_diff( array_keys( $args ), $allowed, [ 'idempotency_key' ] );
		if ( $unknown ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( 'Unknown argument: %s. This tool takes: %s.', sanitize_key( (string) reset( $unknown ) ), implode( ', ', $allowed ) ) );
		}
	}

	private static function int_arg( array $args, $key, $default, $min, $max ) {
		if ( ! isset( $args[ $key ] ) || '' === $args[ $key ] ) {
			return $default;
		}
		$value = 0 === $args[ $key ] || '0' === $args[ $key ] ? 0 : Form_Entry_Privacy::positive_int( $args[ $key ] );
		if ( ( 0 === $value && ! in_array( $args[ $key ], [ 0, '0' ], true ) ) || $value < $min || $value > $max ) {
			throw new Tool_Refusal( 'invalid_args', sprintf( '%s must be a whole number from %d to %d.', $key, $min, $max ) );
		}
		return $value;
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'frm_' . $name;
	}

	/** The form a call names, as its stored row. Repeater sections are stored as child forms and are not forms of their own here. */
	public static function form( array $args, $key = 'form_id' ) {
		$id  = Form_Entry_Privacy::positive_int( $args[ $key ] ?? null );
		$row = $id ? self::form_row( $id ) : null;
		if ( ! $row || $row['is_template'] || $row['parent_form_id'] ) {
			throw new Tool_Refusal( $id ? 'not_found' : 'invalid_args', $id ? sprintf( 'Formidable form %d was not found.', $id ) : $key . ' must be a form ID.' );
		}
		if ( 'trash' === $row['status'] ) {
			throw new Tool_Refusal( 'in_trash', sprintf( 'Formidable form %d is in the trash.', $id ) );
		}
		return $row;
	}

	/** A form's stored values, read from the table so no cached copy is used. */
	public static function form_row( $id ) {
		global $wpdb;
		$table = self::table( 'forms' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is the site prefix plus a constant.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, description, status, is_template, parent_form_id, created_at FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );
		return is_array( $row ) ? self::shape_form( $row ) : null;
	}

	private static function shape_form( array $row ) {
		return [
			'id'             => (int) $row['id'],
			// Formidable removes slashes when it reads a form.
			'name'           => wp_unslash( (string) $row['name'] ),
			'description'    => wp_unslash( (string) $row['description'] ),
			// Older forms have no status and count as published.
			'status'         => '' === (string) $row['status'] ? 'published' : (string) $row['status'],
			'is_template'    => (int) $row['is_template'],
			'parent_form_id' => (int) $row['parent_form_id'],
			'created_at'     => (string) $row['created_at'],
		];
	}

	// ------------------------------------------------------------------
	// Forms
	// ------------------------------------------------------------------

	private static function list_forms( array $args ) {
		global $wpdb;
		$status = $args['status'] ?? 'any';
		if ( ! in_array( $status, [ 'any', '', 'published', 'draft' ], true ) ) {
			throw new Tool_Refusal( 'invalid_args', 'status must be any, published or draft.' );
		}
		$limit  = self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT );
		$page   = self::int_arg( $args, 'page', 1, 1, 1000000 );
		if ( isset( $args['search'] ) && ! is_string( $args['search'] ) ) {
			throw new Tool_Refusal( 'invalid_args', 'search must be text.' );
		}
		$search = SafeText::field( (string) ( $args['search'] ?? '' ) );
		$where  = "COALESCE( is_template, 0 ) = 0 AND COALESCE( parent_form_id, 0 ) = 0 AND COALESCE( status, '' ) IN ( %s, %s, %s )";
		$params = 'draft' === $status ? [ 'draft', 'draft', 'draft' ] : [ '', 'published', 'published' === $status ? 'published' : 'draft' ];
		if ( '' !== $search ) {
			$where   .= ' AND name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$forms   = self::table( 'forms' );
		$fields  = self::table( 'fields' );
		$entries = self::table( 'items' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are the site prefix plus constants, $where holds placeholders only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$forms} WHERE {$where}", $params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, name, description, status, is_template, parent_form_id, created_at FROM {$forms} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, [ $limit, ( $page - 1 ) * $limit ] ) ), ARRAY_A );
		$ids   = array_map( 'intval', array_column( (array) $rows, 'id' ) );
		$marks = implode( ',', array_fill( 0, max( 1, count( $ids ) ), '%d' ) );
		$types = implode( ',', array_fill( 0, count( self::NON_INPUT ), '%s' ) );
		$count = static function ( $sql, array $values ) use ( $wpdb ) {
			return array_map( 'intval', array_column( (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ), 'n', 'form_id' ) );
		};
		$field_counts = $ids ? $count( "SELECT form_id, COUNT(*) AS n FROM {$fields} WHERE form_id IN ({$marks}) AND type NOT IN ({$types}) GROUP BY form_id", array_merge( $ids, self::NON_INPUT ) ) : [];
		$entry_counts = $ids ? $count( "SELECT form_id, COUNT(*) AS n FROM {$entries} WHERE form_id IN ({$marks}) AND is_draft = %d AND COALESCE( parent_item_id, 0 ) = 0 GROUP BY form_id", array_merge( $ids, [ self::SUBMITTED ] ) ) : [];
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		$out = [];
		foreach ( (array) $rows as $row ) {
			$out[] = self::summary( self::shape_form( $row ) ) + [ 'field_count' => $field_counts[ $row['id'] ] ?? 0, 'entries' => $entry_counts[ $row['id'] ] ?? 0 ];
		}
		return [ 'forms' => $out, 'page' => $page, 'limit' => $limit, 'total' => $total, 'total_pages' => (int) max( 1, ceil( $total / $limit ) ) ];
	}

	/** A form's own values as returned. */
	public static function summary( array $form ) {
		return [
			'form_id'        => $form['id'],
			'name'           => Form_Entry_Privacy::form_text( $form['name'] ),
			'status'         => $form['status'],
			'shortcode'      => '[formidable id=' . $form['id'] . ']',
			'created_at_iso' => Form_Entry_Privacy::iso( $form['created_at'] ),
		];
	}

	private static function get_form( array $form ) {
		$fields = [];
		foreach ( (array) \FrmField::get_all_for_form( $form['id'], '', 'include' ) as $field ) {
			$options = is_array( $field->options ?? null ) ? $field->options : [];
			$choices = [];
			foreach ( array_slice( $options, 0, 200 ) as $option ) {
				$label = is_array( $option ) ? ( $option['label'] ?? '' ) : $option;
				if ( is_scalar( $label ) && '' !== (string) $label ) {
					$choices[] = Form_Entry_Privacy::form_text( (string) $label );
				}
			}
			$row = [
				'field_id'    => (int) $field->id,
				'type'        => (string) $field->type,
				'label'       => Form_Entry_Privacy::form_text( (string) $field->name ),
				'description' => Form_Entry_Privacy::form_text( (string) $field->description ),
				'required'    => ! empty( $field->required ),
			];
			if ( $choices ) {
				$row['choices'] = $choices;
				if ( count( $options ) > 200 ) {
					$row['choices_total'] = count( $options );
				}
			}
			$fields[] = $row;
		}
		return self::summary( $form ) + [ 'description' => Form_Entry_Privacy::form_text( $form['description'] ), 'fields' => $fields ];
	}

	// ------------------------------------------------------------------
	// Entries
	// ------------------------------------------------------------------

	private static function count_entries( array $form ) {
		global $wpdb;
		$table = self::table( 'items' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is the site prefix plus a constant.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT COALESCE( is_draft, 0 ) AS state, COUNT(*) AS n, MAX( created_at ) AS last FROM {$table} WHERE form_id = %d AND COALESCE( parent_item_id, 0 ) = 0 GROUP BY COALESCE( is_draft, 0 )", $form['id'] ), ARRAY_A );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		$out  = [ 'submitted' => 0, 'unfinished' => 0, 'spam' => 0 ];
		$last = null;
		foreach ( (array) $rows as $row ) {
			$state = (int) $row['state'];
			$out[ self::SUBMITTED === $state ? 'submitted' : ( self::SPAM === $state ? 'spam' : 'unfinished' ) ] += (int) $row['n'];
			if ( self::SUBMITTED === $state ) {
				$last = $row['last'];
			}
		}
		return [ 'form_id' => $form['id'], 'name' => Form_Entry_Privacy::form_text( $form['name'] ) ] + $out + [ 'last_submitted_at_iso' => Form_Entry_Privacy::iso( $last ) ];
	}

	private static function list_entries( array $args ) {
		global $wpdb;
		$form   = self::form( $args );
		$limit  = self::int_arg( $args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT );
		$offset = self::int_arg( $args, 'offset', 0, 0, 1000000000 );
		$table  = self::table( 'items' );
		$where  = 'form_id = %d AND COALESCE( is_draft, 0 ) = %d AND COALESCE( parent_item_id, 0 ) = 0';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is the site prefix plus a constant, $where holds placeholders only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $form['id'], self::SUBMITTED ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $form['id'], self::SUBMITTED, $limit, $offset ), ARRAY_A );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		return [
			'form_id' => $form['id'],
			'name'    => Form_Entry_Privacy::form_text( $form['name'] ),
			'limit'   => $limit,
			'offset'  => $offset,
			'count'   => count( (array) $rows ),
			'total'   => $total,
			'entries' => self::format_entries( (array) $rows, Form_Entry_Privacy::reveal_list( self::PLUGIN, $form['id'], 'list' ) ),
		];
	}

	private static function get_entry( array $args ) {
		global $wpdb;
		$id = Form_Entry_Privacy::positive_int( $args['entry_id'] ?? null );
		if ( ! $id ) {
			throw new Tool_Refusal( 'invalid_args', 'entry_id must be an entry ID.' );
		}
		$table = self::table( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is the site prefix plus a constant.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row || (int) $row['parent_item_id'] ) {
			throw new Tool_Refusal( 'not_found', sprintf( 'Formidable entry %d was not found.', $id ) );
		}
		if ( self::SUBMITTED !== (int) $row['is_draft'] ) {
			throw new Tool_Refusal( 'not_submitted', sprintf( 'Entry %d is unfinished or marked as spam, so its answers are not returned.', $id ) );
		}
		$form = self::form_row( (int) $row['form_id'] );
		return [ 'form_id' => (int) $row['form_id'], 'form_name' => $form ? Form_Entry_Privacy::form_text( $form['name'] ) : null ]
			+ self::format_entries( [ $row ], Form_Entry_Privacy::reveal_list( self::PLUGIN, (int) $row['form_id'], 'single' ) )[0];
	}

	/** Entry rows as returned, with their answers in form order. */
	private static function format_entries( array $rows, array $reveal ) {
		global $wpdb;
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );
		if ( ! $ids ) {
			return [];
		}
		$metas  = self::table( 'item_metas' );
		$fields = self::table( 'fields' );
		$marks  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are the site prefix plus constants.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT m.item_id, m.field_id, m.meta_value, f.id AS known, f.field_key, f.name, f.type, f.description, f.default_value, f.field_options FROM {$metas} m LEFT JOIN {$fields} f ON f.id = m.field_id WHERE m.item_id IN ({$marks}) ORDER BY f.field_order, m.id", $ids ), ARRAY_A );
		// phpcs:enable
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.
		$answers = [];
		$notes   = [];
		$other   = [];
		foreach ( (array) $found as $meta ) {
			$entry = (int) $meta['item_id'];
			if ( ! (int) $meta['field_id'] ) {
				$notes[ $entry ] = ( $notes[ $entry ] ?? 0 ) + 1;
			} elseif ( ! $meta['known'] || in_array( $meta['type'], self::NON_INPUT, true ) ) {
				// An answer to a deleted field, or a repeater's list of its own rows.
				$other[ $entry ] = ( $other[ $entry ] ?? 0 ) + 1;
			} else {
				$answers[ $entry ][] = self::answer( $meta, $reveal );
			}
		}
		$out = [];
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$entry = [
				'entry_id'           => $id,
				'submitted_at_iso'   => Form_Entry_Privacy::iso( $row['created_at'] ),
				'user_id'            => (int) $row['user_id'] > 0 ? Form_Entry_Privacy::user_id( $row['user_id'], $reveal ) : null,
				'fields'             => $answers[ $id ] ?? [],
				'values_not_in_form' => $other[ $id ] ?? 0,
				'note_count'         => $notes[ $id ] ?? 0,
			];
			if ( (int) $row['post_id'] > 0 ) {
				$entry['post_id'] = (int) $row['post_id'];
			}
			$info  = (string) $row['description'];
			$info  = is_serialized( $info ) ? @unserialize( $info, [ 'allowed_classes' => false ] ) : json_decode( $info, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Formidable's own storage format; objects are not allowed.
			$shown = Form_Entry_Privacy::submitter( array_filter( [
				'ip'      => sanitize_text_field( (string) $row['ip'] ),
				'browser' => is_array( $info ) && is_scalar( $info['browser'] ?? null ) ? sanitize_text_field( (string) $info['browser'] ) : '',
			] ), $reveal );
			if ( $shown ) {
				$entry['submitter'] = $shown;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/** One answer as returned: masked by the shared privacy rules unless the site lets it through. */
	private static function answer( array $meta, array $reveal ) {
		$type  = (string) $meta['type'];
		$value = $meta['meta_value'];
		\FrmFieldsHelper::prepare_field_value( $value, $type );
		$value = wp_unslash( $value );
		// A site may name either Formidable's field type or the shared type name in its opt-in list.
		$as    = Form_Entry_Privacy::reveals_field( $reveal, '', $type ) ? $type : ( self::PRIVACY_TYPES[ $type ] ?? $type );
		$setup = $meta['field_options'];
		\FrmAppHelper::unserialize_or_decode( $setup );
		$hint  = is_array( $setup ) && is_string( $setup['placeholder'] ?? null ) ? $setup['placeholder'] : '';
		$texts = [ (string) $meta['description'], $hint, (string) $meta['default_value'] ];
		// A text field that says nowhere what it asks for may hold anything.
		$unnamed = 'text' === $type && '' === trim( $meta['name'] . implode( '', $texts ) );
		$field   = Form_Entry_Privacy::field( (string) $meta['field_key'], Form_Entry_Privacy::form_text( (string) $meta['name'] ), $as, $value, $reveal, $unnamed || in_array( $type, self::FLAGGED_TYPES, true ), $texts );
		$field['type']     = $type;
		$field['field_id'] = (int) $meta['field_id'];
		return $field;
	}

	// ------------------------------------------------------------------
	// Name, description and status
	// ------------------------------------------------------------------

	private static function update_details( array $args ) {
		$form = self::form( $args );
		$set  = [];
		foreach ( [ 'name', 'description', 'status' ] as $key ) {
			if ( ! isset( $args[ $key ] ) ) {
				continue;
			}
			if ( ! is_string( $args[ $key ] ) ) {
				throw new Tool_Refusal( 'invalid_args', $key . ' must be text.' );
			}
			$set[ $key ] = $args[ $key ];
		}
		if ( isset( $set['name'] ) ) {
			$set['name'] = SafeText::field( $set['name'] );
			if ( '' === $set['name'] || ( function_exists( 'mb_strlen' ) ? mb_strlen( $set['name'], 'UTF-8' ) : strlen( $set['name'] ) ) > 255 ) {
				throw new Tool_Refusal( 'invalid_args', 'name must have 1 to 255 characters.' );
			}
		}
		if ( isset( $set['description'] ) ) {
			$set['description'] = trim( SafeText::plain_or_html( $set['description'] ) );
		}
		if ( isset( $set['status'] ) && ! in_array( $set['status'], [ 'published', 'draft' ], true ) ) {
			throw new Tool_Refusal( 'invalid_args', 'status must be published or draft.' );
		}
		if ( ! $set ) {
			throw new Tool_Refusal( 'invalid_args', 'Give name, description or status.' );
		}
		$changes = array_diff_assoc( $set, $form );
		$current = array_intersect_key( $form, $changes );
		if ( Server::wants_dry_run( $args ) ) {
			return [ 'dry_run' => true, 'form_id' => $form['id'], 'would_change' => (bool) $changes, 'current' => Form_Entry_Privacy::form_text( $current ), 'proposed' => $changes ];
		}
		if ( ! $changes ) {
			return Envelope::success( 'Nothing changed: the form already has these values.', [ 'form_id' => $form['id'], 'changed' => [] ] );
		}
		$children = isset( $changes['status'] ) ? self::child_statuses( $form['id'] ) : [];
		self::write( $form['id'], $changes );
		$after = self::form_row( $form['id'] );
		$prior = array_diff_assoc( array_intersect_key( $form, [ 'name' => 1, 'description' => 1, 'status' => 1 ] ), $after );
		$undo  = null;
		if ( $prior ) {
			$undo = Undo_Store::store( [
				'op'           => 'formidable_update_form_details',
				'summary'      => sprintf( 'Restore the %s of Formidable form %d.', implode( ', ', array_keys( $prior ) ), $form['id'] ),
				'target'       => [ 'formidable_form_id' => $form['id'] ],
				'pre_op_state' => [ 'prior_values' => $prior, 'applied_values' => array_intersect_key( $after, $prior ) ] + ( $children ? [ 'child_statuses' => $children ] : [] ),
			] );
		}
		$struct = self::summary( $after ) + [ 'description' => Form_Entry_Privacy::form_text( $after['description'] ), 'changed' => array_keys( $prior ) ];
		$off    = array_keys( array_diff_assoc( $changes, $after ) );
		if ( $off ) {
			$struct['saved_differently'] = $off;
		}
		return Envelope::success( $prior ? sprintf( 'Updated Formidable form %d: %s.', $form['id'], implode( ', ', array_keys( $prior ) ) ) : sprintf( 'Formidable form %d was not changed: the new values were not kept.', $form['id'] ), $struct, $undo );
	}

	/** Stored status of each repeater form that belongs to a form, by ID. */
	private static function child_statuses( $id ) {
		global $wpdb;
		$table = self::table( 'forms' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is the site prefix plus a constant.
		return array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE parent_form_id = %d", $id ), ARRAY_A ), 'status', 'id' );
	}

	/** Save name, description or status the way Formidable does. */
	public static function write( $id, array $set ) {
		$text = array_intersect_key( $set, [ 'name' => 1, 'description' => 1 ] );
		$ok   = true;
		if ( $text ) {
			// Formidable removes one level of slashes when it reads a form.
			$ok = \FrmForm::update( $id, str_replace( '\\', '\\\\', $text ) );
		}
		if ( false !== $ok && isset( $set['status'] ) ) {
			$ok = \FrmForm::set_status( $id, $set['status'] );
		}
		if ( false === $ok ) {
			throw new Tool_Refusal( 'not_saved', sprintf( 'Formidable did not save form %d. Read it again before trying once more.', $id ) );
		}
	}

	/** Undo of formidable_update_form_details. */
	public static function undo( array $snapshot, $force = false ) {
		self::check_access();
		$id  = (int) ( $snapshot['target']['formidable_form_id'] ?? 0 );
		$row = $id > 0 ? self::form_row( $id ) : null;
		if ( ! $row || 'trash' === $row['status'] ) {
			throw new Tool_Refusal( 'already_removed', sprintf( 'Formidable form %d no longer exists or is in the trash.', $id ) );
		}
		$pre   = (array) ( $snapshot['pre_op_state'] ?? [] );
		$prior = array_intersect_key( (array) ( $pre['prior_values'] ?? [] ), [ 'name' => 1, 'description' => 1, 'status' => 1 ] );
		foreach ( $force ? [] : (array) ( $pre['applied_values'] ?? [] ) as $field => $value ) {
			if ( isset( $row[ $field ] ) && $row[ $field ] !== $value ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'Cannot undo: the %s of Formidable form %d changed again after this change. The undo token stays valid: undo again with force: true to restore the earlier values anyway.', $field, $id ) );
			}
		}
		self::write( $id, $prior );
		global $wpdb;
		$text = array_diff_assoc( array_intersect_key( $prior, [ 'name' => 1, 'description' => 1 ] ), self::form_row( $id ) );
		if ( $text ) {
			// Formidable tidies a text it saves; the earlier one goes back as it was.
			$wpdb->update( self::table( 'forms' ), str_replace( '\\', '\\\\', $text ), [ 'id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		foreach ( isset( $prior['status'] ) ? (array) ( $pre['child_statuses'] ?? [] ) : [] as $child => $status ) {
			$wpdb->update( self::table( 'forms' ), [ 'status' => $status ], [ 'id' => (int) $child, 'parent_form_id' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		\FrmForm::clear_form_cache();
		$left = array_keys( array_diff_assoc( $prior, self::form_row( $id ) ) );
		return Envelope::success( $left ? sprintf( 'Restored Formidable form %d, except: %s.', $id, implode( ', ', $left ) ) : sprintf( 'Restored Formidable form %d.', $id ), [ 'undone' => true, 'op' => 'formidable_update_form_details', 'target' => [ 'formidable_form_id' => $id ], 'restored' => array_keys( $prior ) ] + ( $left ? [ 'not_restored' => $left ] : [] ) );
	}
}
