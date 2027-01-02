<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Server;
use Royal_MCP\MCP\Support\Change_View;
use Royal_MCP\MCP\Support\Envelope;
use Royal_MCP\MCP\Support\Field_Size;
use Royal_MCP\MCP\Support\Hidden_Parts;
use Royal_MCP\MCP\Support\Result_Size;
use Royal_MCP\MCP\Support\Post_Access;
use Royal_MCP\MCP\Support\Post_Write_Hooks;
use Royal_MCP\MCP\Support\SafeText;
use Royal_MCP\MCP\Support\Secret_Scrubber;
use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Undo_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools for pages built with BeBuilder (BeTheme): outline, one element, replace text,
 * replace an image, copy a page. Reading and saving live in BeBuilder_Store.
 */
class BeBuilder {

	/** Parts one outline lists. */
	const MAX_OUTLINE = 600;

	/** Scripts, styles, comments, tags and shortcodes: replacing text never reaches inside one. */
	const MARKUP = '~<(script|style|textarea)\b[^>]*+>.*?(?:</\1\s*>|\z)|<!--.*?(?:-->|\z)|</?[a-z](?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>|</?[a-z][^<>]*(?:>|\z)|\[/?[a-z][a-z0-9_-]*(?:[\s=/](?:[^\[\]"\']++|"[^"]*+"|\'[^\']*+\')*+)?\]~is';

	/** An HTML entity or a BeBuilder data field: replaced whole or not at all. */
	const UNIT = '~&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);|\{[a-z_]+(?::[^{}\s]+)?\}~i';

	/** HTML tags and shortcodes with their attributes. In JSON the quotes and slashes have backslashes before them. */
	const TAGS       = '~<(\\\\*/)?([a-z][a-z0-9:-]*)((?:[^<>"\'=]++|=\s*+(?:\\\\*"[^"]*+"|\\\\*\'[^\']*+\'|[^\s>"\'\\\\][^\s>]*+)|=|["\'])*+)>~i';
	const SHORTCODES = '~\[(/)?([a-z][a-z0-9_-]*)((?:[^\[\]"\'=]++|=\s*+(?:\\\\*"[^"]*+"|\\\\*\'[^\']*+\'|[^\s\]"\'\\\\][^\s\]]*+)|=|["\'])*+)\]~i';

	/** One attribute of a tag: its name, and its value with the quotes. */
	const ATTRIBUTE = '~(?:\\\\[nrt])*+([^\s"\'<>/=\\\\]++)(?:\s*+=\s*+(\\\\*"[^"]*+"|\\\\*\'[^\']*+\'|[^\s>"\'\\\\][^\s>]*+))?~';

	/** Names of settings that hold an image, and of those that hold a link ("image_url" is an image, "image_link" a link). */
	const IMAGE_SETTING = '/image|img|photo|picture|icon|logo|thumb|(?:^|_)(?:bg|background|src)(?:_|$)/i';
	const LINK_SETTING  = '/(?:^|_)(?:link|href)(?:_?\d+)?$|^(?!.*(?:image|img|photo|picture|icon|logo|thumb|bg|background))(?:.*_)?url(?:_?\d+)?$/i';

	/** Elements the samples of one reply come from. */
	const MAX_SAMPLES = 5;

	/** Fields of a page that belong to its styles, history or place on the site and are not copied. */
	const NOT_COPIED = '/revision|preview|local-style|page-items|page-object|page-fonts|conditions|publication|sidemenu|query-modifiers|cart-template|template_alert|autosave/i';

	public static function is_available() {
		return BeBuilder_Store::is_active();
	}

