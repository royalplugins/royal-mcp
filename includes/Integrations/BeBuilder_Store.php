<?php
namespace Royal_MCP\Integrations;

use Royal_MCP\MCP\Support\Builder_Safety;
use Royal_MCP\MCP\Support\Tool_Refusal;
use Royal_MCP\MCP\Undo_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and saves BeBuilder pages (BeTheme): sections hold wraps, wraps hold items,
 * and each of them keeps its settings in "attr". Every write to a page goes through save().
 */
class BeBuilder_Store {

	const ITEMS   = 'mfn-page-items';
	const PREVIEW = 'mfn-builder-preview';
	const SEO     = 'mfn-page-items-seo';

	/** The editor's own copy of the last save; it is made again on the next one. */
	const EDITOR_COPY = 'mfn-page-object';

	const UNDO_OP   = 'bebuilder_save_layout';
	const MAX_BYTES = 16777216;
	const MAX_DEPTH = 40;
	const MAX_PARTS = 5000;

	/** Whether BeTheme, or a child theme of it, runs this site. */
	public static function is_active(): bool {
		return ( function_exists( 'mfn_opts_get' ) && class_exists( '\Mfn_Builder_Helper' ) ) || 'betheme' === get_template();
	}

	public static function is_layout_key( $key ): bool {
		return self::ITEMS === $key || self::PREVIEW === $key;
	}

	/** Every meta key this class writes. */
	const OWN_KEYS = [ self::ITEMS, self::PREVIEW, self::SEO, self::EDITOR_COPY ];

	/* ---------------------------------------------------------------- reading */

	/**
	 * A stored layout as a list of sections; [] when the page has none.
	 *
	 * @throws Tool_Refusal When something is stored that cannot be read.
	 */
	public static function read( int $post_id, string $key = self::ITEMS ): array {
		$raw = get_post_meta( $post_id, $key, true );
		if ( '' === $raw || [] === $raw || null === $raw || false === $raw ) {
			return [];
		}
		$layout = self::decode( $raw );
		if ( null === $layout ) {
			throw new Tool_Refusal( 'layout_unreadable', sprintf( 'The BeBuilder layout of post %d cannot be read, so nothing was done with it. Open the page in BeBuilder and save it once, then try again.', (int) $post_id ), [ 'post_id' => $post_id ] );
		}
		return $layout;
	}

