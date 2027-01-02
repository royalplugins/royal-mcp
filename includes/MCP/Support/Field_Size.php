<?php
/**
 * Size limits for the values AI clients send to tools that write.
 *
 * Cleaning, saving and reading back a value takes time and memory in proportion to its size, so a
 * value over the limit is refused before any of that starts.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Field_Size {

	/** Largest value of one field or one argument, in bytes (4 MB). */
	const MAX_FIELD_BYTES = 4194304;

	/** Largest page text or page builder layout, in bytes (8 MB): one value that holds a whole page. */
	const MAX_LAYOUT_BYTES = 8388608;

	/** Largest replacement text, in bytes (1 MB): it is written once for every match. */
	const MAX_REPLACEMENT_BYTES = 1048576;

	/** Largest value of a site-wide setting, in bytes (1 MB). */
	const MAX_OPTION_BYTES = 1048576;

	/** Tools whose values are loaded on every page of the site. */
	const SITE_WIDE_TOOLS = [ 'wp_update_option', 'wp_update_theme_mod', 'wp_update_widget', 'wp_update_custom_css', 'wp_update_global_styles' ];

	/** Tools whose "value" argument belongs to the custom field named in "key". */
	const META_TOOLS = [ 'wp_update_post_meta', 'wp_add_post_meta', 'wp_update_term_meta' ];

	/** Arguments that hold a whole page or a list of items. */
	const PAGE_ARGS = [ 'content', 'body_html', 'template_json', 'json', 'composition', 'children', 'operations', 'items', 'updates', 'create', 'update', 'coupons', 'rules', 'subscribers', 'data', 'body' ];

	/** Arguments measured elsewhere: files, block markup, and the arguments of a tool that is called by name. */
	const SKIP_ARGS = [ 'file', 'content_base64', 'markup', 'arguments' ];

	/** Bytes counted for each entry of a list, whatever it holds: an entry takes room even when its text is short or empty. */
	const NODE_BYTES = 8;

	/**
	 * The limit for one field.
	 *
	 * @param string $key  Meta key.
	 * @param string $tool Tool name.
	 * @return int
	 */
	public static function limit( $key, $tool = '' ) {
		$layout = '_elementor_data' === $key || \Royal_MCP\Integrations\BeBuilder_Store::is_layout_key( $key );
		$limit  = $layout ? self::MAX_LAYOUT_BYTES : self::MAX_FIELD_BYTES;
		return self::filtered( $limit, $key, $tool );
	}

	/**
	 * The limit for one argument of a tool.
	 *
	 * @param string $arg  Argument name.
	 * @param string $tool Tool name.
	 * @return int
	 */
	public static function argument_limit( $arg, $tool ) {
		if ( 'replace' === $arg ) {
			$limit = self::MAX_REPLACEMENT_BYTES;
		} elseif ( in_array( $tool, self::SITE_WIDE_TOOLS, true ) ) {
			$limit = self::MAX_OPTION_BYTES;
		} else {
			$limit = in_array( $arg, self::PAGE_ARGS, true ) ? self::MAX_LAYOUT_BYTES : self::MAX_FIELD_BYTES;
		}
		return self::filtered( $limit, $arg, $tool );
	}

	/** A limit after the site's own filter; anything but a number above zero keeps the default. */
	private static function filtered( $limit, $key, $tool ) {
		/**
		 * Filter the largest value an AI client may send for one custom field or one tool argument.
		 *
		 * @param int    $limit Bytes.
		 * @param string $key   Meta key for the custom field tools, else the name of the argument.
		 * @param string $tool  Tool name.
		 */
		$asked = apply_filters( 'royal_mcp_max_field_bytes', $limit, (string) $key, (string) $tool );
		return is_numeric( $asked ) && (int) $asked > 0 ? (int) $asked : $limit;
	}

	/**
	 * Refuse a call to a tool that writes when one of its values is over the limit.
	 *
	 * @param string $tool Tool name.
	 * @param array  $args Arguments as sent.
	 * @throws Tool_Refusal When a value is too large.
	 */
	public static function assert_call_fits( $tool, array $args ) {
		foreach ( $args as $arg => $value ) {
			$arg = (string) $arg;
			if ( in_array( $arg, self::SKIP_ARGS, true ) || ! ( is_string( $value ) || is_array( $value ) || is_object( $value ) ) ) {
				continue;
			}
			if ( 'value' === $arg && in_array( $tool, self::META_TOOLS, true ) ) {
				self::assert_fits( $value, SafeText::field( $args['key'] ?? '' ), $tool );
				continue;
			}
			$limit                = self::argument_limit( $arg, $tool );
			list( $size, $whole ) = self::measure( $value, $limit );
			if ( $size > $limit ) {
				self::refuse( sprintf( 'The value of "%s"', mb_substr( SafeText::field( $arg ), 0, 60 ) ), 'for it, so nothing was written. Send a smaller value or split it over several calls.', $size, $whole, $limit, $tool );
			}
		}
	}

	/**
	 * Bytes in a value: its text and keys, plus a fixed amount for everything else in it.
	 * Counting stops once the total passes $stop, so a very large list is not read to its end.
	 *
	 * @param mixed $value Value as decoded from the request.
	 * @param int   $stop  Total after which counting ends.
	 * @return array{0:int,1:bool} Bytes counted, and whether the whole value was counted.
	 */
	public static function measure( $value, $stop = PHP_INT_MAX ) {
		$total = 0;
		$left  = [ $value ];
		while ( $left ) {
			$one = array_pop( $left );
			if ( is_string( $one ) ) {
				$total += strlen( $one );
				continue;
			}
			$total += self::NODE_BYTES;
			if ( ! is_array( $one ) && ! is_object( $one ) ) {
				continue;
			}
			foreach ( is_object( $one ) ? get_object_vars( $one ) : $one as $k => $v ) {
				$total += is_string( $k ) ? strlen( $k ) : 0;
				if ( is_string( $v ) ) {
					$total += self::NODE_BYTES + strlen( $v );
				} elseif ( is_array( $v ) || is_object( $v ) ) {
					$left[] = $v;
				} else {
					$total += self::NODE_BYTES;
				}
				if ( $total > $stop ) {
					return [ $total, false ];
				}
			}
		}
		return [ $total, true ];
	}

	/**
	 * Refuse a value over the limit, naming its size and the limit.
	 *
	 * @param mixed  $value Value as sent.
	 * @param string $key   Meta key.
	 * @param string $tool  Tool name.
	 * @throws Tool_Refusal When the value is too large.
	 */
	public static function assert_fits( $value, $key, $tool ) {
		$limit                = self::limit( $key, $tool );
		list( $size, $whole ) = self::measure( $value, $limit );
		if ( $size <= $limit ) {
			return;
		}
		self::refuse( 'This value', 'for this field, so nothing was written. Send a smaller value or split it over several fields.', $size, $whole, $limit, $tool );
	}

	/**
	 * @throws Tool_Refusal Always: names the size, the limit and what to do.
	 */
	private static function refuse( $what, $advice, $size, $whole, $limit, $tool ) {
		throw new Tool_Refusal(
			'value_too_large',
			sprintf(
				'%1$s is %2$s%3$s and %4$s accepts up to %5$s %6$s',
				$what,
				$whole ? '' : 'more than ',
				self::readable( $size ),
				$tool,
				self::readable( $limit ),
				$advice
			),
			[
				'bytes'     => $size,
				'max_bytes' => $limit,
			]
		);
	}

	/** A byte count as people read it, with the exact number. */
	private static function readable( $bytes ) {
		return $bytes >= 104858 ? sprintf( '%s MB (%d bytes)', number_format( $bytes / 1048576, 1, '.', '' ), $bytes ) : sprintf( '%d bytes', $bytes );
	}
}