	public static function get_tools() {
		$post_id = [ 'type' => 'integer', 'minimum' => 1, 'description' => 'ID of a page or post built with BeBuilder.' ];
		$schema  = static function ( array $properties, array $required ) {
			return [ 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false ];
		};
		return [
			[
				'name'        => 'bebuilder_get_page_outline',
				'description' => 'Outline of a page built with BeBuilder (BeTheme): its sections, the wraps in each section and the items in each wrap, with uid, type, label and the first words of the text. Shared sections and wraps name the template that holds them. Use it before the other bebuilder_ tools. Read-only.',
				'inputSchema' => $schema( [ 'post_id' => $post_id ], [ 'post_id' ] ),
			],
			[
				'name'        => 'bebuilder_get_element',
				'description' => 'All settings of one BeBuilder section, wrap or item, by its uid from bebuilder_get_page_outline. Read-only.',
				'inputSchema' => $schema( [
					'post_id' => $post_id,
					'uid'     => [ 'type' => 'string', 'description' => 'uid of the section, wrap or item.' ],
				], [ 'post_id', 'uid' ] ),
			],
			[
				'name'        => 'bebuilder_replace_text',
				'description' => 'Replace words in the visible text of one BeBuilder page: titles, text, labels, buttons, tabs. Links, images, styles, HTML tags and shortcodes are not touched, and shared sections and wraps are left alone and named in the reply. Case-sensitive unless case_insensitive is true. dry_run true shows the matches without saving; expected_count refuses the write unless the number of matches equals it. Text may be stored with HTML entities (&amp;), so try that form when nothing matches. Returns an undo token.',
				'inputSchema' => $schema( [
					'post_id'          => $post_id,
					'find'             => [ 'type' => 'string', 'description' => 'Text to find.' ],
					'replace'          => [ 'type' => 'string', 'description' => 'Text to put in its place.' ],
					'uid'              => [ 'type' => 'string', 'description' => 'Only in this section, wrap or item, with everything inside it.' ],
					'case_insensitive' => [ 'type' => 'boolean', 'description' => 'Default false.' ],
					'dry_run'          => [ 'type' => 'boolean', 'description' => 'Show the matches without saving. Default false.' ],
					'expected_count'   => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Refuse the write unless exactly this many matches are found.' ],
				], [ 'post_id', 'find', 'replace' ] ),
			],
			[
				'name'        => 'bebuilder_replace_image',
				'description' => 'Swap one image address for another everywhere on one BeBuilder page: image items, backgrounds, galleries, images inside text, and also links to the same file, so that a lightbox or full-size link follows its image. skip_links true leaves plain links to the file alone; a link around the image itself, or the link of the element or shortcode that shows it, still changes with it. Other sizes of the same image have their own address and are not changed. Shared sections and wraps are left alone and named in the reply. The reply counts the matches by place (image_setting, background, gallery, img_src, srcset, a_href, link_setting, css_url, attribute, text) and its samples name the element, setting and place. dry_run true shows this without saving; expected_count refuses the write unless the number of matches equals it. Returns an undo token.',
				'inputSchema' => $schema( [
					'post_id'        => $post_id,
					'old_url'        => [ 'type' => 'string', 'description' => 'Address of the image now, as bebuilder_get_element shows it (a #number at the end can be left out).' ],
					'new_url'        => [ 'type' => 'string', 'description' => 'Address of the new image (http or https).' ],
					'uid'            => [ 'type' => 'string', 'description' => 'Only in this section, wrap or item, with everything inside it.' ],
					'skip_links'     => [ 'type' => 'boolean', 'description' => 'Leave plain links to the image file as they are. Default false.' ],
					'dry_run'        => [ 'type' => 'boolean', 'description' => 'Show the matches without saving. Default false.' ],
					'expected_count' => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Refuse the write unless exactly this many matches are found. Links left alone do not count.' ],
				], [ 'post_id', 'old_url', 'new_url' ] ),
			],
			[
				'name'        => 'bebuilder_clone_page',
				'description' => 'Copy a page built with BeBuilder into a new draft with its layout, page options, template and featured image. Every part gets a new uid and the copy gets its own styles. The original is not changed. Undo deletes the copy.',
				'inputSchema' => $schema( [
					'source_post_id' => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'ID of the page to copy.' ],
					'new_title'      => [ 'type' => 'string', 'description' => 'Title of the copy.' ],
				], [ 'source_post_id', 'new_title' ] ),
			],
		];
	}

	/**
	 * Runs one tool.
	 *
	 * @throws \Exception When it cannot run.
	 */
	public static function execute_tool( $name, $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'You do not have permission to use BeBuilder tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'BeTheme is not active' );
		}
		$args = (array) $args;
		switch ( $name ) {
			case 'bebuilder_get_page_outline':
				return self::outline( $args );
			case 'bebuilder_get_element':
				return self::element( $args );
			case 'bebuilder_replace_text':
				return self::replace( 'bebuilder_replace_text', $args );
			case 'bebuilder_replace_image':
				return self::replace( 'bebuilder_replace_image', $args );
			case 'bebuilder_clone_page':
				return self::clone_page( $args );
		}
		throw new \Exception( 'Unknown BeBuilder tool: ' . esc_html( (string) $name ) );
	}

	/** The template a shared section or wrap comes from, or 0. */
	public static function shared_from( array $part ): int {
		foreach ( [ $part['mfn_global_section_id'] ?? 0, $part['attr']['mfn_global_section_id'] ?? 0, $part['attr']['global_wraps_select'] ?? 0 ] as $id ) {
			if ( is_scalar( $id ) && (int) $id > 0 ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/** The page a call names, for someone who may read it (and edit it, for a write). */
	private static function page( array $args, bool $write, string $arg = 'post_id' ): \WP_Post {
		$id   = Post_Access::id_value( $args[ $arg ] ?? null );
		$post = null !== $id && $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'revision' === $post->post_type || ! Post_Access::can_read_content( $post ) ) {
			throw new \Exception( 'Post not found.' );
		}
		if ( $write && ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new \Exception( 'You do not have permission to edit this post.' );
		}
		return $post;
	}

	private static function layout( \WP_Post $post ): array {
		$layout = BeBuilder_Store::read( $post->ID );
		if ( ! $layout ) {
			throw new Tool_Refusal( 'no_bebuilder_layout', sprintf( 'Post %d has no BeBuilder layout.', $post->ID ), [ 'post_id' => $post->ID ] );
		}
		return $layout;
	}

	/* ---------------------------------------------------------------- reading */

	private static function short( $text, int $width = 90, string $key = '' ): string {
		// Hidden parts are taken out of the whole text first: a cut one would not be recognised.
		$seen = Secret_Scrubber::scrub( [ $key => (string) $text ] );
		$text = is_array( $seen ) && is_string( $seen[ $key ] ?? null ) ? $seen[ $key ] : '';
		return SafeText::trim_width( trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $text ) ), ENT_QUOTES, 'UTF-8' ) ) ), $width );
	}

	private static function outline( array $args ): array {
		$post   = self::page( $args, false );
		$layout = self::layout( $post );
		$n      = [ 'section' => 0, 'wrap' => 0, 'item' => 0 ];
		$left   = self::MAX_OUTLINE;
		$copy   = $layout;
		$node   = static function ( array $part, string $kind ) use ( &$node, &$n, &$left ) {
			$n[ $kind ]++;
			$left--;
			$attr = is_array( $part['attr'] ?? null ) ? $part['attr'] : ( is_array( $part['fields'] ?? null ) ? $part['fields'] : [] );
			$out  = [ 'uid' => is_scalar( $part['uid'] ?? null ) ? (string) $part['uid'] : '', 'kind' => $kind ];
			if ( 'item' === $kind ) {
				$out['type'] = is_scalar( $part['type'] ?? null ) ? (string) $part['type'] : '';
				$words       = [];
				foreach ( $attr as $k => $v ) {
					if ( is_string( $v ) && BeBuilder_Store::is_text_setting( (string) $k ) && '' !== self::short( $v ) && ! is_numeric( $v ) ) {
						$words[] = self::short( $v, 90, (string) $k );
					}
				}
				if ( $words ) {
					$out['text'] = self::short( implode( ' | ', $words ), 160 );
				}
			} elseif ( is_string( $attr['title'] ?? null ) && '' !== self::short( $attr['title'] ) ) {
				$out['label'] = self::short( $attr['title'] );
			}
			$shared = self::shared_from( $part );
			if ( $shared ) {
				$out['shared_from_template'] = $shared;
			}
			$list = 'section' === $kind ? 'wraps' : 'items';
			if ( 'item' !== $kind && is_array( $part[ $list ] ?? null ) ) {
				$out[ $list ] = [];
				foreach ( $part[ $list ] as $child ) {
					if ( is_array( $child ) && $left > 0 ) {
						$out[ $list ][] = $node( $child, 'section' === $kind || ! empty( $child['item_is_wrap'] ) ? 'wrap' : 'item' );
					}
				}
			}
			return $out;
		};
		$sections = [];
		foreach ( $layout as $section ) {
			if ( is_array( $section ) && $left > 0 ) {
				$sections[] = $node( $section, 'section' );
			}
		}
		$out = [
			'post_id'    => $post->ID,
			'post_title' => $post->post_title,
			'post_type'  => $post->post_type,
			'counts'     => [ 'sections' => count( $layout ), 'wraps' => $n['wrap'], 'items' => $n['item'] ],
			'outline'    => $sections,
			'truncated'  => $left <= 0,
		];
		$broken = BeBuilder_Store::repair_selectors( $copy );
		if ( $broken ) {
			$out['selectors_to_repair'] = $broken;
			$out['notes'][]             = 'Some style selectors hold "&gt;" instead of ">", so their styles do not work. They are put right the next time this page is saved through these tools.';
		}
		if ( BeBuilder_Store::is_old_format( $layout ) ) {
			$out['old_format'] = true;
			$out['notes'][]    = 'This page is in an older BeBuilder format. Open it in BeBuilder and save it once before changing it here.';
		}
		return $out;
	}

	private static function element( array $args ): array {
		$post = self::page( $args, false );
		// Settings hold values the page never shows, such as form recipients.
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new \Exception( 'You do not have permission to edit this post.' );
		}
		$uid    = is_scalar( $args['uid'] ?? null ) ? trim( (string) $args['uid'] ) : '';
		$layout = self::layout( $post );
		$found  = null;
		BeBuilder_Store::walk( $layout, static function ( &$part, $kind, $parent ) use ( $uid, &$found ) {
			if ( null === $found && '' !== $uid && $uid === ( $part['uid'] ?? null ) ) {
				$found = [ $part, $kind, $parent ];
			}
		} );
		if ( null === $found ) {
			throw new Tool_Refusal( 'element_not_found', sprintf( 'No element with that uid on post %d. bebuilder_get_page_outline lists them.', $post->ID ), [ 'post_id' => $post->ID ] );
		}
		[ $part, $kind, $parent ] = $found;
		$children = [];
		$list     = 'section' === $kind ? 'wraps' : 'items';
		if ( 'item' !== $kind ) {
			foreach ( is_array( $part[ $list ] ?? null ) ? $part[ $list ] : [] as $child ) {
				if ( is_array( $child ) && is_string( $child['uid'] ?? null ) ) {
					$children[] = $child['uid'];
				}
			}
			unset( $part[ $list ] );
		}
		$attr = $part['attr'] ?? [];
		unset( $part['attr'], $part['uid'] );
		$out = [
			'post_id'    => $post->ID,
			'uid'        => $uid,
			'kind'       => $kind,
			'type'       => 'item' === $kind ? (string) ( $part['type'] ?? '' ) : $kind,
			'parent_uid' => $parent,
			'children'   => $children,
			'settings'   => $attr ? $attr : new \stdClass(),
			'layout'     => $part ? $part : new \stdClass(),
		];
		if ( self::shared_from( $found[0] ) ) {
			$out['shared_from_template'] = self::shared_from( $found[0] );
		}
		return $out;
	}

	/* ---------------------------------------------------------------- writing */

	/**
	 * Calls $fn( string $text, string $key, array $at ): string on every text in a settings tree.
	 * $at says where the text stands: "path" (list of names), "row" (the settings beside it) and,
	 * inside a style, "style" (the property it sets, or '').
	 */
	private static function change_texts( $value, string $key, bool $styles, callable $fn, array $at = [ 'path' => [] ] ) {
		if ( is_array( $value ) ) {
			if ( ! $styles && isset( $value['selector'] ) ) {
				return $value;
			}
			if ( isset( $value['selector'] ) ) {
				$at['style'] = is_string( $value['style'] ?? null ) ? $value['style'] : '';
			}
			$row = $value;
			foreach ( $row as $k => $v ) {
				if ( ( $styles || 0 !== strpos( (string) $k, 'css_' ) ) && 'selector' !== $k ) {
					$in = [ 'path' => array_merge( $at['path'], [ $k ] ), 'row' => $row ] + $at;
					if ( 0 === strpos( (string) $k, 'css_' ) ) {
						$in += [ 'style' => '' ];
					}
					$value[ $k ] = self::change_texts( $v, is_int( $k ) ? $key : (string) $k, $styles, $fn, $in );
				}
			}
			return $value;
		}
		return is_string( $value ) && '' !== $value ? $fn( $value, $key, $at ) : $value;
	}

	/**
	 * Calls $fn( array &$part ) for each of the page's own parts that has settings, outside shared
	 * parts. Returns the shared parts that were left alone, uid => template.
	 *
	 * @param string $only uid to stay inside of, or ''.
	 */
	private static function each_part( array &$layout, string $only, callable $fn ): array {
		$shared = [];
		$go     = static function ( array &$parts, string $kind, bool $inside ) use ( &$go, &$shared, $fn, $only ) {
			foreach ( $parts as &$part ) {
				if ( ! is_array( $part ) ) {
					continue;
				}
				$here = $inside || ( $part['uid'] ?? null ) === $only;
				$from = self::shared_from( $part );
				if ( $from ) {
					if ( $here || self::holds( $part, $only ) ) {
						$shared[ (string) ( $part['uid'] ?? '' ) ] = $from;
					}
					continue;
				}
				if ( $here && is_array( $part['attr'] ?? null ) ) {
					$fn( $part );
				}
				$list = 'section' === $kind ? 'wraps' : ( 'wrap' === $kind || ! empty( $part['item_is_wrap'] ) ? 'items' : '' );
				if ( '' !== $list && is_array( $part[ $list ] ?? null ) ) {
					$go( $part[ $list ], 'section' === $kind ? 'wrap' : 'item', $here );
				}
			}
		};
		$go( $layout, 'section', '' === $only );
		return $shared;
	}

	/** Whether a part with this uid is somewhere below. */
	private static function holds( array $part, string $uid ): bool {
		foreach ( [ 'wraps', 'items' ] as $list ) {
			foreach ( is_array( $part[ $list ] ?? null ) ? $part[ $list ] : [] as $child ) {
				if ( is_array( $child ) && ( ( $child['uid'] ?? null ) === $uid || self::holds( $child, $uid ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Whether a setting holds text a visitor reads. */
	private static function is_text( string $value, string $key ): bool {
		if ( preg_match( '~^(?:https?:)?//\S+$|^(?:mailto|tel):~i', trim( $value ) ) ) {
			return false;
		}
		if ( preg_match( '/^(?:css_|used_fonts$|custom_css$)/', $key ) ) {
			return false;
		}
		if ( preg_match( '/(?:^|_)(?:title|subtitle|caption|label|text|content|alt|description|desc)(?:_?\d+)?$/i', $key ) ) {
			return true;
		}
		if ( preg_match( '/^(?:classes$|link|href|url|src|image|icon|video|uid$|style$|type$|size$)/', $key ) ) {
			return false;
		}
		return BeBuilder_Store::is_text_setting( $key ) || (bool) preg_match( '~<[a-z][^<>]*>~i', $value );
	}

	private static function has_uid( array $layout, string $uid ): bool {
		$hit = false;
		BeBuilder_Store::walk( $layout, static function ( &$part ) use ( $uid, &$hit ) {
			$hit = $hit || $uid === ( $part['uid'] ?? null );
		} );
		return $hit;
	}

	private static function shared_note( array $shared ): array {
		$out = [];
		foreach ( $shared as $uid => $template ) {
			$out[] = [ 'uid' => (string) $uid, 'template_id' => $template ];
		}
		return $out;
	}

	/** Replaces every match of $pattern in the words of $text; markup stays as it is. */
	private static function replace_words( string $text, string $pattern, string $with, int &$n, Result_Size $size ): string {
		$n = 0;
		if ( ! preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE ) ) {
			if ( PREG_NO_ERROR !== preg_last_error() ) {
				throw new \Exception( 'A text on this page could not be searched. Nothing was written.' );
			}
			return $text;
		}
		$spans = [];
		foreach ( [ self::MARKUP => false, self::UNIT => true ] as $rx => $whole ) {
			if ( false === preg_match_all( $rx, $text, $m, PREG_OFFSET_CAPTURE ) ) {
				throw new \Exception( 'The HTML in a text on this page could not be read. Nothing was written.' );
			}
			foreach ( $m[0] as $one ) {
				$spans[] = [ $one[1], $one[1] + strlen( $one[0] ), $whole ];
			}
		}
		sort( $spans );
		$out  = '';
		$from = 0;
		$s    = 0;
		$last = count( $spans );
		$wide = 0; // Longest span seen: how far back an earlier one can still reach.
		foreach ( $spans as $span ) {
			$wide = max( $wide, $span[1] - $span[0] );
		}
		foreach ( $found[0] as $one ) {
			$at  = $one[1];
			$end = $at + strlen( $one[0] );
			while ( $s < $last && $spans[ $s ][0] + $wide <= $at ) {
				$s++;
			}
			$free = true;
			for ( $i = $s; $free && $i < $last && $spans[ $i ][0] < $end; $i++ ) {
				$free = $spans[ $i ][1] <= $at || ( $spans[ $i ][2] && $at <= $spans[ $i ][0] && $spans[ $i ][1] <= $end );
			}
			if ( $free ) {
				$size->grow( strlen( $with ) - strlen( $one[0] ) );
				$out .= substr( $text, $from, $at - $from ) . $with;
				$from = $end;
				$n++;
			}
		}
		return $out . substr( $text, $from );
	}

	/**
	 * The place of each image address inside a text with HTML.
	 *
	 * @param array $hits List of [ offset, length ], in order.
	 * @return array[] For each address [ place, plain link ]: a link is not plain when it goes with an image that has the same address.
	 * @throws \Exception When the HTML cannot be read.
	 */
	private static function places_in_html( string $text, array $hits ): array {
		$out = [];
		foreach ( [ self::TAGS, self::SHORTCODES ] as $short => $rx ) {
			if ( false === preg_match_all( $rx, $text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				throw new \Exception( 'The HTML in a text on this page could not be read. Nothing was written.' );
			}
			$last   = count( $tags );
			$t      = 0;
			$read   = -1;
			$attrs  = [];
			$links  = [];
			$images = [];
			foreach ( $hits as $i => $hit ) {
				while ( $t < $last && $tags[ $t ][0][1] + strlen( $tags[ $t ][0][0] ) <= $hit[0] ) {
					$t++;
				}
				if ( $t >= $last ) {
					break;
				}
				if ( isset( $out[ $i ] ) || $tags[ $t ][0][1] > $hit[0] ) {
					continue;
				}
				if ( $read !== $t ) {
					$read = $t;
					$a    = 0;
					if ( false === preg_match_all( self::ATTRIBUTE, $tags[ $t ][3][0], $attrs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
						throw new \Exception( 'The HTML in a text on this page could not be read. Nothing was written.' );
					}
				}
				$from = $hit[0] - $tags[ $t ][3][1];
				while ( $a < count( $attrs ) && $attrs[ $a ][0][1] + strlen( $attrs[ $a ][0][0] ) <= $from ) {
					$a++;
				}
				$name = $a < count( $attrs ) && isset( $attrs[ $a ][2] ) && $attrs[ $a ][2][1] <= $from ? strtolower( $attrs[ $a ][1][0] ) : '';
				$tag  = strtolower( $tags[ $t ][2][0] );
				$link = $short ? in_array( $name, [ 'link', 'href' ], true ) : 'a' === $tag && 'href' === $name;
				if ( $link ) {
					$links[ $i ] = $t;
				} elseif ( $short || ( in_array( $tag, [ 'img', 'source' ], true ) && preg_match( '/^(?:src|srcset|data-.+)$/', $name ) ) ) {
					$images[ $t ] = true;
				}
				if ( $link ) {
					$place = $short ? 'link_setting' : 'a_href';
				} elseif ( self::in_css_url( $text, $hit[0] ) ) {
					$place = 'css_url';
				} elseif ( 'srcset' === $name || 'imagesrcset' === $name ) {
					$place = 'srcset';
				} else {
					$place = 'img' === $tag && 'src' === $name ? 'img_src' : 'attribute';
				}
				$out[ $i ] = [ $place, false ];
			}
			foreach ( $links as $i => $t ) {
				$with = $short && isset( $images[ $t ] );
				// Up to the end of this link, or the start of the next one.
				for ( $j = $t + 1; ! $short && ! $with && $j < $last && 'a' !== strtolower( $tags[ $j ][2][0] ); $j++ ) {
					$with = isset( $images[ $j ] );
				}
				$out[ $i ][1] = ! $with;
			}
		}
		foreach ( $hits as $i => $hit ) {
			$out[ $i ] = $out[ $i ] ?? [ self::in_css_url( $text, $hit[0] ) ? 'css_url' : 'text', false ];
		}
		return $out;
	}

	private static function in_css_url( string $text, int $at ): bool {
		return (bool) preg_match( '~url\(\s*(?:\\\\*["\']|&(?:quot|apos|#0*39|#x0*27);)?\s*$~iD', substr( $text, max( 0, $at - 24 ), min( 24, $at ) ) );
	}

	/**
	 * The place of an address that is, alone or in a list, all a setting holds; '' for other texts.
	 *
	 * @param array $hits List of [ offset, length ].
	 * @param array $at   See change_texts().
	 */
	private static function place_of_setting( string $text, string $key, array $hits, array $at ): string {
		if ( isset( $at['style'] ) ) {
			return preg_match( '/background|(?:^|[_. ])bg(?:[_. ]|$)/i', $at['style'] . ' ' . implode( '.', $at['path'] ) ) ? 'background' : 'css_url';
		}
		$alone = 1 === count( $hits ) && '' === trim( substr_replace( $text, '', $hits[0][0], $hits[0][1] ) );
		if ( ! $alone && ! preg_match( '~^\s*+(?:(?:(?:https?:)?/[^\s,;|<>"\'\[\]{}]++|#?\d++)(?:[\s,;|]++|$))++$~iD', $text ) ) {
			return '';
		}
		if ( $alone && preg_match( self::LINK_SETTING, $key ) ) {
			return 'link_setting';
		}
		if ( preg_match( '/(?:^|_)(?:bg|background)(?:_|$)/i', $key ) ) {
			return 'background';
		}
		if ( ! $alone || is_int( end( $at['path'] ) ) || preg_match( '/galler|(?:^|_)images$/i', $key ) ) {
			return 'gallery';
		}
		return ! preg_match( self::IMAGE_SETTING, $key ) && BeBuilder_Store::is_text_setting( $key ) ? 'text' : 'image_setting';
	}

	/**
	 * What a replace call does to one text.
	 *
	 * @return array{0:callable,1:bool} fn( string $text, string $key, int &$n, array &$info, array $at ): string, and whether style settings
	 *                                  are included. The image tool fills $info (see no_info()); $at comes from change_texts().
	 * @throws \Exception When the arguments cannot be used.
	 */
	private static function replacer( string $tool, array $args, Result_Size $size ): array {
		if ( 'bebuilder_replace_text' === $tool ) {
			$find    = is_string( $args['find'] ?? null ) ? $args['find'] : '';
			$replace = is_string( $args['replace'] ?? null ) ? $args['replace'] : null;
			if ( '' === $find || null === $replace ) {
				throw new \Exception( 'find and replace are required texts.' );
			}
			if ( ! preg_match( '//u', $find ) || ! preg_match( '//u', $replace ) ) {
				throw new \Exception( 'find and replace must be valid UTF-8 text.' );
			}
			$pattern = '/' . preg_quote( $find, '/' ) . '/u' . ( empty( $args['case_insensitive'] ) ? '' : 'i' );
			return [ static function ( string $text, string $key, int &$n ) use ( $pattern, $replace, $size ) {
				$n = 0;
				return self::is_text( $text, $key ) && preg_match( '//u', $text ) ? self::replace_words( $text, $pattern, $replace, $n, $size ) : $text;
			}, false ];
		}
		$old = is_string( $args['old_url'] ?? null ) ? (string) preg_replace( '/#\d+$/', '', trim( $args['old_url'] ) ) : '';
		$new = is_string( $args['new_url'] ?? null ) ? trim( $args['new_url'] ) : '';
		if ( ! preg_match( '~^(?:https?:)?//[^\s"\'<>()\\\\]+$|^/[^\s"\'<>()\\\\]+$~iD', $old ) ) {
			throw new \Exception( 'old_url must be the address of an image on the page.' );
		}
		$id  = preg_match( '/#(\d+)$/', $new, $m ) ? (int) $m[1] : 0;
		$new = (string) preg_replace( '/#\d+$/', '', $new );
		if ( ! preg_match( '~^https?://[^\s"\'<>()\\\\{};]+$~iD', $new ) || esc_url_raw( $new, [ 'http', 'https' ] ) !== $new ) {
			throw new \Exception( 'new_url must be a complete http or https address without spaces, quotes or brackets.' );
		}
		$known = attachment_url_to_postid( $new );
		$id    = $known ? (int) $known : ( $id && 'attachment' === get_post_type( $id ) ? $id : 0 );
		$forms = [];
		foreach ( [ false, true ] as $escaped ) {
			$slash = static function ( $u ) use ( $escaped ) {
				return $escaped ? str_replace( '/', '\\/', $u ) : $u;
			};
			// The whole address with the media number BeBuilder may keep behind it, never a part of a longer one.
			$forms[] = [
				'~(?<![A-Za-z0-9/._%:\\\\\x80-\xff-])' . ( 0 === strpos( $old, '//' ) ? '(?:https?:)?' : '' ) . preg_quote( $slash( $old ), '~' ) . '(#\d+)?(?=\z|[\s"\'<>(),;|\]}\\\\]|&(?:quot|apos|lt|gt|#\d+|#x[0-9a-f]+);|\.(?:\s|\z|<))~i',
				$slash( $new ),
			];
		}
		$skip = Server::wants_dry_run( $args, false, 'skip_links' );
		// Every place of the address in a text, in order: offset, length, what goes there.
		$find = static function ( string $text ) use ( $forms, $id ): array {
			$hits = [];
			foreach ( $forms as $form ) {
				if ( false === preg_match_all( $form[0], $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
					throw new \Exception( 'A text on this page could not be searched. Nothing was written.' );
				}
				foreach ( $m as $one ) {
					$hits[] = [ $one[0][1], strlen( $one[0][0] ), $form[1] . ( isset( $one[1] ) && $id ? '#' . $id : '' ) ];
				}
			}
			sort( $hits );
			return $hits;
		};
		// Whether one of these settings shows the image: an image, a gallery or a background, also one set as a style.
		$shows = static function ( array $row ) use ( $find ): bool {
			foreach ( $row as $k => $v ) {
				if ( is_array( $v ) && isset( $v['selector'] ) ) {
					$hit = false;
					array_walk_recursive( $v, static function ( $one, $name ) use ( $find, &$hit ) {
						$hit = $hit || ( is_string( $one ) && 'selector' !== $name && $find( $one ) );
					} );
				} else {
					$hits = is_string( $v ) ? $find( $v ) : [];
					$hit  = $hits && in_array( self::place_of_setting( $v, (string) $k, $hits, [ 'path' => [ $k ] ] ), [ 'image_setting', 'background', 'gallery' ], true );
				}
				if ( $hit ) {
					return true;
				}
			}
			return false;
		};
		return [ static function ( string $text, string $key, int &$n, array &$info, array $at ) use ( $find, $shows, $skip, $old, $new, $size ) {
			$n     = 0;
			$info  = self::no_info();
			$hits  = $find( $text );
			$spots = [];
			if ( $hits ) {
				$place = self::place_of_setting( $text, $key, $hits, $at );
				$spots = '' === $place ? self::places_in_html( $text, $hits ) : array_fill( 0, count( $hits ), [ $place, 'link_setting' === $place ] );
			}
			if ( $skip && 'link_setting' === ( $place ?? '' ) && $shows( $at['row'] ?? [] ) ) {
				$spots[0][1] = false; // The link of an element that shows this image goes with the image.
			}
			$out  = '';
			$from = 0;
			foreach ( $hits as $i => $hit ) {
				$gap             = substr( $text, $from, $hit[0] - $from );
				$info['longer'] += substr_count( str_replace( $new, '', $gap ), $old );
				$from            = $hit[0] + $hit[1];
				$left            = $skip && $spots[ $i ][1];
				$size->grow( $left ? 0 : strlen( $hit[2] ) - $hit[1] );
				$out            .= $gap . ( $left ? substr( $text, $hit[0], $hit[1] ) : $hit[2] );
				$list            = $left ? 'skipped' : 'places';
				$n              += $left ? 0 : 1;

				$info[ $list ][ $spots[ $i ][0] ] = ( $info[ $list ][ $spots[ $i ][0] ] ?? 0 ) + 1;
			}
			$gap             = substr( $text, $from );
			$info['longer'] += substr_count( str_replace( $new, '', $gap ), $old );
			return $out . $gap;
		}, true ];
	}

	/** What the image tool found in one text: matches and links left alone, by place, and longer addresses that hold this one. */
	private static function no_info(): array {
		return [ 'places' => [], 'skipped' => [], 'longer' => 0 ];
	}

	private static function replace( string $tool, array $args ) {
		$post = self::page( $args, true );
		$text = 'bebuilder_replace_text' === $tool;
		$before = [];
		// The size counts what the settings hold as a read shows them.
		$size = new Result_Size( $tool, sprintf( 'the BeBuilder layout of post %d', $post->ID ), Field_Size::limit( BeBuilder_Store::ITEMS, $tool ), static function () use ( &$before ) {
			$copy  = $before;
			$bytes = 0;
			self::each_part( $copy, '', static function ( &$part ) use ( &$bytes ) {
				$bytes += Field_Size::measure( Server::bebuilder_settings_as_read( $part['attr'] ) )[0];
			} );
			return $bytes;
		} );
		[ $change, $styles ] = self::replacer( $tool, $args, $size );
		// A uid that cannot be read must not turn a change to one element into a change to the whole page.
		if ( isset( $args['uid'] ) && ! is_string( $args['uid'] ) && ! is_int( $args['uid'] ) ) {
			throw new \Exception( 'uid must be the uid of one section, wrap or item, as text.' );
		}
		$expected = null;
		if ( isset( $args['expected_count'] ) ) {
			$expected = is_int( $args['expected_count'] ) || is_string( $args['expected_count'] ) || is_float( $args['expected_count'] ) ? filter_var( $args['expected_count'], FILTER_VALIDATE_INT ) : false;
			if ( false === $expected ) {
				throw new \Exception( 'expected_count must be a whole number.' );
			}
		}
		$uid    = is_scalar( $args['uid'] ?? null ) ? trim( (string) $args['uid'] ) : '';
		$before = self::layout( $post );
		if ( '' !== $uid && ! self::has_uid( $before, $uid ) ) {
			throw new Tool_Refusal( 'element_not_found', sprintf( 'No element with that uid on post %d. bebuilder_get_page_outline lists them.', $post->ID ), [ 'post_id' => $post->ID ] );
		}
		$count   = 0;
		$samples = [];
		$from    = [ 0, 0 ]; // Texts the samples come from: with a change, and with only links left alone.
		$image   = $text ? null : self::no_info();
		$after   = $before;
		$parts   = new Hidden_Parts( $before, $args );
		$opened  = '';
		$shared  = self::each_part( $after, $uid, static function ( &$part ) use ( $change, $styles, $text, $parts, &$opened, &$count, &$samples, &$from, &$image ) {
			// The parts bebuilder_get_element hides are held apart: they are not searched, counted or changed.
			$stored = $part['attr'];
			$held   = $parts->hold( $stored, [ Server::bebuilder_settings_as_read( $stored ) ] );
			$new    = self::change_texts( $held, '', $styles, static function ( string $old, string $key, array $at ) use ( $change, $text, $part, $parts, &$count, &$samples, &$from, &$image ) {
				$n      = 0;
				$info   = self::no_info();
				$new    = $change( $old, $key, $n, $info, $at );
				$count += $n;
				$sample = [ 'uid' => (string) ( $part['uid'] ?? '' ), 'setting' => $key ];
				if ( $text ) {
					if ( $n && count( $samples ) < self::MAX_SAMPLES ) {
						$samples[] = $sample + [ 'before' => self::short( $parts->show( $old ), 140, $key ), 'after' => self::short( $parts->show( $new ), 140, $key ) ];
					}
					return $new;
				}
				$image['longer'] += $info['longer'];
				$show             = ( $n || $info['skipped'] ) && $from[ $n ? 0 : 1 ]++ < self::MAX_SAMPLES;
				foreach ( [ 'places', 'skipped' ] as $list ) {
					foreach ( $info[ $list ] as $place => $times ) {
						$image[ $list ][ $place ] = ( $image[ $list ][ $place ] ?? 0 ) + $times;
						if ( $show ) {
							$samples[] = $sample + [ 'path' => self::short( implode( '.', $at['path'] ), 140 ), 'place' => $place, 'matches' => $times, 'skipped' => 'skipped' === $list ];
						}
					}
				}
				return $new;
			} );
			if ( $new === $held ) {
				return;
			}
			$part['attr'] = $parts->release( $new );
			// A value can be hidden because of the words around it: the change may not bring it into view.
			if ( $held !== $stored && $new !== $parts->hold( $part['attr'], [ Server::bebuilder_settings_as_read( $part['attr'] ) ] ) && '' === $opened ) {
				$opened = is_string( $part['uid'] ?? null ) && '' !== $part['uid'] ? $part['uid'] : '?';
			}
		} );
		if ( '' !== $opened ) {
			throw new Tool_Refusal( 'read_is_masked', sprintf( 'This change to element %1$s on post %2$d changes which parts of it are hidden from AI clients, so it could bring a hidden value into view or hide the new text. Nothing was changed. Leave the words next to the hidden value as they are, or make this change in BeBuilder.', esc_html( $opened ), $post->ID ) );
		}
		if ( $image && ! Server::wants_dry_run( $args, false, 'skip_links' ) ) {
			unset( $image['skipped'] );
		}
		return self::finish( $post, $before, $after, $count, $samples, $shared, Server::wants_dry_run( $args ), $expected, $image, $parts );
	}

	/** A text as it reads, so that only the way it is encoded does not count as a difference. */
	private static function reading( $value ) {
		if ( is_array( $value ) ) {
			return array_map( [ __CLASS__, 'reading' ], $value );
		}
		return is_string( $value ) ? (string) preg_replace( [ '~\s+~', '~/>~' ], [ '', '>' ], html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : $value;
	}

	/**
	 * The common end of both replace tools: preview, checks, save, reply.
	 *
	 * @param array|null $image What the image tool found on the page (see no_info(); "skipped" only when links were to be left alone), or null.
	 */
	private static function finish( \WP_Post $post, array $before, array $after, int $count, array $samples, array $shared, bool $dry, $expected, ?array $image, Hidden_Parts $parts ) {
		$struct = [ 'post_id' => $post->ID, 'matches' => $count, 'written' => false, 'samples' => $samples ];
		if ( $shared ) {
			$struct['shared_parts_left_alone'] = self::shared_note( $shared );
		}
		$longer  = $image['longer'] ?? 0;
		$skipped = array_sum( $image['skipped'] ?? [] );
		if ( null !== $image ) {
			$struct['places'] = $image['places'] ? $image['places'] : new \stdClass();
		}
		if ( isset( $image['skipped'] ) ) {
			$struct['links_skipped'] = $skipped;
		}
		if ( $longer ) {
			$struct['other_mentions'] = $longer;
		}
		$ready = $count && $after !== $before ? BeBuilder_Store::prepare( $after, $before ) : null;
		if ( $ready && ! current_user_can( 'unfiltered_html' ) ) {
			$plain = $after;
			BeBuilder_Store::repair_selectors( $plain );
			if ( self::reading( $plain ) !== self::reading( $ready['layout'] ) ) {
				throw new Tool_Refusal( 'not_allowed_for_account', 'One of these texts holds code your account may not save, so saving it would remove that code. Nothing was written. Ask an administrator, or stay inside one element with uid.', [ 'post_id' => $post->ID ] );
			}
		}
		if ( $ready && ! $parts->kept( $after, $ready['layout'] ) ) {
			throw Hidden_Parts::would_change( sprintf( 'the BeBuilder layout of post %d', $post->ID ) );
		}
		$tail = $shared ? ' Shared parts were left alone; change them in the template named in shared_parts_left_alone.' : '';
		if ( $longer ) {
			$tail .= sprintf( ' %d more place(s) hold this address as part of a longer one (other sizes or formats) and were not changed.', $longer );
		}
		if ( $skipped ) {
			$tail .= sprintf( ' %d plain link(s) to this address were left alone (skip_links).', $skipped );
		}
		if ( $dry ) {
			return Envelope::success( sprintf( 'Preview: %1$d match(es) on post %2$d. Nothing was saved.%3$s', $count, $post->ID, $tail ), $struct + [ 'dry_run' => true ] );
		}
		if ( null !== $expected && $expected !== $count ) {
			return Envelope::error( 'expected_count_mismatch', sprintf( 'Expected %1$d match(es) on post %2$d and found %3$d. Nothing was written.', $expected, $post->ID, $count ), $struct + [ 'expected_count' => $expected ] );
		}
		if ( ! $ready ) {
			return Envelope::success( sprintf( $count ? 'The page already reads that way on post %1$d. Nothing was written.%2$s' : 'No match on post %1$d. Nothing was written.%2$s', $post->ID, $tail ), $struct );
		}
		$done  = BeBuilder_Store::save( $post->ID, $ready['layout'], BeBuilder_Store::ITEMS, sprintf( null === $image ? 'Undo the text change on post %d' : 'Undo the image change on post %d', $post->ID ) );
		Post_Write_Hooks::trigger( $post->ID );
		$struct['written']            = true;
		$struct['styles_refreshed']   = $done['refreshed'];
		$struct['selectors_repaired'] = $ready['repaired'];
		if ( $done['warnings'] ) {
			$struct['warnings'] = $done['warnings'];
		}
		return Envelope::success( sprintf( 'Changed %1$d %2$s place(s) on post %3$d.%4$s%5$s', $count, null === $image ? 'text' : 'image', $post->ID, $tail, $done['refreshed'] ? '' : ' Open the page in BeBuilder and save it once so its styles are made again.' ), $struct, $done['undo'] ?? [] );
	}

	private static function clone_page( array $args ) {
		$source = self::page( $args, true, 'source_post_id' );
		$title  = SafeText::field( is_scalar( $args['new_title'] ?? null ) ? (string) $args['new_title'] : '' );
		if ( '' === $title ) {
			throw new \Exception( 'new_title is required.' );
		}
		if ( in_array( $source->post_type, [ 'product', 'product_variation' ], true ) ) {
			throw new \Exception( 'Products carry stock and SKU settings; copy them with Duplicate in WooCommerce > Products.' );
		}
		$refusal = Post_Access::create_refusal( $source->post_type, 'draft' );
		if ( '' !== $refusal ) {
			throw new \Exception( esc_html( $refusal ) );
		}
		$layout = BeBuilder_Store::checked( self::layout( $source ) );
		$full   = current_user_can( 'unfiltered_html' );
		if ( ! $full ) {
			$plain = $layout;
			BeBuilder_Store::repair_selectors( $plain );
			$same = false;
			try {
				$same = BeBuilder_Store::prepare( $layout, [] )['layout'] === $plain && wp_kses_post( $source->post_content ) === $source->post_content && wp_kses_post( $source->post_excerpt ) === $source->post_excerpt;
			} catch ( Tool_Refusal $e ) {
				$same = false;
			}
			if ( ! $same ) {
				throw new Tool_Refusal( 'not_allowed_for_account', 'This page holds code your account may not save, so a copy would lose it. Ask an administrator to copy the page.' );
			}
		}
		$uids    = [];
		$renamed = [];
		BeBuilder_Store::walk( $layout, static function ( &$part ) use ( &$uids, &$renamed ) {
			do {
				$uid = substr( bin2hex( random_bytes( 5 ) ), 0, 9 );
			} while ( isset( $uids[ $uid ] ) );
			$uids[ $uid ] = true;
			if ( is_string( $part['uid'] ?? null ) ) {
				$renamed[ $part['uid'] ] = $uid;
			}
			$part['uid'] = $uid;
		} );
		// Styles and links that name an element of the page name the copied one.
		$rename = static function ( $value ) use ( &$rename, $renamed ) {
			if ( is_array( $value ) ) {
				return array_map( $rename, $value );
			}
			return is_string( $value ) ? (string) preg_replace_callback( '/(mcb-(?:item|wrap|section)-|(?<![A-Za-z0-9])#)([A-Za-z0-9_-]+)|(?<![A-Za-z0-9_-])([a-f0-9]{9})(?![A-Za-z0-9_-])/', static function ( $m ) use ( $renamed ) {
				$old = '' !== ( $m[3] ?? '' ) ? $m[3] : $m[2];
				return isset( $renamed[ $old ] ) ? $m[1] . $renamed[ $old ] : $m[0];
			}, $value ) : $value;
		};
		BeBuilder_Store::walk( $layout, static function ( &$part ) use ( $rename ) {
			if ( isset( $part['attr'] ) ) {
				$part['attr'] = $rename( $part['attr'] );
			}
		} );
		$new_id = wp_insert_post( wp_slash( [
			'post_title'     => $title,
			'post_status'    => 'draft',
			'post_type'      => $source->post_type,
			'post_author'    => get_current_user_id(),
			'post_content'   => $source->post_content,
			'post_excerpt'   => $source->post_excerpt,
			'post_parent'    => (int) $source->post_parent,
			'menu_order'     => (int) $source->menu_order,
			'post_password'  => $source->post_password,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
		] ), true );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( esc_html( $new_id->get_error_message() ) );
		}
		$new_id  = (int) $new_id;
		$skipped = [];
		try {
			foreach ( (array) get_post_meta( $source->ID ) as $key => $rows ) {
				$own = preg_match( '/^mfn[-_]/', (string) $key ) && ! preg_match( self::NOT_COPIED, (string) $key );
				if ( ! $own && ! in_array( $key, [ '_wp_page_template', '_thumbnail_id' ], true ) ) {
					continue;
				}
				foreach ( get_post_meta( $source->ID, $key, false ) as $row ) {
					if ( $full || ! is_string( $row ) || wp_kses_post( $row ) === $row ) {
						add_post_meta( $new_id, $key, wp_slash( $own ? $rename( $row ) : $row ) );
					} else {
						$skipped[ $key ] = true;
					}
				}
			}
			$saved = BeBuilder_Store::save( $new_id, $layout, BeBuilder_Store::ITEMS, '', false );
		} catch ( \Throwable $e ) {
			wp_delete_post( $new_id, true );
			throw $e;
		}
		Post_Write_Hooks::trigger( $new_id );
		$undo = Undo_Store::store( [
			'op'           => 'bebuilder_clone_page',
			'summary'      => sprintf( 'Delete cloned %s %d ("%s")', $source->post_type, $new_id, Change_View::clean_label( $title ) ),
			'target'       => [ 'new_post_id' => $new_id, 'post_type' => $source->post_type ],
			'pre_op_state' => [ 'created_post_id' => $new_id, 'created_fingerprint' => Elementor::created_fingerprint( $new_id ) ],
		] );
		$struct = [
			'source_post_id'   => $source->ID,
			'new_post_id'      => $new_id,
			'status'           => 'draft',
			'parts'            => count( $uids ),
			'styles_refreshed' => $saved['refreshed'],
			'edit_url'         => admin_url( 'post.php?post=' . $new_id . '&action=edit' ),
		];
		if ( $skipped ) {
			$saved['warnings'][] = 'These page options hold code your account may not save and were not copied: ' . implode( ', ', array_keys( $skipped ) ) . '.';
		}
		if ( $saved['warnings'] ) {
			$struct['warnings'] = $saved['warnings'];
		}
		return Envelope::success( sprintf( 'Copied post %1$d to a new draft, post %2$d.%3$s', $source->ID, $new_id, $saved['refreshed'] ? '' : ' Open the copy in BeBuilder and save it once so its styles are made.' ), $struct, $undo );
	}
}
