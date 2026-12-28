<?php
/**
 * The administrator's list of protected post meta keys that AI tools may write.
 *
 * WordPress refuses edit_post_meta on most protected keys, even for administrators.
 * A key on this list skips that one refusal, including a refusal from a callback
 * the key was registered with: listing it is the administrator's decision.
 * edit_post on the post is still required, and every other check on the meta
 * tools still runs. Keys in the permanent blocklist never open, whatever is listed.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Protected_Meta {

	/** Key in the royal_mcp_settings option. */
	const SETTING = 'writable_meta_keys';

	const MAX_KEYS = 200;

	const MAX_VALUE_BYTES = 65536;

	/** Divi page settings that are safe to offer as a starting list. */
	const DIVI_STARTER_KEYS = [
		'_et_pb_gutter_width',
		'_et_pb_page_layout',
		'_et_pb_side_nav',
		'_et_pb_post_hide_nav',
		'_et_pb_show_title',
		'_wp_page_template',
	];

	/** WordPress keys that must never hold an ACF field reference, whether or not a row exists yet. */
	const CORE_REFERENCE_KEYS = [
		'_thumbnail_id',
		'_wp_page_template',
		'_edit_lock',
		'_edit_last',
		'_wp_attached_file',
		'_wp_attachment_metadata',
		'_wp_old_slug',
	];

	/** Prefixes of keys that always belong to another tool or to this plugin. */
	const ALWAYS_OWNED_PREFIXES = [ '_elementor_', '_royal_mcp_' ];

	/** Post types that hold shop data under blocked keys. */
	const SHOP_POST_TYPES = [ 'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_coupon', 'shop_subscription' ];

	/** Protected term keys that SEO plugins read and the term meta tools document. */
	const TERM_SEO_PREFIXES = [ '_yoast_wpseo_', '_aioseo_' ];

	/** Exact keys that never open. Compared without regard to case, as the database does. */
	const BLOCKED_KEYS = [
		'_edit_lock',
		'_edit_last',
		'_wp_attached_file',
		'_wp_attachment_metadata',
		'_wp_attachment_backup_sizes',
		'_wp_attachment_context',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_desired_post_slug',
		'_encloseme',
		'_pingme',
		'_thumbnail_id',
		'_price',
		'_regular_price',
		'_sale_price',
		'_stock',
		'_stock_status',
		'_manage_stock',
		'_backorders',
		'_sku',
		'_product_attributes',
		'_customer_user',
		'_weight',
		'_length',
		'_width',
		'_height',
		'_virtual',
		'_downloadable',
		'_downloadable_files',
		'_download_limit',
		'_download_expiry',
		'_tax_status',
		'_tax_class',
		'_purchase_note',
		'_sold_individually',
		'_default_attributes',
		'_upsell_ids',
		'_crosssell_ids',
		'_children',
		'_product_version',
		'_product_image_gallery',
		'_visibility',
		'_et_pb_old_content',
	];

	/** Key prefixes that never open. */
	const BLOCKED_PREFIXES = [
		'_wp_trash_meta_',
		'_menu_item_',
		'_sale_price_dates_',
		'_order_',
		'_billing_',
		'_shipping_',
		'_payment_',
		'_elementor_',
		'_royal_mcp_',
		'_wc_',
	];

	/**
	 * A meta key from a tool call, ready to check and write. WordPress unslashes keys
	 * on write and the database compares them loosely, so a key with a backslash, or
	 * one the database reads as starting with an underscore, can reach a different
	 * stored key than the one that was checked. Those are refused.
	 *
	 * @param mixed  $raw  Key as sent.
	 * @param string $type 'post' or 'term'.
	 * @return string
	 * @throws Tool_Refusal When the key is disguised.
	 */
	public static function clean_key( $raw, $type = 'post' ) {
		$key = SafeText::field( $raw );
		if ( self::is_disguised( $key, $type ) ) {
			throw new Tool_Refusal( 'invalid_meta_key', 'This meta key has a backslash, or the database reads it as a protected key spelled differently, so nothing was changed.' );
		}
		return $key;
	}

	/**
	 * @param string $key  Meta key after text cleaning.
	 * @param string $type 'post' or 'term'.
	 * @return bool
	 */
	public static function is_disguised( $key, $type = 'post' ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return false;
		}
		if ( false !== strpos( $key, '\\' ) ) {
			return true;
		}
		// A key starting with printable ASCII is what it looks like.
		if ( 1 === preg_match( '/^[\x21-\x7E]/', $key ) ) {
			return false;
		}
		return self::reads_as_underscore( $key, $type );
	}

	/**
	 * Asks the database whether a key sorts as starting with an underscore under the
	 * meta_key column's collation: the only reliable test, since which characters
	 * count as look-alikes or as nothing depends on the collation.
	 *
	 * @param string $key  Meta key.
	 * @param string $type 'post' or 'term'.
	 * @return bool True also when the database can't answer.
	 */
	private static function reads_as_underscore( $key, $type ) {
		global $wpdb;
		$collation = self::key_collation( $type );
		$answer    = null;
		if ( '' !== $collation ) {
			$charset  = substr( $collation, 0, (int) strpos( $collation, '_' ) );
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the collation name passed a strict pattern in key_collation()
			$answer = $wpdb->get_var( $wpdb->prepare( "SELECT LEFT( HEX( WEIGHT_STRING( CONVERT( %s USING {$charset} ) COLLATE {$collation} ) ), LENGTH( HEX( WEIGHT_STRING( CONVERT( '_' USING {$charset} ) COLLATE {$collation} ) ) ) ) = HEX( WEIGHT_STRING( CONVERT( '_' USING {$charset} ) COLLATE {$collation} ) )", $key ) );
			$wpdb->suppress_errors( $suppress );
		}
		if ( '' === $collation ) {
			return 1 !== preg_match( '/^[\p{L}\p{N}\p{So}\p{Sc}\p{Sk}\p{Sm}]/u', $key );
		}
		return '0' !== (string) $answer;
	}

	/**
	 * The collation of the meta_key column when it is a UTF-8 one, else an empty string.
	 *
	 * @param string $type 'post' or 'term'.
	 * @return string
	 */
	private static function key_collation( $type ) {
		global $wpdb;
		static $found = [];
		$table = 'term' === $type ? $wpdb->termmeta : $wpdb->postmeta;
		if ( ! isset( $found[ $table ] ) ) {
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from wpdb; schema read
			$column = $wpdb->get_row( "SHOW FULL COLUMNS FROM {$table} LIKE 'meta_key'" );
			$wpdb->suppress_errors( $suppress );
			$name            = is_object( $column ) && isset( $column->Collation ) ? (string) $column->Collation : '';
			$found[ $table ] = 1 === preg_match( '/^(?:utf8mb4|utf8mb3|utf8)_[a-z0-9_]+$/D', $name ) ? $name : '';
		}
		return $found[ $table ];
	}

	/**
	 * Whether a key is protected, counting a disguised key as protected. For tools
	 * that refuse protected keys outright.
	 *
	 * @param string $key Meta key after text cleaning.
	 * @return bool
	 */
	public static function is_protected_key( $key ) {
		$key = (string) $key;
		// These tools can write to tables with another collation, so a first character outside ASCII is refused outright.
		if ( '' !== $key && 1 !== preg_match( '/^[\x21-\x7E]/', $key ) ) {
			return true;
		}
		return self::is_disguised( $key ) || is_protected_meta( $key, 'post' );
	}

	/**
	 * Refuses a write that the database would apply to a protected key spelled differently.
	 *
	 * @param string $key       Meta key.
	 * @param int    $object_id Post or term ID.
	 * @param string $type      'post' or 'term'.
	 * @throws Tool_Refusal When a stored protected key matches under another spelling.
	 */
	public static function assert_no_spelling_clash( $key, $object_id, $type = 'post' ) {
		if ( self::has_spelling_clash( $key, $object_id, $type ) ) {
			throw new Tool_Refusal( 'invalid_meta_key', 'This meta key matches a protected key stored under a different spelling, so nothing was changed.' );
		}
	}

	/**
	 * @param string $key       Meta key.
	 * @param int    $object_id Post or term ID.
	 * @param string $type      'post' or 'term'.
	 * @return bool
	 */
	public static function has_spelling_clash( $key, $object_id, $type = 'post' ) {
		global $wpdb;
		if ( 'post' === $type && self::reads_as_other_spelling( (string) $key, \Royal_MCP\Integrations\BeBuilder_Store::OWN_KEYS ) ) {
			return true;
		}
		$table  = 'term' === $type ? $wpdb->termmeta : $wpdb->postmeta;
		$column = 'term' === $type ? 'term_id' : 'post_id';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the spellings as stored; the object cache keys them exactly
		$stored = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$table} WHERE {$column} = %d AND meta_key = %s", (int) $object_id, (string) $key ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return true;
		}
		$cap = 'term' === $type ? 'edit_term_meta' : 'edit_post_meta';
		foreach ( (array) $stored as $spelling ) {
			// Also a key the caller may not change under its own spelling.
			if ( (string) $spelling !== (string) $key && ( is_protected_meta( (string) $spelling, $type ) || ! current_user_can( $cap, (int) $object_id, (string) $spelling ) ) ) {
				return true;
			}
		}
		// A registered key that differs only in letter case or accents and that the caller may not change: the
		// database would treat both spellings as one key.
		$subtype    = (string) get_object_subtype( $type, (int) $object_id );
		$registered = array_merge( array_keys( (array) get_registered_meta_keys( $type, '' ) ), '' !== $subtype ? array_keys( (array) get_registered_meta_keys( $type, $subtype ) ) : [] );
		foreach ( array_merge( $registered, self::keys_with_own_rule( $type ) ) as $known ) {
			if ( (string) $known !== (string) $key && 0 === strcasecmp( remove_accents( (string) $known ), remove_accents( (string) $key ) ) && ! current_user_can( $cap, (int) $object_id, (string) $known ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the database reads a post meta key as one of the given keys although it is spelled differently.
	 *
	 * @param string   $key   Meta key.
	 * @param string[] $known Exact keys.
	 * @return bool True also when the database can't answer for a key outside printable ASCII.
	 */
	private static function reads_as_other_spelling( $key, array $known ) {
		global $wpdb;
		if ( '' === $key || in_array( $key, $known, true ) ) {
			return false;
		}
		// Within printable ASCII only letter case and trailing spaces are read as equal.
		if ( 1 === preg_match( '/^[\x20-\x7E]+$/D', $key ) ) {
			return in_array( strtolower( rtrim( $key, ' ' ) ), $known, true );
		}
		$collation = self::key_collation( 'post' );
		if ( '' === $collation ) {
			return true;
		}
		$charset  = substr( $collation, 0, (int) strpos( $collation, '_' ) );
		$marks    = implode( ', ', array_fill( 0, count( $known ), '%s' ) );
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the collation name passed a strict pattern in key_collation(); placeholders built above
		$answer = $wpdb->get_var( $wpdb->prepare( "SELECT CONVERT( %s USING {$charset} ) COLLATE {$collation} IN ( {$marks} )", array_merge( [ $key ], $known ) ) );
		$wpdb->suppress_errors( $suppress );
		return '0' !== (string) $answer;
	}

	/**
	 * Meta keys that carry their own access rule through an `auth_{type}_meta_<key>` filter
	 * without being registered. Both hook forms are read: `..._<key>` and `..._<key>_for_<subtype>`.
	 *
	 * @param string $type 'post' or 'term'.
	 * @return string[]
	 */
	private static function keys_with_own_rule( $type ) {
		global $wp_filter;
		$prefix = 'auth_' . $type . '_meta_';
		// The older form WordPress still applies: auth_{type}_{subtype}_meta_<key>.
		$subtypes = 'term' === $type ? get_taxonomies() : get_post_types();
		$older    = [];
		foreach ( (array) $subtypes as $subtype ) {
			$older[] = 'auth_' . $type . '_' . $subtype . '_meta_';
		}
		$keys = [];
		foreach ( array_keys( (array) $wp_filter ) as $hook ) {
			$hook = (string) $hook;
			if ( 0 !== strpos( $hook, 'auth_' . $type . '_' ) ) {
				continue;
			}
			if ( 0 === strpos( $hook, $prefix ) && strlen( $hook ) > strlen( $prefix ) ) {
				$rest   = substr( $hook, strlen( $prefix ) );
				$keys[] = $rest;
				$for    = strrpos( $rest, '_for_' );
				if ( false !== $for && $for > 0 ) {
					$keys[] = substr( $rest, 0, $for );
				}
			}
			foreach ( $older as $start ) {
				if ( 0 === strpos( $hook, $start ) && strlen( $hook ) > strlen( $start ) ) {
					$keys[] = substr( $hook, strlen( $start ) );
				}
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Whether the current user may undo a write to this key: the same rule as the write.
	 *
	 * @param int    $object_id Post or term ID.
	 * @param string $key       Meta key.
	 * @param string $type      'post' or 'term'.
	 * @return bool
	 */
	public static function may_undo( $object_id, $key, $type = 'post' ) {
		if ( self::is_disguised( $key, $type ) || self::has_spelling_clash( $key, $object_id, $type ) ) {
			return false;
		}
		if ( ! is_protected_meta( (string) $key, $type ) ) {
			return current_user_can( 'edit_' . $type . '_meta', $object_id, $key );
		}
		return current_user_can( 'edit_' . $type . '_meta', $object_id, $key )
			|| ( 'term' === $type && self::is_term_seo_key( $key ) )
			|| self::is_listed( $key );
	}

	/** Keys that describe the deleted row's editing state rather than its content. */
	const ROW_STATE_KEYS = [ '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_desired_post_slug', '_encloseme', '_pingme' ];

	/**
	 * Why one custom field of a permanently deleted post is not put back on the recreated
	 * post, or '' when it is. Editing state of the old row stays behind; a featured image
	 * comes back only while its attachment exists; a key with its own access rule (registered
	 * or filtered) needs the caller to pass that rule; any other protected key is part of
	 * the post's content and comes back with it.
	 *
	 * @param int    $post_id Recreated post ID.
	 * @param string $key     Meta key.
	 * @param array  $values  Stored values of the key, as snapshotted.
	 * @return string Reason code, or '' to restore.
	 */
	public static function recreate_skip_reason( $post_id, $key, array $values ) {
		$key   = (string) $key;
		$lower = strtolower( $key );
		if ( '' === $key || self::is_disguised( $key ) ) {
			return 'invalid_key';
		}
		if ( in_array( $lower, self::ROW_STATE_KEYS, true ) || 0 === strpos( $lower, '_wp_trash_meta_' ) ) {
			return 'editing_state';
		}
		if ( '_thumbnail_id' === $lower ) {
			$first = reset( $values );
			$id    = is_scalar( $first ) && ctype_digit( (string) $first ) ? (int) $first : 0;
			return ( $id > 0 && 'attachment' === get_post_type( $id ) ) ? '' : 'attachment_gone';
		}
		if ( ! is_protected_meta( $key, 'post' ) || self::has_own_rule( $key, (string) get_post_type( $post_id ) ) ) {
			return current_user_can( 'edit_post_meta', (int) $post_id, $key ) ? '' : 'not_allowed';
		}
		return '';
	}

	/**
	 * Whether a post meta key carries its own access rule: registered, or given an auth filter.
	 *
	 * @param string $key       Meta key.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function has_own_rule( $key, $post_type ) {
		if ( registered_meta_key_exists( 'post', $key, $post_type ) || registered_meta_key_exists( 'post', $key, '' ) ) {
			return true;
		}
		return has_filter( 'auth_post_meta_' . $key ) || ( '' !== $post_type && ( has_filter( 'auth_post_meta_' . $key . '_for_' . $post_type ) || has_filter( 'auth_post_' . $post_type . '_meta_' . $key ) ) );
	}

	/**
	 * The gate for term meta: a protected key needs the capability, a term SEO key the
	 * tools document, or the administrator's list.
	 *
	 * @param string $key     Meta key.
	 * @param int    $term_id Term ID.
	 * @return bool True when the list opened the key, so the value guards apply.
	 * @throws Tool_Refusal When the key stays closed.
	 */
	public static function assert_term_key( $key, $term_id ) {
		// A key that is not protected can still carry its own rule for who may change it.
		if ( ! is_protected_meta( (string) $key, 'term' ) && ! current_user_can( 'edit_term_meta', $term_id, $key ) ) {
			throw new \Exception( 'This site does not let your account change this meta key.' );
		}
		if ( ! is_protected_meta( (string) $key, 'term' )
			|| current_user_can( 'edit_term_meta', $term_id, $key )
			|| self::is_term_seo_key( $key ) ) {
			return false;
		}
		self::assert_listed( $key );
		return true;
	}

	/**
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function is_term_seo_key( $key ) {
		foreach ( self::TERM_SEO_PREFIXES as $prefix ) {
			if ( 0 === strpos( (string) $key, $prefix ) ) {
				return ! self::is_credential_name( $key );
			}
		}
		return false;
	}

	/**
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function is_credential_name( $key ) {
		static $server = null;
		if ( null === $server ) {
			$server = new \Royal_MCP\MCP\Server();
		}
		return (bool) $server->is_credential_name( $key );
	}

	/**
	 * The settings textarea as a clean list: exact key names, one per line.
	 *
	 * @param string $text Raw textarea value.
	 * @return string[]
	 */
	public static function parse_list( $text ) {
		$keys = [];
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( 1 === preg_match( '/^[A-Za-z0-9_.:\-]{1,191}$/D', $line ) ) {
				$keys[ $line ] = true;
			}
		}
		return array_slice( array_map( 'strval', array_keys( $keys ) ), 0, self::MAX_KEYS );
	}

	/**
	 * Whether a key can never be opened: internals, shop data, data with its own
	 * tool, this plugin's own state and credential-shaped names.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function is_blocked( $key ) {
		$key   = (string) $key;
		$lower = strtolower( $key );
		if ( in_array( $lower, self::BLOCKED_KEYS, true ) ) {
			return true;
		}
		foreach ( self::BLOCKED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $lower, $prefix ) ) {
				return true;
			}
		}
		if ( null !== Seo_Plugin::owner_of_meta_key( $key ) || null !== Seo_Plugin::owner_of_meta_key( $lower ) ) {
			return true;
		}
		return self::is_credential_name( $key );
	}

	/**
	 * The entries of a list that stay closed, for the settings screen.
	 *
	 * @param string[] $keys Listed keys.
	 * @return string[]
	 */
	public static function blocked_entries( array $keys ) {
		return array_values( array_filter( $keys, [ __CLASS__, 'is_blocked' ] ) );
	}

	/**
	 * The keys the administrator listed.
	 *
	 * @return string[]
	 */
	public static function listed_keys() {
		$settings = get_option( 'royal_mcp_settings', [] );
		$keys     = is_array( $settings ) ? ( $settings[ self::SETTING ] ?? [] ) : [];
		return is_array( $keys ) ? array_values( array_filter( $keys, 'is_string' ) ) : [];
	}

	/**
	 * Whether the list opens this exact key.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function is_listed( $key ) {
		return in_array( (string) $key, self::listed_keys(), true ) && ! self::is_blocked( $key );
	}

	/**
	 * Refuses a protected key the list does not open. Returns normally when it does.
	 *
	 * @param string $key Meta key.
	 * @throws Tool_Refusal When the key stays closed.
	 */
	public static function assert_listed( $key ) {
		if ( self::is_blocked( $key ) ) {
			throw new Tool_Refusal( 'protected_meta_blocked', 'This protected meta key is always refused: WordPress, another plugin or Royal MCP depends on it, or a dedicated tool writes it.' );
		}
		if ( ! self::is_listed( $key ) ) {
			throw new Tool_Refusal( 'protected_meta_not_listed', 'This is a protected meta key. An administrator can allow it under Royal MCP → Safety → Extra write permissions → Writable protected meta keys.' );
		}
	}

	/**
	 * Checks a value on its way to a key opened by the list.
	 *
	 * @param string $key       Meta key.
	 * @param mixed  $value     Filtered value about to be stored.
	 * @param int    $object_id Post or term ID.
	 * @param string $type      'post' or 'term'.
	 * @throws Tool_Refusal When the value may not be stored.
	 */
	public static function assert_value( $key, $value, $object_id, $type = 'post' ) {
		if ( is_object( $value ) ) {
			throw new Tool_Refusal( 'protected_meta_value', 'A protected meta value must be text, a number, true or false, or a list.' );
		}
		if ( self::holds_serialized( $value ) ) {
			throw new Tool_Refusal( 'protected_meta_value', 'This value looks like serialized PHP, so nothing was written. Send it as JSON instead.' );
		}
		if ( strlen( (string) maybe_serialize( $value ) ) > self::MAX_VALUE_BYTES ) {
			throw new Tool_Refusal( 'protected_meta_value', 'This value is over the 64 KB limit for protected meta keys, so nothing was written.' );
		}
		if ( is_string( $value ) && self::is_field_reference( $value ) ) {
			throw new Tool_Refusal( 'protected_meta_blocked', 'This value is an ACF field reference. Use the ACF tools to change ACF fields.' );
		}
		// An update changes every row of the key, so every row counts.
		foreach ( (array) get_metadata( $type, $object_id, $key, false ) as $row ) {
			if ( self::is_field_reference( $row ) ) {
				throw new Tool_Refusal( 'protected_meta_blocked', 'This key holds an ACF field reference. Use the ACF tools to change ACF fields.' );
			}
			if ( is_array( $row ) !== is_array( $value ) ) {
				throw new Tool_Refusal( 'protected_meta_value', 'This value would change the key from a list to a single value, or the reverse, so nothing was written.' );
			}
		}
	}

	/**
	 * Refuses a delete of a key that holds an ACF field reference.
	 *
	 * @param string $key       Meta key.
	 * @param int    $object_id Post or term ID.
	 * @param string $type      'post' or 'term'.
	 * @throws Tool_Refusal When a stored row is a field reference.
	 */
	public static function assert_deletable( $key, $object_id, $type = 'post' ) {
		foreach ( (array) get_metadata( $type, $object_id, $key, false ) as $row ) {
			if ( self::is_field_reference( $row ) ) {
				throw new Tool_Refusal( 'protected_meta_blocked', 'This key holds an ACF field reference. Use the ACF tools to change ACF fields.' );
			}
		}
	}

	/**
	 * Whether a write ACF is making during a tool call must be stopped. Field names and
	 * paths decide the meta keys ACF writes, so each key is checked as it is written:
	 * a post the caller can't edit, a disguised key, a protected key another owner holds,
	 * or any protected key given something other than a field reference.
	 *
	 * @param int    $post_id Post ACF is writing to, which a bidirectional field can make another post.
	 * @param string $key     Meta key ACF is writing or deleting.
	 * @param mixed  $value   Value being written.
	 * @param bool   $delete  True for a delete.
	 * @return bool
	 */
	public static function acf_write_refused( $post_id, $key, $value = null, $delete = false ) {
		$key = (string) $key;
		if ( ! current_user_can( 'edit_post', $post_id ) || self::is_disguised( $key ) ) {
			return true;
		}
		if ( ! is_protected_meta( $key, 'post' ) || current_user_can( 'edit_post_meta', $post_id, $key ) ) {
			return false;
		}
		if ( 0 !== strpos( $key, '_' ) || self::acf_reference_conflict( $post_id, substr( $key, 1 ) ) ) {
			return true;
		}
		return ! $delete && ! self::is_field_reference( $value );
	}

	/**
	 * Refuses order meta arguments before anything on the order changes.
	 *
	 * @param mixed $meta_data The tool's meta_data argument.
	 * @throws \Exception When an entry can't be written.
	 */
	public static function assert_order_meta_args( $meta_data ) {
		if ( empty( $meta_data ) || ! is_array( $meta_data ) ) {
			return;
		}
		foreach ( $meta_data as $entry ) {
			if ( ! is_array( $entry ) || ! array_key_exists( 'key', $entry ) ) {
				continue;
			}
			if ( ! is_string( $entry['key'] ) || '' === trim( $entry['key'] ) ) {
				throw new \Exception( 'Each order meta key must be a non-empty string.' );
			}
			$key = sanitize_text_field( $entry['key'] );
			if ( '' === $key ) {
				throw new \Exception( 'Each order meta key must be a non-empty string.' );
			}
			if ( self::is_protected_key( $key ) ) {
				throw new \Exception( 'Order meta key ' . esc_html( $key ) . ' is protected and cannot be written.' );
			}
		}
	}

	/**
	 * Whether an ACF field's reference row would land on a key holding other data. ACF
	 * stores a reference under the field name with an underscore in front, so a field
	 * named thumbnail_id writes over _thumbnail_id.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $name    Field name.
	 * @return bool
	 */
	public static function acf_reference_conflict( $post_id, $name ) {
		global $wpdb;
		$reference = '_' . (string) $name;
		$lower     = strtolower( $reference );
		if ( in_array( $lower, self::CORE_REFERENCE_KEYS, true ) ) {
			return true;
		}
		foreach ( self::ALWAYS_OWNED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $lower, $prefix ) ) {
				return true;
			}
		}
		// Shop keys mean something only on shop items: elsewhere a field named price is ordinary.
		if ( in_array( get_post_type( $post_id ), self::SHOP_POST_TYPES, true ) && self::is_blocked( $reference ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- every spelling the database would match; the object cache keys them exactly
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", (int) $post_id, $reference ) );
		foreach ( (array) $rows as $row ) {
			if ( '' !== (string) $row && ! self::is_field_reference( (string) $row ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param mixed $value Stored or incoming value.
	 * @return bool
	 */
	public static function is_field_reference( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^field_[a-z0-9_\-]+$/iD', $value );
	}

	/**
	 * @param mixed $value Value or nested list.
	 * @return bool
	 */
	private static function holds_serialized( $value ) {
		if ( is_string( $value ) ) {
			return is_serialized( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $item ) {
				if ( self::holds_serialized( $item ) || ( is_string( $k ) && is_serialized( $k ) ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
