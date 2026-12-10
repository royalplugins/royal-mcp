<?php
namespace Royal_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Advanced Custom Fields MCP Integration
 *
 * Registers MCP tools for ACF (free + Pro). Only loaded when ACF is active.
 *
 * Why a dedicated integration when wp_get_post_meta / wp_update_post_meta already
 * "work" with ACF: WP's meta API returns the raw stored value, which for ACF means
 * serialized arrays (repeater rows), raw post IDs (relationship), raw attachment
 * IDs (image), etc. ACF's get_field()/update_field() respect each field's Return
 * Format setting and hydrate values per field type — what a human editor sees in
 * the ACF UI. LLMs interacting with ACF want the formatted view.
 *
 * Tools:
 *  - acf_get_field         — read one field, ACF-formatted
 *  - acf_get_fields        — read every ACF field on a post (discovery + read bundle)
 *  - acf_update_field      — write one field
 *  - acf_get_field_groups  — enumerate field groups, optionally by post type
 */
class ACF {

	/**
	 * Check if ACF is available.
	 */
	public static function is_available() {
		return function_exists( 'get_field' ) && function_exists( 'acf_get_field_groups' );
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
				'name'        => 'acf_get_field',
				'description' => 'Get a single ACF (Advanced Custom Fields) field value from a post, formatted per the field\'s Return Format setting (image arrays, post objects, parsed repeater rows, etc.). Use this instead of wp_get_post_meta when ACF is active — wp_get_post_meta returns the raw serialized value, this returns the hydrated value the ACF UI would show.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'field_name' => [ 'type' => 'string', 'description' => 'ACF field name or field key (e.g. "subtitle" or "field_abc123")' ],
						'post_id'    => [ 'type' => 'integer', 'description' => 'Post or page ID' ],
					],
					'required'   => [ 'field_name', 'post_id' ],
				],
			],
			[
				'name'        => 'acf_get_fields',
				'description' => 'Get every ACF field defined for a post in one call, with each field\'s name, label, type, and formatted value. The most efficient way for an AI agent to discover what ACF fields exist on a post and read them all without round-trips.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer', 'description' => 'Post or page ID' ],
					],
					'required'   => [ 'post_id' ],
				],
			],
			[
				'name'        => 'acf_update_field',
				'description' => 'Update an ACF field value on a post. Accepts the field name (or field key) and a value matching the field type — scalar for text/number/select-single, array for repeater rows / flexible content / select-multi, post ID for post_object/relationship, attachment ID for image/file. ACF stores it correctly per field type. Updates the modified date of the post.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'field_name' => [ 'type' => 'string', 'description' => 'ACF field name or field key' ],
						'post_id'    => [ 'type' => 'integer', 'description' => 'Post or page ID' ],
						'value'      => [ 'type' => ['string', 'integer', 'number', 'boolean', 'array', 'object', 'null'], 'description' => 'New value. Type depends on the field type — see ACF documentation.' ],
					],
					'required'   => [ 'field_name', 'post_id', 'value' ],
				],
			],
			[
				'name'        => 'acf_get_field_groups',
				'description' => 'Enumerate ACF field groups on this site with the fields they contain. Optionally filter by post type to discover which field groups apply to a given content type. Use this to discover what custom fields are available before reading or writing them.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'post_type' => [ 'type' => 'string', 'description' => 'Optional post type slug (e.g. "post", "page", "product") — returns only field groups attached to that post type. Omit to return all field groups.' ],
					],
				],
			],
		];
	}

	/**
	 * Execute an ACF MCP tool.
	 */
	public static function execute_tool( $name, $args ) {
		// umbrella cap check fires BEFORE the active-check. Without
		// this a Subscriber-tier OAuth Bearer would receive "Advanced Custom
		// Fields is not active" and learn whether the integration is present.
		// edit_posts is the least-restrictive cap among the per-case checks
		// below; per-handler read_post / edit_post / edit_posts still enforce
		// object-level access for callers who pass the umbrella.
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'You do not have permission to use ACF tools.' );
		}

		if ( ! self::is_available() ) {
			throw new \Exception( 'Advanced Custom Fields is not active' );
		}

		switch ( $name ) {
			case 'acf_get_field':
				$field_name = sanitize_text_field( $args['field_name'] ?? '' );
				$post_id    = intval( $args['post_id'] ?? 0 );
				if ( '' === $field_name || $post_id <= 0 ) {
					throw new \Exception( 'field_name and post_id are required' );
				}
				if ( ! get_post( $post_id ) ) {
					throw new \Exception( 'Post not found for ID ' . esc_html( (string) $post_id ) );
				}
				// ACF field values live in post meta; gate behind the
				// parent post's read cap (private posts' ACF data is not public).
				if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) ) {
					throw new \Exception( 'You do not have permission to read ACF fields on this post.' );
				}
				$field_object = get_field_object( $field_name, $post_id, true, true );
				if ( ! $field_object ) {
					return [
						'post_id'    => $post_id,
						'field_name' => $field_name,
						'value'      => null,
						'exists'     => false,
						'message'    => 'No ACF field with that name/key is registered for this post.',
					];
				}
				return [
					'post_id'    => $post_id,
					'field_name' => $field_object['name'] ?? $field_name,
					'field_key'  => $field_object['key'] ?? '',
					'label'      => $field_object['label'] ?? '',
					'type'       => $field_object['type'] ?? '',
					'value'      => self::redact_field( $field_object, self::flatten_value( $field_object['value'] ?? null ) ),
					'exists'     => true,
				];

			case 'acf_get_fields':
				$post_id = intval( $args['post_id'] ?? 0 );
				if ( $post_id <= 0 ) {
					throw new \Exception( 'post_id is required' );
				}
				if ( ! get_post( $post_id ) ) {
					throw new \Exception( 'Post not found for ID ' . esc_html( (string) $post_id ) );
				}
				if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read_content( $post_id ) ) {
					throw new \Exception( 'You do not have permission to read ACF fields on this post.' );
				}
				$objects = get_field_objects( $post_id, true, true );
				if ( ! $objects ) {
					return [
						'post_id' => $post_id,
						'fields'  => [],
						'message' => 'No ACF fields are attached to this post.',
					];
				}
				$fields = [];
				foreach ( $objects as $field_name => $object ) {
					$fields[] = [
						'name'  => $field_name,
						'key'   => $object['key'] ?? '',
						'label' => $object['label'] ?? '',
						'type'  => $object['type'] ?? '',
						'value' => self::redact_field( $object, self::flatten_value( $object['value'] ?? null ) ),
					];
				}
				return [
					'post_id' => $post_id,
					'fields'  => $fields,
				];

			case 'acf_update_field':
				$field_name = sanitize_text_field( $args['field_name'] ?? '' );
				$post_id    = intval( $args['post_id'] ?? 0 );
				if ( '' === $field_name || $post_id <= 0 ) {
					throw new \Exception( 'field_name and post_id are required' );
				}
				if ( ! get_post( $post_id ) ) {
					throw new \Exception( 'Post not found for ID ' . esc_html( (string) $post_id ) );
				}
				// writing ACF fields modifies the post; require the
				// parent post's edit cap.
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					throw new \Exception( 'You do not have permission to edit ACF fields on this post.' );
				}
				if ( ! array_key_exists( 'value', $args ) ) {
					throw new \Exception( 'value is required (pass null to clear the field)' );
				}
				// Only fields ACF knows: an unknown name would make update_field()
				// write raw post meta under that name.
				// Resolved the way update_field() resolves it (field name, key, or sub-field path).
				$acf_field = function_exists( 'acf_maybe_get_field' ) ? acf_maybe_get_field( $field_name, $post_id, false ) : false;
				if ( ! $acf_field ) {
					throw new \Exception( 'Unknown ACF field "' . esc_html( $field_name ) . '". Use acf_get_fields to list the fields on this post.' );
				}
				$meta_key = ! empty( $acf_field['name'] ) ? (string) $acf_field['name'] : $field_name;
				$path_key = 0 === strpos( $field_name, 'field_' ) ? $meta_key : $field_name;
				if ( ( is_protected_meta( $meta_key, 'post' ) || is_protected_meta( $path_key, 'post' ) )
					&& ! current_user_can( 'edit_post_meta', $post_id, $meta_key ) ) {
					throw new \Exception( 'You do not have permission to write that field.' );
				}
				if ( \Royal_MCP\MCP\Support\Protected_Meta::acf_reference_conflict( $post_id, $meta_key ) ) {
					throw new \Exception( 'This field name collides with a protected key that holds other data on this post, so nothing was written.' );
				}
				// Users who may not save unfiltered HTML get the filtering their own edits get
				// (ACF's own setting decides, as it does in the editor).
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook owned by Advanced Custom Fields
				$acf_unfiltered = (bool) apply_filters( 'acf/allow_unfiltered_html', current_user_can( 'unfiltered_html' ) );
				$acf_value      = $acf_unfiltered ? $args['value'] : self::filter_html_deep( $args['value'] );
				// A URL or link field only takes addresses with a protocol WordPress allows (no javascript: or data:).
				if ( in_array( (string) ( $acf_field['type'] ?? '' ), [ 'url', 'link' ], true ) ) {
					$acf_addr = is_array( $acf_value ) ? ( $acf_value['url'] ?? '' ) : $acf_value;
					if ( is_string( $acf_addr ) && '' !== trim( $acf_addr ) ) {
						// Browsers drop whitespace and control characters inside a scheme, so they are ignored here too.
						$acf_bare   = (string) preg_replace( '/[\x00-\x20\x7f]+/', '', $acf_addr );
						$acf_scheme = 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $acf_bare, $acf_m ) ? strtolower( $acf_m[1] ) : '';
						if ( '' !== $acf_scheme && ! in_array( $acf_scheme, wp_allowed_protocols(), true ) ) {
							throw new \Royal_MCP\MCP\Support\Tool_Refusal( 'invalid_url', sprintf( 'The %s field only takes web addresses; "%s:" links are not allowed. Nothing was changed.', esc_html( (string) ( $acf_field['type'] ?? 'url' ) ), esc_html( $acf_scheme ) ) );
						}
					}
				}
				$meta_before = self::post_meta_fingerprint( $post_id );
				// ACF names the rows it writes from field names and paths, and related fields write to
				// other posts, users, terms and attachments, so each write is checked as it goes.
				$refused_refs = [];
				$write_guard  = static function ( $check, $object_id, $key, $value ) use ( &$refused_refs ) {
					if ( \Royal_MCP\MCP\Support\Protected_Meta::acf_write_refused( (int) $object_id, $key, $value ) ) {
						$refused_refs[] = (string) $key;
						return false;
					}
					return $check;
				};
				$delete_guard = static function ( $check, $object_id, $key ) use ( &$refused_refs ) {
					if ( \Royal_MCP\MCP\Support\Protected_Meta::acf_write_refused( (int) $object_id, $key, null, true ) ) {
						$refused_refs[] = (string) $key;
						return false;
					}
					return $check;
				};
				$user_guard   = static function ( $check, $object_id, $key ) use ( &$refused_refs ) {
					if ( ! current_user_can( 'edit_user', (int) $object_id ) ) {
						$refused_refs[] = (string) $key;
						return false;
					}
					return $check;
				};
				$post_guard   = static function ( $data, $postarr ) use ( $post_id ) {
					$other = (int) ( $postarr['ID'] ?? 0 );
					if ( $other > 0 && $other !== (int) $post_id && ! current_user_can( 'edit_post', $other ) ) {
						throw new \Exception( 'This field would change another item you cannot edit, so it was refused. Other parts of its value may have been saved.' );
					}
					return $data;
				};
				$term_guard   = static function ( $value ) {
					foreach ( array_filter( array_map( 'intval', (array) $value ) ) as $term_id ) {
						if ( ! current_user_can( 'assign_term', $term_id ) ) {
							throw new \Exception( 'You do not have permission to assign one of these terms, so it was refused. Other parts of the value may have been saved.' );
						}
					}
					return $value;
				};
				add_filter( 'update_post_metadata', $write_guard, PHP_INT_MAX, 4 );
				add_filter( 'add_post_metadata', $write_guard, PHP_INT_MAX, 4 );
				add_filter( 'delete_post_metadata', $delete_guard, PHP_INT_MAX, 3 );
				add_filter( 'update_user_metadata', $user_guard, PHP_INT_MAX, 3 );
				add_filter( 'add_user_metadata', $user_guard, PHP_INT_MAX, 3 );
				add_filter( 'delete_user_metadata', $user_guard, PHP_INT_MAX, 3 );
				add_filter( 'wp_insert_post_data', $post_guard, PHP_INT_MAX, 2 );
				add_filter( 'wp_insert_attachment_data', $post_guard, PHP_INT_MAX, 2 );
				add_filter( 'acf/update_value/type=taxonomy', $term_guard, 1 );
				try {
					$result = update_field( $field_name, $acf_value, $post_id );
				} finally {
					remove_filter( 'update_post_metadata', $write_guard, PHP_INT_MAX );
					remove_filter( 'add_post_metadata', $write_guard, PHP_INT_MAX );
					remove_filter( 'delete_post_metadata', $delete_guard, PHP_INT_MAX );
					remove_filter( 'update_user_metadata', $user_guard, PHP_INT_MAX );
					remove_filter( 'add_user_metadata', $user_guard, PHP_INT_MAX );
					remove_filter( 'delete_user_metadata', $user_guard, PHP_INT_MAX );
					remove_filter( 'wp_insert_post_data', $post_guard, PHP_INT_MAX );
					remove_filter( 'wp_insert_attachment_data', $post_guard, PHP_INT_MAX );
					remove_filter( 'acf/update_value/type=taxonomy', $term_guard, 1 );
				}
				if ( $refused_refs ) {
					throw new \Exception( 'This field would change a protected key or an item you cannot edit (' . esc_html( implode( ', ', array_unique( $refused_refs ) ) ) . '), which was left unchanged. Other parts of its value may have been saved.' );
				}
				$warnings = [];
				if ( $acf_value !== $args['value'] && wp_json_encode( $acf_value ) !== wp_json_encode( $args['value'] ) ) {
					$warnings[] = 'HTML your account may not save was removed from the value before it was stored.';
				}
				$html_filtered = (bool) $warnings;
				if ( false === $result ) {
					// update_field() also returns false when a stored value did not change: the group,
					// repeater or flexible content row itself, or a value that was already there.
					// Fail only when nothing was written and the field does not hold the value now.
					if ( self::post_meta_fingerprint( $post_id ) === $meta_before ) {
						if ( ! self::field_holds( $field_name, $post_id, $acf_value ) ) {
							throw new \Exception( 'Failed to update ACF field "' . esc_html( $field_name ) . '" on post ' . esc_html( (string) $post_id ) );
						}
						$warnings[] = 'No-op: the field already held this value.';
					}
				}
				if ( ! $warnings || ( $html_filtered && 1 === count( $warnings ) ) ) {
					\Royal_MCP\MCP\Support\Post_Write_Hooks::trigger( $post_id );
				}
				$updated = get_field_object( $field_name, $post_id, true, true );
				$out     = [
					'post_id'    => $post_id,
					'field_name' => $updated['name'] ?? $field_name,
					'field_key'  => $updated['key'] ?? '',
					'type'       => $updated['type'] ?? '',
					'value'      => self::redact_field( is_array( $updated ) ? $updated : [], self::flatten_value( $updated['value'] ?? null ) ),
					'success'    => true,
				];
				if ( $warnings ) {
					$out['warnings'] = $warnings;
				}
				return $out;

			case 'acf_get_field_groups':
				// discovery of registered field groups is editor-tier
				// metadata (which custom fields exist on which post types).
				if ( ! current_user_can( 'edit_posts' ) ) {
					throw new \Exception( 'You do not have permission to discover ACF field groups.' );
				}
				$filter = [];
				if ( ! empty( $args['post_type'] ) ) {
					$filter['post_type'] = sanitize_key( $args['post_type'] );
				}
				$groups  = acf_get_field_groups( $filter );
				$results = [];
				foreach ( $groups as $group ) {
					$group_key = $group['key'] ?? '';
					$fields    = function_exists( 'acf_get_fields' ) ? acf_get_fields( $group_key ) : [];
					$field_summary = [];
					if ( is_array( $fields ) ) {
						foreach ( $fields as $field ) {
							$field_summary[] = [
								'name'  => $field['name'] ?? '',
								'key'   => $field['key'] ?? '',
								'label' => $field['label'] ?? '',
								'type'  => $field['type'] ?? '',
							];
						}
					}
					$results[] = [
						'key'      => $group_key,
						'title'    => $group['title'] ?? '',
						'location' => $group['location'] ?? [],
						'fields'   => $field_summary,
					];
				}
				return [
					'count'        => count( $results ),
					'field_groups' => $results,
				];

			default:
				throw new \Exception( 'Unknown ACF tool: ' . esc_html( $name ) );
		}
	}

	/**
	 * Field value with the credential redaction post meta reads get; a
	 * password-type field is always withheld.
	 */
	private static function redact_field( array $field, $value ) {
		$empty = ( '' === $value || null === $value || [] === $value || '0' === $value || false === $value );
		if ( 'password' === ( $field['type'] ?? '' ) ) {
			return $empty ? $value : '[REDACTED]';
		}
		$value = self::withhold_password_subfields( $field, $value );
		// Text fields hold prose ("Password: must be 8+ characters"): content-mode checks.
		$prose = in_array( $field['type'] ?? '', [ 'text', 'textarea', 'wysiwyg', 'message' ], true );
		return \Royal_MCP\MCP\Support\Secret_Scrubber::scrub( $value, (string) ( $field['name'] ?? '' ), [ 'mode' => $prose ? 'content' : 'strict' ] );
	}

	/** Values of password-type sub-fields (group, repeater, flexible content) withheld at any depth. */
	private static function withhold_password_subfields( array $field, $value, $depth = 0 ) {
		if ( ! is_array( $value ) || $depth > 8 ) {
			return $value;
		}
		$hide = static function ( array $subs, array $row ) use ( $depth ) {
			foreach ( $subs as $sub ) {
				$name = is_array( $sub ) ? (string) ( $sub['name'] ?? '' ) : '';
				if ( '' === $name || ! array_key_exists( $name, $row ) ) {
					continue;
				}
				if ( 'password' === ( $sub['type'] ?? '' ) ) {
					$row[ $name ] = ( '' === $row[ $name ] || null === $row[ $name ] ) ? $row[ $name ] : '[REDACTED]';
				} else {
					$row[ $name ] = self::withhold_password_subfields( $sub, $row[ $name ], $depth + 1 );
				}
			}
			return $row;
		};
		$type = $field['type'] ?? '';
		if ( 'group' === $type || 'clone' === $type ) {
			return $hide( (array) ( $field['sub_fields'] ?? [] ), $value );
		}
		if ( 'repeater' === $type ) {
			foreach ( $value as $i => $row ) {
				if ( is_array( $row ) ) {
					$value[ $i ] = $hide( (array) ( $field['sub_fields'] ?? [] ), $row );
				}
			}
			return $value;
		}
		if ( 'flexible_content' === $type ) {
			$layouts = [];
			foreach ( (array) ( $field['layouts'] ?? [] ) as $layout ) {
				if ( is_array( $layout ) ) {
					$layouts[ (string) ( $layout['name'] ?? '' ) ] = (array) ( $layout['sub_fields'] ?? [] );
				}
			}
			foreach ( $value as $i => $row ) {
				if ( is_array( $row ) && isset( $row['acf_fc_layout'] ) && is_string( $row['acf_fc_layout'] ) && isset( $layouts[ $row['acf_fc_layout'] ] ) ) {
					$value[ $i ] = $hide( $layouts[ $row['acf_fc_layout'] ], $row );
				}
			}
		}
		return $value;
	}

	/**
	 * Flatten ACF return values that aren't JSON-encodable as-is. ACF returns
	 * WP_Post / WP_User / WP_Term objects for post_object / user / taxonomy
	 * fields when "Return Format" is set to "Object"; those collapse to a
	 * small array the LLM can reason about. Scalars pass through and arrays
	 * are flattened item by item.
	 */
	private static function flatten_value( $value ) {
		if ( is_null( $value ) || is_scalar( $value ) ) {
			return $value;
		}
		if ( $value instanceof \WP_Post ) {
			// A linked post the caller may not read comes back as its ID only.
			if ( ! \Royal_MCP\MCP\Support\Post_Access::can_read( $value ) ) {
				return [ 'id' => (int) $value->ID, 'readable' => false ];
			}
			return [
				'id'         => (int) $value->ID,
				'title'      => $value->post_title,
				'post_type'  => $value->post_type,
				'status'     => $value->post_status,
				'permalink'  => get_permalink( $value ),
			];
		}
		if ( $value instanceof \WP_User ) {
			$user = [
				'id'           => (int) $value->ID,
				'display_name' => $value->display_name,
			];
			// Email addresses only for users who can list users.
			if ( current_user_can( 'list_users' ) ) {
				$user['user_email'] = $value->user_email;
			}
			return $user;
		}
		if ( $value instanceof \WP_Term ) {
			return [
				'id'       => (int) $value->term_id,
				'name'     => $value->name,
				'slug'     => $value->slug,
				'taxonomy' => $value->taxonomy,
			];
		}
		if ( is_array( $value ) ) {
			// A user field in "array" return format carries the email too.
			if ( isset( $value['user_email'] ) && ! current_user_can( 'list_users' ) ) {
				unset( $value['user_email'] );
			}
			$flat = [];
			foreach ( $value as $k => $v ) {
				$flat[ $k ] = self::flatten_value( $v );
			}
			return $flat;
		}
		// Anything else (object that isn't WP_*, resource, etc.) — JSON-safe cast.
		return is_object( $value ) ? get_object_vars( $value ) : null;
	}

	/**
	 * A value with every string that holds markup passed through the post-content
	 * HTML filter. Plain text, numbers, booleans, null and the array shape are kept
	 * as they are.
	 *
	 * @param mixed $value Field value.
	 * @param int   $depth Nesting level.
	 * @return mixed
	 */
	private static function filter_html_deep( $value, $depth = 0 ) {
		if ( is_string( $value ) ) {
			return false !== strpos( $value, '<' ) ? wp_kses_post( $value ) : $value;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			if ( $depth > 20 ) {
				return [];
			}
			$out = [];
			foreach ( $value as $k => $v ) {
				$out[ $k ] = self::filter_html_deep( $v, $depth + 1 );
			}
			return $out;
		}
		return $value;
	}

	/**
	 * Hash of the custom fields stored on a post, read fresh from the database. The editor's lock
	 * and last-editor marks are left out: an open editor refreshes them on its own.
	 */
	private static function post_meta_fingerprint( $post_id ) {
		wp_cache_delete( (int) $post_id, 'post_meta' );
		$meta = (array) get_post_meta( (int) $post_id );
		unset( $meta['_edit_lock'], $meta['_edit_last'] );
		return md5( (string) maybe_serialize( $meta ) );
	}

	/**
	 * Whether the field's stored (unformatted) value already equals the requested one, keys and
	 * order included. Sub-fields may be sent by name or by key; a group compares only the
	 * sub-fields sent. Flexible content and anything not understood count as "not equal".
	 */
	private static function field_holds( $field_name, $post_id, $requested ) {
		$field = function_exists( 'acf_maybe_get_field' ) ? acf_maybe_get_field( $field_name, $post_id, false ) : false;
		if ( ! is_array( $field ) ) {
			return false;
		}
		$want = self::normalize_for_field( $requested, $field );
		$have = self::normalize_for_field( get_field( $field_name, $post_id, false ), $field );
		if ( null === $want || null === $have ) {
			return false;
		}
		if ( 'group' === ( $field['type'] ?? '' ) && is_array( $want ) && is_array( $have ) ) {
			foreach ( $want as $k => $v ) {
				if ( ! array_key_exists( $k, $have ) || $have[ $k ] !== $v ) {
					return false;
				}
			}
			return true;
		}
		return $want === $have;
	}

	/**
	 * A value in one comparable shape for its field: sub-field names mapped to keys, scalars as
	 * strings (empty values as ''), lists kept in order. Null when the shape is not understood.
	 */
	private static function normalize_for_field( $value, array $field, $depth = 0 ) {
		if ( $depth > 10 ) {
			return null;
		}
		$type = (string) ( $field['type'] ?? '' );
		if ( 'flexible_content' === $type || 'clone' === $type ) {
			return null;
		}
		if ( 'group' === $type || 'repeater' === $type ) {
			if ( null === $value || '' === $value || false === $value ) {
				return [];
			}
			if ( ! is_array( $value ) ) {
				return null;
			}
			$subs = [];
			foreach ( (array) ( $field['sub_fields'] ?? [] ) as $sub ) {
				if ( is_array( $sub ) && ! empty( $sub['key'] ) ) {
					$subs[ (string) $sub['key'] ] = $sub;
					if ( ! empty( $sub['name'] ) ) {
						$subs[ (string) $sub['name'] ] = $sub;
					}
				}
			}
			$row = static function ( $r ) use ( $subs, $depth ) {
				if ( ! is_array( $r ) ) {
					return null;
				}
				$out = [];
				foreach ( $r as $k => $v ) {
					if ( ! isset( $subs[ (string) $k ] ) ) {
						return null;
					}
					$n = self::normalize_for_field( $v, $subs[ (string) $k ], $depth + 1 );
					if ( null === $n ) {
						return null;
					}
					$out[ (string) $subs[ (string) $k ]['key'] ] = $n;
				}
				return $out;
			};
			if ( 'group' === $type ) {
				return $row( $value );
			}
			$rows = [];
			foreach ( array_values( $value ) as $r ) {
				$n = $row( $r );
				if ( null === $n ) {
					return null;
				}
				$rows[] = $n;
			}
			return $rows;
		}
		if ( is_array( $value ) ) {
			$out = [];
			foreach ( $value as $k => $v ) {
				if ( is_array( $v ) || is_object( $v ) ) {
					return null;
				}
				$out[ $k ] = null === $v || false === $v ? '' : ( true === $v ? '1' : (string) $v );
			}
			return $out;
		}
		if ( is_object( $value ) ) {
			return null;
		}
		return null === $value || false === $value ? '' : ( true === $value ? '1' : (string) $value );
	}
}
