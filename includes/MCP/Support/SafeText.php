<?php
/**
 * SafeText — sanitize_text_field() minus the %XX percent-encoded strip.
 *
 * WordPress core's sanitize_text_field() runs a `/%[a-f0-9]{2}/i` strip loop
 * that removes any two-hex-char percent sequence from the input. That loop
 * corrupts inputs that legitimately contain `%<token>%` patterns or URL-
 * encoded content:
 *
 *   - Permalink structures: `%category%` → `tegory%` (%ca is a hex-hex pair)
 *   - User-authored titles: "My %category% archive" → "My tegory% archive"
 *   - Search terms with URL-encoding: "hello%20world" → "helloworld"
 *   - Media alt-text describing encoded values: "The %20 is a space" → "The  is a space"
 *
 * `SafeText::field()` reproduces sanitize_text_field()'s other behaviors
 * verbatim — UTF-8 check, tag stripping, whitespace collapse, trim — but
 * skips the percent-strip loop. Use in place of sanitize_text_field()
 * whenever the input can legitimately contain `%XX` sequences (user-authored
 * text: titles, alt text, captions, search queries, term names, some meta
 * keys, arbitrary option names). Do NOT use for pure identifiers
 * (post_type, taxonomy slug, status enum) — those never contain `%XX` and
 * the stock function is fine.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class SafeText {

    /**
     * Text as a reader would take it: percent and entity encodings undone (layered ones too),
     * invisible and control characters dropped, full-width letters folded to ASCII. For comparing
     * a value against a known word; the result is never stored.
     *
     * @param mixed $text Input value.
     * @return string
     */
    public static function plain_spelling( $text ) : string {
        $text = is_scalar( $text ) ? (string) $text : '';
        for ( $i = 0; $i < 4; $i++ ) {
            $next = html_entity_decode( rawurldecode( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( $next === $text ) {
                break;
            }
            $text = $next;
        }
        $text  = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
        $clean = preg_replace( '/[\x{00AD}\x{034F}\x{180E}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', '', $text );
        if ( ! is_string( $clean ) ) {
            return $text; // Not valid UTF-8: only the byte-level steps apply.
        }
        return (string) preg_replace_callback(
            '/[\x{FF01}-\x{FF5E}]/u',
            static function ( $m ) {
                $b = $m[0];
                return chr( ( ( ( ord( $b[0] ) & 0x0F ) << 12 ) | ( ( ord( $b[1] ) & 0x3F ) << 6 ) | ( ord( $b[2] ) & 0x3F ) ) - 0xFEE0 );
            },
            $clean
        );
    }

    /**
     * HTML that WordPress itself would store for the current user: unchanged for users who may post
     * unfiltered HTML, through wp_kses_post() for everyone else. Filtering an administrator's text
     * up front turns block markup and JSON attributes into broken text.
     *
     * @param mixed $value Input value. Non-scalar → empty string.
     * @return string
     */
    public static function rich_html( $value ) : string {
        if ( is_object( $value ) || is_array( $value ) ) {
            return '';
        }
        $value = (string) $value;
        return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
    }

    /**
     * Text for a field that may hold plain text or HTML. Text without "<" holds no tags: it is kept
     * as sent (CSS selectors, addresses with "&"), minus control characters. Anything else goes
     * through wp_kses_post().
     *
     * @param mixed $value Input value. Non-scalar → empty string.
     * @return string
     */
    public static function plain_or_html( $value ) : string {
        if ( is_object( $value ) || is_array( $value ) ) {
            return '';
        }
        $value = (string) $value;
        return false === strpos( $value, '<' ) ? wp_kses_no_null( $value, [ 'slash_zero' => 'keep' ] ) : wp_kses_post( $value );
    }

    /**
     * A field value the current user may store: unchanged with unfiltered_html, else every text in
     * it, also array keys and text inside arrays and objects, through plain_or_html().
     *
     * @param mixed $value Input value.
     * @return mixed
     */
    public static function field_value( $value ) {
        if ( current_user_can( 'unfiltered_html' ) ) {
            return $value;
        }
        if ( is_array( $value ) || $value instanceof \stdClass ) {
            $out = [];
            foreach ( (array) $value as $k => $v ) {
                $out[ is_string( $k ) ? self::plain_or_html( $k ) : $k ] = self::field_value( $v );
            }
            return is_array( $value ) ? $out : (object) $out;
        }
        return is_string( $value ) ? self::plain_or_html( $value ) : $value;
    }

    /**
     * Case-insensitive position of $needle in $haystack, counted in characters like mb_stripos().
     * WordPress has no fallback for mb_stripos(), so sites without mbstring use a Unicode-aware match.
     *
     * @param string $haystack Text to search.
     * @param string $needle   Text to find.
     * @return int|false
     */
    public static function ci_pos( $haystack, $needle ) {
        $haystack = (string) $haystack;
        $needle   = (string) $needle;
        if ( function_exists( 'mb_stripos' ) ) {
            return mb_stripos( $haystack, $needle );
        }
        return self::ci_pos_without_mbstring( $haystack, $needle );
    }

    /**
     * ci_pos() for PHP builds without mbstring.
     *
     * @param string $haystack Text to search.
     * @param string $needle   Text to find (not empty).
     * @return int|false
     */
    public static function ci_pos_without_mbstring( $haystack, $needle ) {
        $haystack = (string) $haystack;
        $needle   = (string) $needle;
        if ( '' === $needle ) {
            return '' === $haystack ? false : 0;
        }
        $bytes = false;
        if ( 1 === @preg_match( '/' . preg_quote( $needle, '/' ) . '/iu', $haystack, $m, PREG_OFFSET_CAPTURE ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid UTF-8 falls through to stripos()
            $bytes = (int) $m[0][1];
        } elseif ( ! preg_match( '/[\x80-\xff]/', $needle ) ) {
            // Invalid UTF-8 in the text: an ASCII needle can still be matched byte by byte.
            $bytes = stripos( $haystack, $needle );
        }
        return false === $bytes ? false : mb_strlen( substr( $haystack, 0, $bytes ) );
    }

    /**
     * Whether $needle occurs in $haystack, ignoring case, on sites with or without mbstring.
     *
     * @param string $haystack Text to search.
     * @param string $needle   Text to find.
     * @return bool
     */
    public static function ci_contains( $haystack, $needle ) {
        return false !== self::ci_pos( $haystack, $needle );
    }

    /**
     * Whether $value is valid UTF-8, on sites with or without mbstring.
     *
     * @param string $value Text to check.
     * @return bool
     */
    public static function is_utf8( $value ) {
        $value = (string) $value;
        if ( function_exists( 'mb_check_encoding' ) ) {
            return mb_check_encoding( $value, 'UTF-8' );
        }
        return '' === $value || 1 === preg_match( '//u', $value );
    }

    /**
     * $text cut to $width characters with $marker at the end when it is longer, like mb_strimwidth().
     * Without mbstring every character counts as one column.
     *
     * @param string $text   Text to shorten.
     * @param int    $width  Longest result, marker included.
     * @param string $marker Added when the text is cut.
     * @return string
     */
    public static function trim_width( $text, $width, $marker = '...' ) {
        $text = (string) $text;
        if ( function_exists( 'mb_strimwidth' ) ) {
            return mb_strimwidth( $text, 0, (int) $width, (string) $marker );
        }
        if ( mb_strlen( $text ) <= (int) $width ) {
            return $text;
        }
        return mb_substr( $text, 0, max( 0, (int) $width - mb_strlen( (string) $marker ) ) ) . $marker;
    }

    /**
     * Sanitize a text field while preserving percent-encoded sequences.
     *
     * Mirrors the body of WordPress core's `_sanitize_text_fields()` minus
     * the `/%[a-f0-9]{2}/i` strip loop.
     *
     * @param mixed $str  Input value. Non-string, non-scalar → empty string.
     * @return string
     */
    public static function field( $str ) : string {
        if ( is_object( $str ) || is_array( $str ) ) {
            return '';
        }
        $str = (string) $str;
        $filtered = wp_check_invalid_utf8( $str );

        if ( strpos( $filtered, '<' ) !== false ) {
            $filtered = wp_pre_kses_less_than( $filtered );
            // wp_strip_all_tags collapses embedded script/style content — same
            // behavior sanitize_text_field relies on.
            $filtered = wp_strip_all_tags( $filtered, false );
            $filtered = str_replace( "<\n", "&lt;\n", $filtered );
        }

        // Collapse whitespace runs (spaces/tabs/newlines/CR) into a single space.
        $filtered = preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
        $filtered = trim( $filtered );

        return $filtered;
    }
}
