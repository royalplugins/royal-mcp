<?php
/**
 * WriteVerifier — canonical read-after-write helper.
 *
 * Encapsulates the diff-and-report pattern that every write tool must
 * follow post-write to catch silent-drop / silent-modify / silent-fail
 * failure classes.
 *
 * Usage pattern (in a write handler):
 *
 *     use Royal_MCP\MCP\Support\WriteVerifier;
 *
 *     // Phase 1: extract intended field values from $args
 *     $requested = [ 'title' => sanitize_text_field($args['title']),
 *                    'menu_order' => (int) $args['menu_order'] ];
 *
 *     // Phase 2: snapshot BEFORE-state so we can distinguish drop vs modify
 *     $before = [ 'title' => $post->post_title, 'menu_order' => (int) $post->menu_order ];
 *
 *     // Phase 3: execute the WP write (per-tool logic)
 *     wp_update_post([ 'ID' => $id, 'post_title' => $requested['title'], ... ]);
 *     clean_post_cache($id);
 *
 *     // Phase 4: re-read AFTER-state fresh (cache invalidated above)
 *     $post_fresh = get_post($id);
 *     $actual = [ 'title' => $post_fresh->post_title, 'menu_order' => (int) $post_fresh->menu_order ];
 *
 *     // Phase 5: diff → throw on silent-drop, otherwise merge modified_by_wp
 *     //         info into the response envelope
 *     $diff = WriteVerifier::diff($requested, $before, $actual);
 *     WriteVerifier::throw_if_dropped($diff, 'wp_update_post');
 *     return [
 *         'id' => $id,
 *         ...WriteVerifier::response_partial($diff),
 *     ];
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages go into MCP/REST JSON replies, never into HTML.

final class WriteVerifier {

    /**
     * Categorize the outcome of a write by comparing requested / before / actual,
     * and optionally detect input mangling by the pre-write sanitizer layer.
     *
     * @param array      $requested Intended values keyed by field. Sanitized + type-coerced.
     * @param array      $before    Prior values keyed by same field names (pre-write snapshot).
     *                              Types must match $requested for comparison to be meaningful
     *                              (e.g. cast both to int for numeric fields).
     * @param array      $actual    Post-write re-read values keyed by same field names.
     * @param array|null $raw_input Optional raw pre-sanitization input keyed by same field
     *                              names. When provided, diff will populate `input_mangled`
     *                              for any field where the sanitizer changed the value
     *                              (raw !== requested). Catches bug classes where the
     *                              sanitizer silently corrupts legitimate input — e.g.,
     *                              sanitize_text_field() stripping %<hex-hex> percent
     *                              sequences from permalink structures. Handlers that need
     *                              strict input fidelity should pass this arg.
     * @return array {
     *     silent_drops:    field => ['requested' => $r, 'actual' => $a]
     *                      Write did not stick — actual === before, requested !== before.
     *     silent_modifies: field => ['requested' => $r, 'actual' => $a]
     *                      Write partially applied — actual !== before AND actual !== requested.
     *                      Common causes: slug uniqueness suffixing, WP sanitization, filter
     *                      transforms. Informational — caller may still want to know.
     *     input_mangled:   field => ['raw' => $raw, 'sanitized' => $requested]
     *                      Sanitizer changed the input BEFORE it reached the write.
     *                      Only populated when $raw_input is provided. Informational by
     *                      default — call throw_if_input_mangled() for strict-fidelity tools.
     *     applied:         field => actual
     *                      Write took effect as requested — actual === requested.
     * }
     */
    public static function diff( array $requested, array $before, array $actual, ?array $raw_input = null ) : array {
        $silent_drops    = [];
        $silent_modifies = [];
        $applied         = [];
        $input_mangled   = [];

        foreach ( $requested as $field => $intended ) {
            $before_val = $before[ $field ] ?? null;
            $actual_val = $actual[ $field ] ?? null;

            if ( self::same( $actual_val, $intended ) ) {
                // Write applied as requested.
                $applied[ $field ] = $actual_val;
            } elseif ( self::same( $actual_val, $before_val ) && ! self::same( $intended, $before_val ) ) {
                // Value didn't move — write silently dropped.
                $silent_drops[ $field ] = [
                    'requested' => $intended,
                    'actual'    => $actual_val,
                ];
            } else {
                // Value moved but not to what we asked for — WP modified.
                $silent_modifies[ $field ] = [
                    'requested' => $intended,
                    'actual'    => $actual_val,
                ];
            }

            // Optional: detect pre-write sanitizer mangling when caller supplies raw input.
            if ( $raw_input !== null && array_key_exists( $field, $raw_input ) ) {
                $raw_val = $raw_input[ $field ];
                if ( $raw_val !== $intended ) {
                    $input_mangled[ $field ] = [
                        'raw'       => $raw_val,
                        'sanitized' => $intended,
                    ];
                }
            }
        }

        return [
            'silent_drops'    => $silent_drops,
            'silent_modifies' => $silent_modifies,
            'input_mangled'   => $input_mangled,
            'applied'         => $applied,
        ];
    }

    /**
     * Whether two values are the same: identical, or arrays holding the same
     * entries in any key order (a sanitizer may rebuild an array it saves).
     *
     * @param mixed $a First value.
     * @param mixed $b Second value.
     * @return bool
     */
    public static function same( $a, $b ) {
        if ( $a === $b ) {
            return true;
        }
        if ( ! is_array( $a ) || ! is_array( $b ) || count( $a ) !== count( $b ) ) {
            return false;
        }
        foreach ( $a as $k => $v ) {
            if ( ! array_key_exists( $k, $b ) || ! self::same( $v, $b[ $k ] ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * An option as its row holds it now, read from the database without the
     * object cache and without read filters.
     *
     * @param string $name Option name.
     * @return array{found:bool,value:mixed}
     */
    public static function stored_option( $name ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the stored row is the point: no cache, no filter
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", (string) $name ) );
        return [
            'found' => null !== $raw,
            'value' => null !== $raw ? maybe_unserialize( $raw ) : null,
        ];
    }

    /**
     * One meta value as its row holds it now (the first row of the key), read
     * from the database without the object cache and without read filters.
     *
     * @param string $type      post | term | user | comment.
     * @param int    $object_id Object ID.
     * @param string $meta_key  Meta key.
     * @return array{found:bool,value:mixed}
     */
    public static function stored_meta( $type, $object_id, $meta_key ) {
        global $wpdb;
        $table  = _get_meta_table( (string) $type );
        $column = sanitize_key( $type . '_id' );
        $order  = 'user' === $type ? 'umeta_id' : 'meta_id';
        if ( ! $table ) {
            return [ 'found' => false, 'value' => null ];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table and column names come from WordPress, values are prepared
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$table} WHERE {$column} = %d AND meta_key = %s ORDER BY {$order} ASC LIMIT 1", (int) $object_id, (string) $meta_key ) );
        return [
            'found' => null !== $raw,
            'value' => null !== $raw ? maybe_unserialize( $raw ) : null,
        ];
    }

    /**
     * One column of a post as its row holds it now, read from the database
     * without the object cache and without read filters.
     *
     * @param int    $post_id Post ID.
     * @param string $column  post_title | post_content | post_excerpt | menu_order | post_name.
     * @return array{found:bool,value:mixed}
     */
    public static function stored_post( $post_id, $column ) {
        global $wpdb;
        if ( ! in_array( $column, [ 'post_title', 'post_content', 'post_excerpt', 'menu_order', 'post_name' ], true ) ) {
            return [ 'found' => false, 'value' => null ];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- column from the fixed list above, value prepared; the stored row is the point
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT {$column} FROM {$wpdb->posts} WHERE ID = %d LIMIT 1", (int) $post_id ) );
        return [
            'found' => null !== $raw,
            'value' => null === $raw ? null : ( 'menu_order' === $column ? (int) $raw : (string) $raw ),
        ];
    }

    /**
     * read_back() for several fields at once.
     *
     * @param array $read          field => normal read after the write.
     * @param array $before        field => normal read before the write.
     * @param array $stored_before field => stored_*() result before the write (fields without a row may be left out).
     * @param array $stored_after  field => the same after the write.
     * @return array field => value to judge the write by.
     */
    public static function read_back_fields( array $read, array $before, array $stored_before, array $stored_after ) {
        foreach ( $read as $field => $value ) {
            if ( isset( $stored_before[ $field ], $stored_after[ $field ] ) ) {
                $read[ $field ] = self::read_back( $value, $before[ $field ] ?? null, $stored_before[ $field ], $stored_after[ $field ] );
            }
        }
        return $read;
    }

    /**
     * The value to judge a write by. A read made right after a write can come
     * back unchanged when other code answers reads with a value it remembered.
     * When the read still equals the value from before the write but the
     * stored row has changed, the stored row is used.
     *
     * @param mixed $read          What the normal read returned after the write.
     * @param mixed $before        What the normal read returned before the write.
     * @param array $stored_before stored_option() / stored_meta() from before the write.
     * @param array $stored_after  The same call made after the write.
     * @return mixed
     */
    public static function read_back( $read, $before, array $stored_before, array $stored_after ) {
        if ( ! self::same( $read, $before ) || empty( $stored_after['found'] ) ) {
            return $read;
        }
        $changed = empty( $stored_before['found'] ) || ! self::same( $stored_before['value'], $stored_after['value'] );
        return $changed ? $stored_after['value'] : $read;
    }

    /** Exception code of the "silently dropped" error, so callers can tell it apart. */
    const DROPPED_CODE = 4291;

    /**
     * Throw an Exception if the diff reports any silent-drops.
     *
     * Error message includes the tool name (if provided) plus the list of
     * dropped fields with their requested-vs-actual values so LLM clients
     * see enough context to decide whether to retry, escalate, or abandon.
     *
     * @param array  $diff      Output from diff() above.
     * @param string $tool_name Optional tool identifier for the error message.
     * @throws \Exception When silent_drops is non-empty.
     */
    public static function throw_if_dropped( array $diff, string $tool_name = '' ) : void {
        if ( empty( $diff['silent_drops'] ) ) {
            return;
        }
        $dropped = [];
        foreach ( $diff['silent_drops'] as $field => $info ) {
            $dropped[] = sprintf(
                '%s (requested %s, actual %s)',
                $field,
                self::stringify( $info['requested'] ),
                self::stringify( $info['actual'] )
            );
        }
        $prefix = $tool_name !== '' ? "$tool_name: " : '';
        throw new \Exception( esc_html( sprintf(
            '%sWrite reported success but %d field(s) were silently dropped: %s. Confirm the field is accepted by this tool\'s schema and re-issue the write, or file a bug if the schema claims support.',
            $prefix,
            count( $diff['silent_drops'] ),
            implode( '; ', $dropped )
        ) ), self::DROPPED_CODE );
    }

    /**
     * Throw an Exception if the diff reports any input_mangled fields.
     *
     * Only for tools that require strict input fidelity — most permit
     * sanitization silently (stripping control chars, HTML tags, etc.). Tools
     * that MUST preserve exact input (permalink structures, opaque tokens,
     * regex patterns) should call this after diff() to fail loud when the
     * sanitizer altered the input.
     *
     * @param array  $diff      Output from diff() above.
     * @param string $tool_name Optional tool identifier for the error message.
     * @throws \Exception When input_mangled is non-empty.
     */
    public static function throw_if_input_mangled( array $diff, string $tool_name = '' ) : void {
        if ( empty( $diff['input_mangled'] ) ) {
            return;
        }
        $mangled = [];
        foreach ( $diff['input_mangled'] as $field => $info ) {
            $mangled[] = sprintf(
                '%s (raw %s, sanitized %s)',
                $field,
                self::stringify( $info['raw'] ),
                self::stringify( $info['sanitized'] )
            );
        }
        $prefix = $tool_name !== '' ? "$tool_name: " : '';
        throw new \Exception( esc_html( sprintf(
            '%sInput was silently altered by the pre-write sanitizer on %d field(s): %s. The tool requires exact input fidelity. Confirm the input matches the tool\'s expected format, or file a bug if a legitimate value is being rejected.',
            $prefix,
            count( $diff['input_mangled'] ),
            implode( '; ', $mangled )
        ) ) );
    }

    /**
     * Return a partial response envelope carrying the saved-fields, WP-side
     * modifications, and pre-write input mangling. Merge into the tool's
     * own response array.
     *
     * If silent_drops or input_mangled is non-empty this method still returns
     * partial data — callers should invoke throw_if_dropped() /
     * throw_if_input_mangled() first if either condition should abort the
     * response.
     *
     * @param array  $diff      Output from diff() above.
     * @param string $name_hint Name of what was written (option, meta key); values are
     *                          checked for credentials under it.
     * @return array {
     *     saved_fields:   field => actual (both applied + modified rows)
     *     modified_by_wp: field => [requested, actual]     (only when non-empty)
     *     input_mangled:  field => [raw, sanitized]        (only when non-empty)
     * }
     */
    public static function response_partial( array $diff, $name_hint = '' ) : array {
        $saved = $diff['applied'];
        foreach ( $diff['silent_modifies'] as $field => $info ) {
            $saved[ $field ] = $info['actual'];
        }
        $out = [ 'saved_fields' => $saved ];
        if ( ! empty( $diff['silent_modifies'] ) ) {
            $out['modified_by_wp'] = $diff['silent_modifies'];
        }
        if ( ! empty( $diff['input_mangled'] ) ) {
            $out['input_mangled'] = $diff['input_mangled'];
        }
        if ( '' !== (string) $name_hint ) {
            array_walk_recursive( $out, static function ( &$v ) use ( $name_hint ) {
                $v = Secret_Scrubber::scrub( $v, (string) $name_hint );
            } );
        }
        return $out;
    }

    /**
     * Stringify a value for inclusion in a human-readable error message.
     * Handles scalars, null, arrays; truncates long strings.
     */
    private static function stringify( $value ) : string {
        if ( $value === null ) {
            return 'null';
        }
        if ( is_bool( $value ) ) {
            return $value ? 'true' : 'false';
        }
        // Messages reach the client: credentials are replaced and long values cut.
        $value = Secret_Scrubber::scrub( $value );
        $s     = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
        return strlen( $s ) > 120 ? substr( $s, 0, 117 ) . '...' : $s;
    }
}