	/** Either stored form as an array, or null. Objects are never created. */
	public static function decode( $raw ) {
		if ( is_string( $raw ) ) {
			if ( strlen( $raw ) > 2 * self::MAX_BYTES ) {
				return null;
			}
			$plain = base64_decode( trim( $raw ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- BeBuilder's own storage form
			if ( false === $plain || 0 !== strpos( $plain, 'a:' ) ) {
				return null;
			}
			$raw = @unserialize( $plain, [ 'allowed_classes' => false, 'max_depth' => self::MAX_DEPTH ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- BeBuilder's own storage form, without classes
		}
		return is_array( $raw ) && self::is_plain( $raw ) ? $raw : null;
	}

	/** Only arrays and simple values, not nested too deep. */
	private static function is_plain( $value, int $depth = 0 ): bool {
		if ( ! is_array( $value ) ) {
			return null === $value || is_scalar( $value );
		}
		if ( $depth > self::MAX_DEPTH ) {
			return false;
		}
		foreach ( $value as $v ) {
			if ( ! self::is_plain( $v, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	/** Whether a layout still has items outside wraps, or settings under "fields". */
	public static function is_old_format( array $layout ): bool {
		foreach ( $layout as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			if ( ! isset( $section['wraps'] ) && ! empty( $section['items'] ) ) {
				return true;
			}
			foreach ( is_array( $section['wraps'] ?? null ) ? $section['wraps'] : [] as $wrap ) {
				foreach ( is_array( $wrap ) && is_array( $wrap['items'] ?? null ) ? $wrap['items'] : [] as $item ) {
					if ( is_array( $item ) && ! isset( $item['attr'] ) && isset( $item['fields'] ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Calls $fn( array &$part, string $kind, string $parent_uid ) for each section, wrap and item.
	 * $kind is "section", "wrap" or "item"; a wrap inside a wrap counts as "wrap".
	 */
	public static function walk( array &$layout, callable $fn ): void {
		foreach ( $layout as &$section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$fn( $section, 'section', '' );
			if ( isset( $section['wraps'] ) && is_array( $section['wraps'] ) ) {
				self::walk_parts( $section['wraps'], 'wrap', (string) ( $section['uid'] ?? '' ), $fn, 0 );
			}
		}
	}

	private static function walk_parts( array &$parts, string $kind, string $parent, callable $fn, int $depth ): void {
		foreach ( $parts as &$part ) {
			if ( ! is_array( $part ) || $depth > self::MAX_DEPTH ) {
				continue;
			}
			$here = 'wrap' === $kind || ! empty( $part['item_is_wrap'] ) ? 'wrap' : 'item';
			$fn( $part, $here, $parent );
			if ( 'wrap' === $here && isset( $part['items'] ) && is_array( $part['items'] ) ) {
				self::walk_parts( $part['items'], 'item', (string) ( $part['uid'] ?? '' ), $fn, $depth + 1 );
			}
		}
	}

	/* --------------------------------------------------------------- checking */

	/**
	 * What a client sent, as a layout this account may save.
	 *
	 * @param mixed $sent    A list of sections, or the same list as JSON text.
	 * @param array $current The layout stored now: its own values may stay as they are.
	 * @return array{layout:array,repaired:int} The layout, and how many style selectors were put right.
	 * @throws Tool_Refusal
	 */
	public static function prepare( $sent, array $current ): array {
		if ( is_string( $sent ) ) {
			$first = ltrim( $sent );
			$sent  = '' !== $first && in_array( $first[0], [ '[', '{' ], true ) ? json_decode( $sent, true, self::MAX_DEPTH ) : null;
			if ( ! is_array( $sent ) ) {
				throw new Tool_Refusal( 'invalid_layout', 'A BeBuilder layout is a list of sections (JSON array). Encoded or serialized text is not accepted. Read the current layout with wp_get_post_meta and send the changed list back.' );
			}
		} elseif ( is_object( $sent ) || ( is_array( $sent ) && ! self::is_plain( $sent ) ) ) {
			$sent = json_decode( (string) wp_json_encode( $sent, JSON_PRESERVE_ZERO_FRACTION ), true, 2 * self::MAX_DEPTH );
		}
		if ( ! is_array( $sent ) || ! $sent ) {
			throw new Tool_Refusal( 'invalid_layout', 'A BeBuilder layout is a list with at least one section. To empty the page, remove the key with wp_delete_post_meta.' );
		}
		$layout   = self::checked( $sent );
		$repaired = self::repair_selectors( $layout );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$layout = self::filtered( $layout, $current );
		}
		return [ 'layout' => $layout, 'repaired' => $repaired ];
	}

	/** The layout with plain lists, or a refusal naming the place that is wrong. */
	public static function checked( array $layout ): array {
		if ( ! self::is_plain( $layout ) || strlen( (string) wp_json_encode( $layout ) ) > self::MAX_BYTES ) {
			throw new Tool_Refusal( 'invalid_layout', 'This BeBuilder layout is nested too deep or too large to save.' );
		}
		if ( self::is_old_format( $layout ) ) {
			throw new Tool_Refusal( 'old_layout_format', 'This layout is in an older BeBuilder format. Open the page in BeBuilder and save it once, then read it again and repeat the change.' );
		}
		$left   = self::MAX_PARTS;
		$layout = self::checked_parts( $layout, 'section', 'section', $left );
		return $layout;
	}

	private static function checked_parts( array $parts, string $kind, string $path, int &$left ): array {
		foreach ( array_keys( $parts ) as $k ) {
			if ( ! is_int( $k ) ) {
				throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: %s must be a list.', esc_html( $path ) ) );
			}
		}
		$out = [];
		foreach ( array_values( $parts ) as $i => $part ) {
			$here = $path . ' ' . ( $i + 1 );
			if ( --$left < 0 ) {
				throw new Tool_Refusal( 'invalid_layout', 'This BeBuilder layout has too many parts to save.' );
			}
			// BeBuilder keeps an empty text where a global wrap has not been drawn yet.
			if ( '' === $part && 'wrap' === $kind ) {
				$out[] = $part;
				continue;
			}
			if ( ! is_array( $part ) ) {
				throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: %s is not an object.', esc_html( $here ) ) );
			}
			if ( ! is_string( $part['uid'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $part['uid'] ) ) {
				throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: %s needs a "uid" of letters, digits, "-" and "_".', esc_html( $here ) ) );
			}
			if ( isset( $part['attr'] ) && ! is_array( $part['attr'] ) && '' !== $part['attr'] ) {
				throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: "attr" of %s must be an object.', esc_html( $here ) ) );
			}
			$is_wrap = 'wrap' === $kind || ( 'item' === $kind && ! empty( $part['item_is_wrap'] ) );
			if ( 'item' === $kind && ! $is_wrap && ( ! is_string( $part['type'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $part['type'] ) ) ) {
				throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: %s needs a "type".', esc_html( $here ) ) );
			}
			$list = 'section' === $kind ? 'wraps' : 'items';
			if ( ( 'section' === $kind || $is_wrap ) && isset( $part[ $list ] ) && '' !== $part[ $list ] ) {
				if ( ! is_array( $part[ $list ] ) ) {
					throw new Tool_Refusal( 'invalid_layout', sprintf( 'Not a BeBuilder layout: "%s" of %s must be a list.', $list, esc_html( $here ) ) );
				}
				$part[ $list ] = self::checked_parts( $part[ $list ], 'section' === $kind ? 'wrap' : 'item', $here . ' > ' . ( 'section' === $kind ? 'wrap' : 'item' ), $left );
			}
			$out[] = $part;
		}
		return $out;
	}

	/** Whether a setting is a style: a selector with the value it gets. */
	private static function is_style( $value ): bool {
		return is_array( $value ) && isset( $value['selector'] ) && ( array_key_exists( 'val', $value ) || isset( $value['style'] ) );
	}

	/** Puts ">" back where a selector holds it as an HTML entity. Returns how many selectors changed. */
	public static function repair_selectors( array &$node ): int {
		$n = 0;
		if ( self::is_style( $node ) && is_string( $node['selector'] ) ) {
			$fixed = (string) preg_replace( '/&(?:amp;)*(?:gt|#0*62|#x0*3e);/i', '>', $node['selector'] );
			if ( $fixed !== $node['selector'] ) {
				$node['selector'] = $fixed;
				$n++;
			}
		}
		foreach ( $node as &$v ) {
			if ( is_array( $v ) ) {
				$n += self::repair_selectors( $v );
			}
		}
		return $n;
	}

	/* ------------------------------------------- accounts without unfiltered_html */

	/** Settings printed as a block of HTML. */
	const HTML_SETTING = '/(?:^|_)(?:content|text|description|desc|quote)(?:_?\d+)?$/i';

	/** Attribute names a browser runs as script. */
	const EVENTS = '/(?<![a-z0-9-])on(?:abort|after[a-z]+|animation[a-z]+|auxclick|before[a-z]+|begin|blur|cancel|canplay[a-z]*|encrypted|waitingforkey|change|click|close|command|content[a-z]+|contextmenu|copy|cuechange|cut|dblclick|drag[a-z]*|drop|durationchange|emptied|end|ended|error|focus[a-z]*|formdata|fullscreen[a-z]+|gesture[a-z]+|gotpointercapture|hashchange|input|invalid|key(?:down|press|up)|languagechange|load[a-z]*|lostpointercapture|message[a-z]*|mouse[a-z]+|mousewheel|offline|online|page[a-z]+|paste|pause|play|playing|pointer[a-z]+|popstate|progress|ratechange|rejectionhandled|repeat|reset|resize|scroll[a-z]*|search|securitypolicyviolation|seek[a-z]+|select[a-z]*|show|slotchange|stalled|start|storage|submit|suspend|timeupdate|toggle|touch[a-z]+|transition[a-z]+|unhandledrejection|unload|volumechange|waiting|webkit[a-z]+|wheel)\s*=/i';

	/** New values pass this account's HTML rules; a value this element already has under the same name stays. */
	private static function filtered( array $layout, array $current ): array {
		$known = [];
		self::walk( $current, static function ( &$part ) use ( &$known ) {
			$uid = is_string( $part['uid'] ?? null ) ? $part['uid'] : '';
			if ( '' !== $uid && ! isset( $known[ $uid ] ) ) {
				$known[ $uid ] = $part;
			}
		} );
		self::walk( $layout, static function ( &$part, $kind ) use ( $known ) {
			$old = $known[ $part['uid'] ] ?? [];
			// The same settings in another kind of element are not the same content.
			if ( ( $old['type'] ?? null ) !== ( $part['type'] ?? null ) ) {
				$old = [];
			}
			$skip = 'section' === $kind ? 'wraps' : ( 'wrap' === $kind ? 'items' : '' );
			$own  = $old;
			if ( '' !== $skip && is_array( $own[ $skip ] ?? null ) ) {
				unset( $own[ $skip ] );
			}
			$has = [];
			self::collect( $own, '', '', $has );
			foreach ( $part as $k => $v ) {
				// The parts below this one get their own turn; the same name anywhere else is a setting.
				if ( is_array( $v ) && $k === $skip ) {
					continue;
				}
				$part[ $k ] = self::filtered_value( $v, (string) $k, '', $has, $part['uid'] );
			}
		} );
		return $layout;
	}

	/** How a value is printed: "" for HTML, "style" inside a stylesheet, "image" inside url(). */
	private static function place( array $value, string $key, string $place ): string {
		if ( ! self::is_style( $value ) ) {
			return $place;
		}
		return preg_match( '/image|mask/i', $key . ' ' . ( is_string( $value['style'] ?? null ) ? $value['style'] : '' ) ) ? 'image' : 'style';
	}

	/** Every text an element holds now, by place and setting name, and every setting name. */
	private static function collect( $value, string $key, string $place, array &$has ): void {
		if ( ! is_array( $value ) ) {
			if ( is_string( $value ) ) {
				$has[ $place . '|' . $key ][ $value ] = true;
			}
			return;
		}
		$place = self::place( $value, $key, $place );
		foreach ( $value as $k => $v ) {
			$has['names'][ (string) $k ] = true;
			self::collect( $v, is_int( $k ) ? $key : (string) $k, $place, $has );
		}
	}

	private static function filtered_value( $value, string $key, string $place, array $has, string $uid ) {
		if ( ! isset( $has['names'][ $key ] ) && preg_match( '~[<>"\'{};\\\\/=\x00-\x1f]~', (string) preg_replace( '/\{[a-z0-9_.]+\}/i', '', $key ) ) ) {
			throw self::not_allowed( $uid, $key, 'a setting name with characters that are not allowed' );
		}
		if ( preg_match( self::EVENTS, $key . '=' ) && '' !== $value && [] !== $value ) {
			$old = $has[ '|' . $key ] ?? [];
			if ( ! is_string( $value ) || ! isset( $old[ $value ] ) ) {
				throw self::not_allowed( $uid, $key, 'a script event' );
			}
		}
		if ( is_array( $value ) ) {
			$place = self::place( $value, $key, $place );
			foreach ( $value as $k => $v ) {
				if ( is_int( $k ) ) {
					$value[ $k ] = self::filtered_value( $v, $key, $place, [ 'names' => [ $key => true ] ] + $has, $uid );
				} else {
					$value[ $k ] = self::filtered_value( $v, $k, $place, $has, $uid );
				}
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value || isset( $has[ $place . '|' . $key ][ $value ] ) ) {
			return $value;
		}
		if ( '' !== $place || 0 === strpos( $key, 'css_' ) || 'used_fonts' === $key ) {
			self::assert_style( $value, $key, $place, $uid );
			return $value;
		}
		if ( 'custom_css' === $key ) {
			if ( preg_match( '~[<>{}"\\\\]|/\*|expression\(|&(?:quot|lt|gt|#)~i', $value ) ) {
				throw self::not_allowed( $uid, $key, 'a style with characters that could end it early (put font names in single quotes)' );
			}
			return $value;
		}
		$plain = $value;
		for ( $i = 0; $i < 3; $i++ ) {
			$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( preg_match( '/(?:^|_)tag$/', $key ) ) {
			if ( ! preg_match( '/^(?:h[1-6]|p|p\.lead|div|span|section|article|header|footer|nav|main|aside|figure|figcaption|blockquote|strong|em|b|i|small|a|ul|ol|li)$/iD', $value ) ) {
				throw self::not_allowed( $uid, $key, 'a tag name that is not allowed' );
			}
			return $value;
		}
		$block = (bool) preg_match( self::HTML_SETTING, $key );
		$words = $block || self::is_text_setting( $key );
		$clean = $words && false !== strpos( $value, '<' ) ? wp_kses_post( $value ) : $value;
		$seen  = $words ? html_entity_decode( $clean, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $plain;
		if ( preg_match( self::EVENTS, $seen ) ) {
			throw self::not_allowed( $uid, $key, 'a script event' );
		}
		if ( ! $words ) {
			// Addresses, names, classes and numbers: printed inside tags as they are.
			if ( preg_match( '~^(?:javascript|vbscript|livescript):|^data:(?!image/(?:png|jpe?g|gif|webp|avif)[;,])~i', (string) preg_replace( '/[\x00-\x20\x7f]+/', '', $plain ) ) ) {
				throw self::not_allowed( $uid, $key, 'a script address' );
			}
			if ( preg_match( '/^(?:lat|lng|latlng|zoom)$/i', $key ) && ! preg_match( '/^[\d\s.,+-]*$|^\{[a-z_]+(?::[A-Za-z0-9_-]+)?\}$/iD', $value ) ) {
				throw self::not_allowed( $uid, $key, 'a map position that is not a number' );
			}
			if ( preg_match( '/["<>`]|\'(?:[^\']*[\s\/])?[a-z][a-z0-9:_-]*\s*=|(?:^|[\s\/\'])on[a-z]{3,}\s*=/i', $plain ) ) {
				throw self::not_allowed( $uid, $key, 'quotes or HTML in a setting that is not text' );
			}
			return $value;
		}
		if ( ! $block ) {
			// Titles and labels are also printed inside a tag, where a quote ends the attribute.
			$text = (string) preg_replace( '/<[^<>]*>/', ' ', $seen );
			// A quote in the words is stored as an entity there: it reads the same and ends nothing.
			if ( preg_match( '/["\'`][^"\'`]*?[\s\/"\'`][a-z][a-z0-9:_-]*\s*=/i', $text ) ) {
				$clean = (string) preg_replace_callback( '/<[^<>]*>|["\'`]/', static function ( $m ) {
					return [ '"' => '&quot;', "'" => '&#039;', '`' => '&#096;' ][ $m[0] ] ?? $m[0];
				}, $clean );
			}
			$bad = false;
			if ( preg_match_all( '/=\s*(?:"([^"]*)"|\'([^\']*)\')/', $seen, $m ) ) {
				$bad = preg_match( '/(?:^|\s)[a-z][a-z0-9:_-]*\s*=/im', implode( "\n", array_merge( $m[1], $m[2] ) ) );
			}
			if ( $bad ) {
				throw self::not_allowed( $uid, $key, 'text that would add an attribute to an HTML tag' );
			}
		}
		return $clean;
	}

	/** Refuses a style value that could end its rule, its declaration or the attribute it is printed in. */
	private static function assert_style( string $value, string $key, string $place, string $uid ): void {
		if ( 'image' === $place && preg_match( '~^data:image/(?:png|jpe?g|gif|webp|avif);base64,[A-Za-z0-9+/=]+$~iD', $value ) ) {
			return;
		}
		$rest = $value;
		if ( 'selector' !== $key && 'style' !== $key ) {
			$rest = (string) preg_replace( '/\{(?:[a-z_]+|(?:postmeta|termmeta|usermeta|user|author|option|acf|image|featured_image|date|modified|terms|categories|price|title|content|excerpt|permalink):[A-Za-z0-9_-]+)\}/', '', $rest );
		}
		$bad = '~[{}<;\\\\]|/\*|expression\(|[\x00-\x08\x0a-\x1f]|&(?:quot|lt|#)~i';
		if ( preg_match( $bad, $rest ) || ( 'selector' !== $key && false !== strpos( $rest, '"' ) )
			|| ( 'image' === $place && ! in_array( $key, [ 'selector', 'style' ], true ) && preg_match( '/[\s\'()]/', $rest ) ) ) {
			throw self::not_allowed( $uid, $key, 'a style with characters that could end it early (put font names in single quotes)' );
		}
	}

	private static function not_allowed( string $uid, string $key, string $what ): Tool_Refusal {
		return new Tool_Refusal( 'not_allowed_for_account', sprintf( 'Your account may not save %1$s: setting "%2$s" of element %3$s. Nothing was written.', $what, esc_html( mb_substr( wp_strip_all_tags( $key ), 0, 60 ) ), esc_html( $uid ) ), [ 'uid' => $uid ] );
	}

	/* ----------------------------------------------------------------- saving */

	/** Refuses while someone has the page open: their next save would undo this one. */
	public static function assert_not_open( int $post_id, string $what = 'change' ): void {
		$session = Builder_Safety::detect_active_editor_session( $post_id );
		if ( ! empty( $session['active'] ) ) {
			throw new Tool_Refusal( 'builder_session_active', sprintf( 'Post %1$d is open in an editor right now, and its next save would overwrite this %2$s. Nothing was changed. Close the editor and try again; the lock ends by itself about %3$d seconds after that.', $post_id, $what, (int) $session['window_seconds'] ), [ 'post_id' => $post_id ] );
		}
	}

	/** The form this site stores layouts in. */
	private static function encode( array $layout ) {
		if ( function_exists( 'mfn_opts_get' ) && 'encode' === mfn_opts_get( 'builder-storage' ) ) {
			return base64_encode( serialize( $layout ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- BeBuilder's own storage form
		}
		return $layout;
	}

	/** Fingerprint of the page options set in BeTheme, without what the theme makes itself. */
	public static function options_fingerprint( int $post_id ): string {
		$all = (array) get_post_meta( $post_id );
		foreach ( array_keys( $all ) as $k ) {
			if ( ! in_array( $k, [ '_thumbnail_id', '_wp_page_template' ], true ) && ( ! preg_match( '/^mfn[-_]/', (string) $k ) || preg_match( '/revision|local-style|page-items|page-object|page-fonts|builder-preview|autosave/i', (string) $k ) ) ) {
				unset( $all[ $k ] );
			}
		}
		ksort( $all );
		return hash( 'sha256', (string) wp_json_encode( $all, JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}

	/** Fingerprint of what is stored now under the layout keys. */
	public static function fingerprint( int $post_id ): string {
		return hash( 'sha256', (string) wp_json_encode( [ get_post_meta( $post_id, self::ITEMS, false ), get_post_meta( $post_id, self::PREVIEW, false ) ], JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}

	/**
	 * Saves a checked layout with its preview copy, search text and styles.
	 *
	 * @param string $key     ITEMS for the page itself, PREVIEW for the preview only.
	 * @param string $summary What the undo list says.
	 * @param bool   $with_undo False when the caller keeps its own undo.
	 * @return array{layout:array,refreshed:bool,undo:?array,warnings:string[]}
	 * @throws Tool_Refusal
	 */
	public static function save( int $post_id, array $layout, string $key, string $summary, bool $with_undo = true ): array {
		$layout = self::checked( $layout );
		self::assert_not_open( $post_id );
		$keys  = self::keys( $key );
		$prior = self::raw_rows( $post_id, $keys );
		$state = [];
		$undo  = $with_undo ? self::keep( $post_id, $key, $prior, $summary, $state ) : [];
		foreach ( $keys as $k ) {
			if ( self::SEO !== $k ) {
				update_post_meta( $post_id, $k, wp_slash( self::encode( $layout ) ) );
			}
		}
		wp_cache_delete( $post_id, 'post_meta' );
		if ( self::decode( get_post_meta( $post_id, $key, true ) ) !== $layout ) {
			$back = self::put_back( $post_id, $prior );
			if ( $back && $undo ) {
				Undo_Store::delete( $undo['token'] );
			}
			throw new Tool_Refusal( 'write_not_saved', sprintf( $back ? 'The layout of post %d did not come back from the database as it was sent, so the earlier one was put back.' : 'The layout of post %d did not come back from the database as it was sent, and the earlier one could not be put back completely. Check the page in BeBuilder; the undo list keeps the earlier version.', $post_id ), [ 'post_id' => $post_id ] );
		}
		$out = [ 'layout' => $layout, 'warnings' => [], 'undo' => null ];
		if ( self::ITEMS === $key ) {
			$old  = array_map( static function ( $k ) use ( $prior ) {
				$row = $prior[ $k ][0] ?? '';
				return self::decode( is_serialized( $row ) ? @unserialize( $row, [ 'allowed_classes' => false ] ) : $row ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a stored field value, without classes
			}, [ self::ITEMS, self::PREVIEW ] );
			if ( $old[1] && $old[0] !== $old[1] ) {
				$out['warnings'][] = 'The page had a different version saved as preview; the preview now shows this version. Undo brings both back.';
			}
			if ( self::decode( get_post_meta( $post_id, self::PREVIEW, true ) ) !== $layout ) {
				$out['warnings'][] = 'The page is saved, but its preview copy could not be updated and still shows the earlier version.';
			}
			$text = self::search_text( $layout );
			if ( '' !== $text ) {
				update_post_meta( $post_id, self::SEO, wp_slash( $text ) );
			} else {
				delete_post_meta( $post_id, self::SEO );
			}
			delete_post_meta( $post_id, self::EDITOR_COPY );
		}
		$out['refreshed'] = self::refresh( $post_id, $layout, $key );
		if ( ! $out['refreshed'] ) {
			$out['warnings'][] = 'The page content is saved, but its styles could not be made again from here. Open the page in BeBuilder and save it once so new or changed styles show.';
		}
		if ( ! $with_undo ) {
			return $out;
		}
		if ( $undo ) {
			$kept        = self::mark_written( $undo, $state, $post_id, $key, $summary );
			$out['undo'] = $kept ? $kept : null;
			if ( ! $kept ) {
				$out['warnings'][] = 'The earlier layout could not be kept for undo.';
			} elseif ( ! empty( $kept['needs_force'] ) ) {
				$out['warnings'][] = 'What the page looks like after this change could not be recorded, so its undo works only with force: true and would also remove later edits.';
			}
		} else {
			$out['warnings'][] = 'The earlier layout is too large to keep for undo.';
		}
		return $out;
	}

	/** The fields one write covers. */
	private static function keys( string $key ): array {
		return self::PREVIEW === $key ? [ self::PREVIEW ] : [ self::ITEMS, self::PREVIEW, self::SEO ];
	}

	/** The rows as they stand in the database, key => list of texts. */
	private static function raw_rows( int $post_id, array $keys ): array {
		global $wpdb;
		$out = [];
		foreach ( $keys as $k ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the stored values as saved, for the undo
			$out[ $k ] = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC", $post_id, $k ) );
		}
		return $out;
	}

	/** Keeps the earlier rows for undo before anything is written. [] when they are too large. */
	private static function keep( int $post_id, string $key, array $prior, string $summary, array &$state ): array {
		$state = [
			'raw_rows' => array_map( static function ( $rows ) {
				return array_map( 'base64_encode', $rows );
			}, $prior ),
			'written'  => '',
		];
		return Undo_Store::fits( $state ) ? Undo_Store::store( [
			'op'           => self::UNDO_OP,
			'summary'      => $summary,
			'target'       => [ 'post_id' => $post_id, 'meta_key' => $key ],
			'pre_op_state' => $state,
		] ) : [];
	}

	/**
	 * Adds what the page looks like after the write, so an undo can tell later edits. A record too large for
	 * one row cannot be changed in place, so a complete one is stored and takes its place.
	 *
	 * When that cannot be stored either, the first record stays: it puts the page back with force only,
	 * and its details say so.
	 *
	 * @return array Undo details to hand out, or [] when no record is left.
	 */
	private static function mark_written( array $undo, array $state, int $post_id, string $key, string $summary ): array {
		$full = [ 'written' => self::fingerprint( $post_id ) ] + $state;
		if ( Undo_Store::narrow( $undo['token'], $state, [ 'pre_op_state' => $full ] ) ) {
			return $undo;
		}
		$whole = Undo_Store::store( [
			'op'           => self::UNDO_OP,
			'summary'      => $summary,
			'target'       => [ 'post_id' => $post_id, 'meta_key' => $key ],
			'pre_op_state' => $full,
		] );
		if ( ! $whole ) {
			if ( null === Undo_Store::read( $undo['token'] ) ) {
				return [];
			}
			$undo['summary']    .= ' (needs force: true)';
			$undo['needs_force'] = true;
			return $undo;
		}
		Undo_Store::delete( $undo['token'] );
		return $whole;
	}

	/**
	 * Removes the layout (or only the preview) with the copies made from it.
	 *
	 * @return array Undo details, or [] when the layout could not be kept.
	 * @throws Tool_Refusal
	 */
	public static function remove( int $post_id, string $key ): array {
		self::assert_not_open( $post_id );
		$state   = [];
		$summary = sprintf( 'Put back the BeBuilder layout of post %d', $post_id );
		$undo    = self::keep( $post_id, $key, self::raw_rows( $post_id, self::keys( $key ) ), $summary, $state );
		foreach ( self::keys( $key ) as $k ) {
			delete_post_meta( $post_id, $k );
		}
		if ( self::ITEMS === $key ) {
			delete_post_meta( $post_id, self::EDITOR_COPY );
		}
		wp_cache_delete( $post_id, 'post_meta' );
		return $undo ? self::mark_written( $undo, $state, $post_id, $key, $summary ) : $undo;
	}

	/** Stored rows from an undo snapshot, or null. */
	private static function kept_rows( array $pre ) {
		if ( ! is_array( $pre['raw_rows'] ?? null ) ) {
			return null;
		}
		$out = [];
		foreach ( array_intersect_key( $pre['raw_rows'], array_flip( [ self::ITEMS, self::PREVIEW, self::SEO ] ) ) as $k => $rows ) {
			$out[ $k ] = array_map( static function ( $row ) {
				return (string) base64_decode( (string) $row, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- written by keep()
			}, array_values( (array) $rows ) );
		}
		return $out ? $out : null;
	}

	/** The earlier values from an undo snapshot, for showing them; or null. */
	public static function prior_rows( array $pre ) {
		$kept = self::kept_rows( $pre );
		return null === $kept ? null : array_map( static function ( $rows ) {
			return array_map( static function ( $row ) {
				return is_serialized( $row ) ? @unserialize( $row, [ 'allowed_classes' => false ] ) : $row; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a stored field value, without classes
			}, $rows );
		}, $kept );
	}

	/** Puts stored rows back exactly, each one in place. Whether they all stand there afterwards. */
	private static function put_back( int $post_id, array $prior ): bool {
		global $wpdb;
		foreach ( $prior as $key => $rows ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact rows, which the field functions would change
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC", $post_id, $key ) );
			foreach ( $rows as $i => $row ) {
				if ( isset( $ids[ $i ] ) ) {
					$wpdb->update( $wpdb->postmeta, [ 'meta_value' => $row ], [ 'meta_id' => (int) $ids[ $i ] ], [ '%s' ], [ '%d' ] );
				} else {
					$wpdb->insert( $wpdb->postmeta, [ 'post_id' => $post_id, 'meta_key' => $key, 'meta_value' => $row ], [ '%d', '%s', '%s' ] );
				}
			}
			foreach ( array_slice( $ids, count( $rows ) ) as $id ) {
				$wpdb->delete( $wpdb->postmeta, [ 'meta_id' => (int) $id ], [ '%d' ] );
			}
			// phpcs:enable
		}
		wp_cache_delete( $post_id, 'post_meta' );
		return self::raw_rows( $post_id, array_keys( $prior ) ) === $prior;
	}

	/**
	 * Undoes one save.
	 *
	 * @throws Tool_Refusal|\Exception
	 */
	public static function undo( array $snapshot, bool $force ): array {
		$post_id = (int) ( $snapshot['target']['post_id'] ?? 0 );
		$key     = (string) ( $snapshot['target']['meta_key'] ?? self::ITEMS );
		$prior   = self::kept_rows( (array) ( $snapshot['pre_op_state'] ?? [] ) );
		if ( $post_id <= 0 || ! get_post( $post_id ) || ! $prior ) {
			throw new \Exception( 'There is nothing to put back: the page or its earlier layout is gone.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required to undo this operation.' );
		}
		if ( ! $force ) {
			self::assert_not_open( $post_id, 'undo' );
			$written = (string) ( $snapshot['pre_op_state']['written'] ?? '' );
			if ( '' === $written ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'edited_since_write: what post %d looked like after this operation was not recorded, so later edits cannot be ruled out and undoing it would remove them. The undo token stays valid: undo again with force: true to restore the earlier version anyway.', $post_id ), [ 'post_id' => $post_id ] );
			}
			if ( ! hash_equals( $written, self::fingerprint( $post_id ) ) ) {
				throw new Tool_Refusal( 'edited_since_write', sprintf( 'edited_since_write: post %d has been edited since this operation, so undoing it would also remove those later edits. The undo token stays valid: undo again with force: true to restore the earlier version anyway.', $post_id ), [ 'post_id' => $post_id ] );
			}
		}
		if ( ! self::put_back( $post_id, $prior ) ) {
			throw new Tool_Refusal( 'undo_not_complete', sprintf( 'The earlier layout of post %d could not be put back completely. The undo token stays valid: try again, with force: true if it says the page was edited.', $post_id ), [ 'post_id' => $post_id ] );
		}
		if ( self::ITEMS === $key ) {
			delete_post_meta( $post_id, self::EDITOR_COPY );
		}
		$layout    = self::decode( get_post_meta( $post_id, $key, true ) );
		$refreshed = self::refresh( $post_id, null === $layout ? [] : $layout, $key );
		$out       = [ 'post_id' => $post_id, 'styles_refreshed' => $refreshed ];
		if ( ! $refreshed ) {
			$out['warnings'] = [ 'The earlier page is back, but its styles could not be made again from here. Open the page in BeBuilder and save it once if styles look wrong.' ];
		}
		return $out;
	}

	/* ----------------------------------------------------- styles and search text */

	/** Sections, wraps and items as one flat list, the way the theme's style builder takes them. */
	private static function flat( array $layout ): array {
		$out = [];
		self::walk( $layout, static function ( &$part, $kind ) use ( &$out ) {
			if ( ! is_string( $part['uid'] ?? null ) ) {
				return;
			}
			$one            = $part;
			$one['jsclass'] = 'item' === $kind ? (string) ( $part['type'] ?? '' ) : $kind;
			$one['attr']    = is_array( $part['attr'] ?? null ) ? $part['attr'] : [];
			if ( 'item' !== $kind ) {
				unset( $one['wraps'], $one['items'] );
			}
			$out[] = $one;
		} );
		return $out;
	}

	/** Has the theme make the page's styles again. False when it could not, or did not. */
	public static function refresh( int $post_id, array $layout, string $key = self::ITEMS ): bool {
		if ( ! self::is_active() || self::is_old_format( $layout ) ) {
			return false;
		}
		$level = ob_get_level();
		try {
			if ( ! class_exists( '\Mfn_Helper' ) ) {
				// The theme loads this class in the dashboard only.
				$file = get_template_directory() . '/functions/admin/class-mfn-helper.php';
				if ( ! is_readable( $file ) ) {
					return false;
				}
				require_once $file;
			}
			if ( ! is_callable( [ '\Mfn_Helper', 'preparePostUpdate' ] ) ) {
				return false;
			}
			$flat  = self::flat( $layout );
			$files = [ 'mfn-builder-preview-local-style' => '-preview' ];
			if ( self::ITEMS === $key ) {
				$files = [ 'mfn-page-local-style' => '' ] + $files;
			}
			$dir   = wp_upload_dir()['basedir'] . '/betheme/css/post-' . $post_id;
			$done  = true;
			ob_start();
			foreach ( $files as $meta => $suffix ) {
				$file = $dir . $suffix . '.css';
				$was  = file_exists( $file ) ? (string) file_get_contents( $file ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local stylesheet
				$from = time();
				// An older time on the file, so that a new one shows it was written again.
				$aged = null !== $was && @touch( $file, $from - 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_touch -- another owner's file may refuse it
				\Mfn_Helper::preparePostUpdate( $flat, $post_id, $meta );
				clearstatcache( true, $file );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local stylesheet
				$done = $done && file_exists( $file ) && ( null === $was || ( $aged && filemtime( $file ) >= $from - 2 ) || file_get_contents( $file ) !== $was );
			}
			return $done;
		} catch ( \Throwable $e ) {
			return false;
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			wp_cache_delete( $post_id, 'post_meta' );
		}
	}

	/** Names of settings that hold words people read. */
	public static function is_text_setting( string $key ): bool {
		return (bool) preg_match( '/(?:^|_)(?:title|subtitle|content|text|heading|header|label|quote|author|desc|description|caption|alt|name|profession|before|after|price|period|currency|note)(?:_?\d+)?$/i', $key );
	}

	/** The words of a page, which SEO plugins read because the post content is empty. */
	public static function search_text( array $layout ): string {
		$out = [];
		$add = static function ( $key, $v ) use ( &$out ) {
			$v = is_string( $v ) ? trim( $v ) : '';
			if ( '' === $v || is_numeric( $v ) || preg_match( '~^(?:https?:)?//\S*$|^#[0-9a-f]{3,8}$~i', $v ) ) {
				return;
			}
			if ( self::is_text_setting( (string) $key ) || preg_match( '/<[a-z]|\s\S+\s/i', $v ) ) {
				$out[] = $v;
			}
		};
		self::walk( $layout, static function ( &$part, $kind ) use ( $add ) {
			if ( 'item' !== $kind || ! is_array( $part['attr'] ?? null ) ) {
				return;
			}
			foreach ( $part['attr'] as $k => $v ) {
				if ( 0 === strpos( (string) $k, 'css_' ) || in_array( $k, [ 'custom_css', 'used_fonts', 'classes', 'style' ], true ) ) {
					continue;
				}
				if ( 'tabs' === $k && is_array( $v ) ) {
					foreach ( $v as $tab ) {
						foreach ( is_array( $tab ) ? $tab : [] as $tk => $tv ) {
							$add( $tk, $tv );
						}
					}
					continue;
				}
				$add( $k, $v );
			}
		} );
		return implode( "\n", $out );
	}

	/* ------------------------------------------------------- custom field tools */

	/**
	 * A layout written through wp_update_post_meta, after that tool's own checks.
	 *
	 * @return array{struct:array,undo:?array,text:string}
	 */
	public static function write_field( int $post_id, string $key, $sent ): array {
		try {
			$current = self::read( $post_id, $key );
		} catch ( Tool_Refusal $e ) {
			$current = []; // A complete new layout may replace one that cannot be read.
		}
		$ready  = self::prepare( $sent, $current );
		$layout = apply_filters( 'royal_mcp_meta_value_sanitizer', $ready['layout'], $sent, $key, $post_id, 'wp_update_post_meta' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's own hook
		if ( ! is_array( $layout ) ) {
			throw new Tool_Refusal( 'invalid_layout', 'A filter on this site changed the layout into something that is not a list of sections, so nothing was written.' );
		}
		$done   = self::save( $post_id, $layout, $key, sprintf( 'Restore the earlier BeBuilder layout of post %d', $post_id ) );
		$struct = [
			'post_id'            => $post_id,
			'meta_key'           => $key,
			'updated'            => $done['layout'] !== $current,
			'verified'           => true,
			'stored_value'       => $done['layout'],
			'styles_refreshed'   => $done['refreshed'],
			'selectors_repaired' => $ready['repaired'],
		];
		if ( $done['warnings'] ) {
			$struct['warnings'] = $done['warnings'];
		}
		$text = sprintf(
			'Saved the BeBuilder layout of post %1$d (%2$d sections%3$s).%4$s',
			$post_id,
			count( $done['layout'] ),
			$done['undo'] ? ( empty( $done['undo']['needs_force'] ) ? ', undo available' : ', undo available with force: true only' ) : ', undo not available',
			$done['refreshed'] ? '' : ' Its styles were not made again: save the page once in BeBuilder.'
		);
		return [ 'struct' => $struct, 'undo' => $done['undo'] ?? [], 'text' => $text ];
	}
}
