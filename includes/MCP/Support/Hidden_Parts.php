<?php
namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the parts of a stored text that the read tools hide out of a find-and-replace.
 *
 * hold() puts one stand-in character in the place of every hidden part, so a search, a count, a
 * sample or a check run on the result works on the visible text only. release() puts the parts
 * back exactly as they were stored; show() gives the text the way a read shows it.
 *
 * Stand-ins are private-use characters that occur neither in the stored value nor in the texts
 * of the call, so no find text can match one and no replacement can add one.
 */
final class Hidden_Parts {

	/** Private-use characters of planes 15 and 16. */
	const FIRST = 0xF0000;
	const COUNT = 131068;

	/** @var array<int, true> Code points in use in the texts of the call. */
	private $used = [];

	/** @var array<string, string> Hidden part => stand-in. */
	private $stand_ins = [];

	/** @var array<string, string> Stand-in, also in its JSON-escaped form => hidden part. */
	private $parts = [];

	/** @var array<string, string> Stand-in, also in its JSON-escaped form => marker. */
	private $marks = [];

	/** @var int Offset of the next stand-in. */
	private $next;

	/** @param mixed ...$texts The stored value as a whole, and every text the call brings along. */
	public function __construct( ...$texts ) {
		$this->next = wp_rand( 0, self::COUNT - 1 );
		foreach ( $texts as $text ) {
			$this->avoid( $text );
		}
	}

	/** Note the private-use characters a text holds, as they are, JSON-escaped or as HTML entities. */
	public function avoid( $value ): void {
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $one ) {
				$this->avoid( $one );
			}
			return;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return;
		}
		if ( preg_match_all( '/\xF3[\xB0-\xBF][\x80-\xBF][\x80-\xBF]|\xF4[\x80-\x8F][\x80-\xBF][\x80-\xBF]/', $value, $found ) ) {
			foreach ( array_unique( $found[0] ) as $char ) {
				$this->used[ ( ( ord( $char[0] ) & 7 ) << 18 ) | ( ( ord( $char[1] ) & 63 ) << 12 ) | ( ( ord( $char[2] ) & 63 ) << 6 ) | ( ord( $char[3] ) & 63 ) ] = true;
			}
		}
		if ( false !== stripos( $value, '\\ud' ) && preg_match_all( '/\\\\u(db[89a-f][0-9a-f])\\\\u(d[c-f][0-9a-f]{2})/i', $value, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $pair ) {
				$this->used[ 0x10000 + ( ( hexdec( $pair[1] ) - 0xD800 ) << 10 ) + ( hexdec( $pair[2] ) - 0xDC00 ) ] = true;
			}
		}
		if ( false !== strpos( $value, '&#' ) && preg_match_all( '/&#(?:x0*([0-9a-f]{5,6})|0*([0-9]{6,7}))(?![0-9a-f])/i', $value, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $one ) {
				$this->used[ '' !== $one[1] ? hexdec( $one[1] ) : (int) $one[2] ] = true;
			}
		}
	}

	/**
	 * A stored text, or an array of them at any depth, with a stand-in for every part one of the
	 * reads hides. Text that cannot be lined up with what a read shows is one hidden part as a whole.
	 *
	 * @param mixed $raw   Stored value.
	 * @param array $views The same value as each read shows it.
	 * @return mixed
	 */
	public function hold( $raw, array $views ) {
		if ( is_string( $raw ) ) {
			return '' === $raw ? $raw : $this->hold_text( $raw, $views );
		}
		if ( ! is_array( $raw ) ) {
			return $raw;
		}
		$out = [];
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $value ) && ! is_array( $value ) ) {
				$out[ $key ] = $value;
				continue;
			}
			$inner = [];
			foreach ( $views as $view ) {
				$inner[] = is_array( $view ) && array_key_exists( $key, $view ) ? $view[ $key ] : null;
			}
			$out[ $key ] = $this->hold( $value, $inner );
		}
		return $out;
	}

	private function hold_text( string $raw, array $views ): string {
		$spans = [];
		foreach ( $views as $seen ) {
			if ( $seen === $raw ) {
				continue;
			}
			$hidden = is_string( $seen ) && 1 === preg_match( '//u', $raw ) ? self::hidden_spans( $raw, $seen ) : null;
			if ( null === $hidden ) {
				return $this->stand_in( $raw );
			}
			$spans = array_merge( $spans, $hidden );
		}
		if ( ! $spans ) {
			return $raw;
		}
		sort( $spans );
		$out  = '';
		$at   = 0;
		$last = count( $spans ) - 1;
		foreach ( $spans as $i => $span ) {
			if ( $i < $last && $spans[ $i + 1 ][0] <= $span[1] ) {
				$spans[ $i + 1 ] = [ $span[0], max( $span[1], $spans[ $i + 1 ][1] ) ];
				continue;
			}
			$out .= substr( $raw, $at, $span[0] - $at ) . $this->stand_in( substr( $raw, $span[0], $span[1] - $span[0] ) );
			$at   = $span[1];
		}
		return $out . substr( $raw, $at );
	}

	/**
	 * Where the hidden parts of a text start and end, from the text as a read shows it. Visible text
	 * between two hidden parts counts as visible only when there is one place it can be.
	 *
	 * @return array<int, array{0:int,1:int}>|null Null when the two cannot be lined up.
	 */
	private static function hidden_spans( string $raw, string $seen ): ?array {
		$visible = preg_split( Secret_Scrubber::PLACEHOLDERS, $seen );
		$count   = preg_match_all( Secret_Scrubber::PLACEHOLDERS, $seen, $shown );
		if ( ! is_array( $visible ) || ! $count ) {
			return null;
		}
		$last   = count( $visible ) - 1;
		$length = strlen( $raw );
		$start  = strlen( $visible[0] );
		$end    = $length - strlen( $visible[ $last ] );
		if ( $start > $end || 0 !== strncmp( $raw, $visible[0], $start ) || substr( $raw, $end ) !== $visible[ $last ] ) {
			return null;
		}
		$first = [];
		$at    = $start;
		for ( $i = 1; $i < $last; $i++ ) {
			if ( '' === $visible[ $i ] ) {
				continue;
			}
			$found = strpos( $raw, $visible[ $i ], $at );
			$at    = false === $found ? $length + 1 : $found + strlen( $visible[ $i ] );
			if ( $at > $end ) {
				return null;
			}
			$first[ $i ] = $found;
		}
		$fixed = [];
		$limit = $end;
		for ( $i = $last - 1; $i > 0; $i-- ) {
			if ( '' === $visible[ $i ] ) {
				continue;
			}
			$found = strrpos( $raw, $visible[ $i ], $limit - strlen( $visible[ $i ] ) - $length );
			if ( $found === $first[ $i ] ) {
				$fixed[ $i ] = $found;
			}
			$limit = $found;
		}
		$spans = [];
		$at    = $start;
		$from  = 0;
		for ( $i = 1; $i <= $last; $i++ ) {
			if ( $i < $last && ! isset( $fixed[ $i ] ) ) {
				continue;
			}
			$to   = $i < $last ? $fixed[ $i ] : $end;
			$part = substr( $raw, $at, $to - $at );
			// A placeholder that is stored as such is ordinary text.
			if ( '' !== $part && ! ( 1 === $i - $from && $part === $shown[0][ $from ] ) ) {
				$spans[] = [ $at, $to ];
			}
			$at   = $to + ( $i < $last ? strlen( $visible[ $i ] ) : 0 );
			$from = $i;
		}
		return $spans;
	}

	private function stand_in( string $part ): string {
		if ( isset( $this->stand_ins[ $part ] ) ) {
			return $this->stand_ins[ $part ];
		}
		if ( count( $this->stand_ins ) + count( $this->used ) >= self::COUNT ) {
			throw new Tool_Refusal( 'too_many_hidden_parts', 'This holds too many parts that are hidden from AI clients to be searched. Nothing was changed.' );
		}
		do {
			$offset     = $this->next;
			$this->next = ( $this->next + 1 ) % self::COUNT;
			// The last two code points of plane 15 are not characters.
			$code = self::FIRST + $offset + ( $offset >= 65534 ? 2 : 0 );
		} while ( isset( $this->used[ $code ] ) );
		$this->used[ $code ] = true;
		$char                = chr( 0xF0 | ( $code >> 18 ) ) . chr( 0x80 | ( ( $code >> 12 ) & 63 ) ) . chr( 0x80 | ( ( $code >> 6 ) & 63 ) ) . chr( 0x80 | ( $code & 63 ) );
		$over                = $code - 0x10000;
		$escaped             = sprintf( '\\u%04x\\u%04x', 0xD800 + ( $over >> 10 ), 0xDC00 + ( $over & 0x3FF ) );

		$this->stand_ins[ $part ] = $char;
		$this->parts[ $char ]     = $part;
		$this->parts[ $escaped ]  = $part;
		$this->marks[ $char ]     = Secret_Scrubber::MARKER;
		$this->marks[ $escaped ]  = Secret_Scrubber::MARKER;
		return $char;
	}

	/** Whether anything is hidden. */
	public function any(): bool {
		return [] !== $this->parts;
	}

	/** The value with every hidden part back in its place. */
	public function release( $value ) {
		return $this->swap( $value, $this->parts );
	}

	/** The value with a marker in the place of every hidden part, for a reply. */
	public function show( $value ) {
		return $this->swap( $value, $this->marks );
	}

	private function swap( $value, array $map ) {
		if ( ! $map ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return strtr( $value, $map );
		}
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$value = is_array( $value ) ? $value : clone $value;
			foreach ( $value as $key => $one ) {
				if ( is_string( $one ) || is_array( $one ) || $one instanceof \stdClass ) {
					$new = $this->swap( $one, $map );
					if ( is_array( $value ) ) {
						$value[ $key ] = $new;
					} else {
						$value->$key = $new;
					}
				}
			}
		}
		return $value;
	}

	/** Whether a text holds a hidden part. */
	public function holds( $text ): bool {
		return $this->parts && is_string( $text ) && strtr( $text, $this->marks ) !== $text;
	}

	/** Whether a text is hidden as a whole, so there is nothing to search in it. */
	public function is_all( $text ): bool {
		return is_string( $text ) && isset( $this->marks[ $text ] );
	}

	/**
	 * Whether a value built from the text with stand-ins has the form of the same value built from
	 * the stored text: the same keys everywhere, and the same texts apart from hidden parts. Tells
	 * whether a format (blocks, JSON) can be read with the stand-ins in place.
	 */
	public function same_form( $held, $stored ): bool {
		if ( is_object( $held ) || is_object( $stored ) ) {
			return is_object( $held ) === is_object( $stored ) && $this->same_form( (array) $held, (array) $stored );
		}
		if ( is_array( $held ) && is_array( $stored ) ) {
			if ( array_keys( $held ) !== array_keys( $stored ) ) {
				return false;
			}
			foreach ( $held as $key => $one ) {
				if ( ! $this->same_form( $one, $stored[ $key ] ) ) {
					return false;
				}
			}
			return true;
		}
		return $held === $stored || ( is_string( $stored ) && $this->holds( $held ) );
	}

	/**
	 * Whether every hidden part is in what will be stored, or was stored, as often as in what was
	 * meant to be stored (a filter on save can change text it was not asked to change).
	 */
	public function kept( $meant, $stored ): bool {
		if ( ! $this->stand_ins || $meant === $stored ) {
			return true;
		}
		$meant  = self::flat( $meant );
		$stored = self::flat( $stored );
		foreach ( array_keys( $this->stand_ins ) as $part ) {
			if ( substr_count( $meant, (string) $part ) !== substr_count( $stored, (string) $part ) ) {
				return false;
			}
		}
		return true;
	}

	/** Whether WordPress's filter for accounts without unfiltered_html leaves the hidden parts of a post text alone. */
	public function survives_save( string $held ): bool {
		return current_user_can( 'unfiltered_html' ) || $this->survives( $held, static function ( $text ) {
			return wp_unslash( wp_filter_post_kses( wp_slash( $text ) ) );
		} );
	}

	/**
	 * Whether a filter run before a save leaves the hidden parts alone. It runs on the value with the
	 * stand-ins and on the value to be stored: both must come out the same apart from the stand-ins,
	 * wherever there is one. So the answer never depends on a text of the call being equal to a
	 * hidden part.
	 *
	 * @param mixed    $held   The value to be stored, with stand-ins.
	 * @param callable $filter fn( mixed $value ): mixed.
	 */
	public function survives( $held, callable $filter ): bool {
		if ( ! $this->parts ) {
			return true;
		}
		$chars = array_combine( array_keys( $this->parts ), array_keys( $this->parts ) );
		return $this->same_after( $held, $filter( $this->swap( $held, $chars ) ), $filter( $this->release( $held ) ) );
	}

	private function same_after( $held, $plain, $real ): bool {
		if ( is_array( $held ) || is_object( $held ) ) {
			$plain = is_array( $plain ) || is_object( $plain ) ? (array) $plain : [];
			$real  = is_array( $real ) || is_object( $real ) ? (array) $real : [];
			foreach ( (array) $held as $key => $one ) {
				if ( ! $this->same_after( $one, $plain[ $key ] ?? null, $real[ $key ] ?? null ) ) {
					return false;
				}
			}
			return true;
		}
		if ( ! $this->holds( $held ) || $real === $this->release( $held ) ) {
			return true;
		}
		return is_string( $plain ) && $real === $this->release( $plain ) && $this->count( $plain ) === $this->count( $held );
	}

	/** How often each stand-in is in a text. */
	private function count( string $text ): array {
		$out = [];
		foreach ( $this->stand_ins as $char ) {
			$out[] = substr_count( $text, $char );
		}
		return $out;
	}

	/** Every text of a value, one after the other. */
	private static function flat( $value ): string {
		if ( is_array( $value ) || is_object( $value ) ) {
			$out = [];
			foreach ( (array) $value as $one ) {
				$out[] = self::flat( $one );
			}
			return implode( "\x00", $out );
		}
		return is_string( $value ) ? $value : '';
	}

	/** Refusal for a text that is hidden, or cannot be told apart from hidden text, as a whole. */
	public static function not_searchable( string $what ): Tool_Refusal {
		return new Tool_Refusal( 'read_is_masked', sprintf( 'The text of %s cannot be searched: it cannot be read in full, or the parts of it that are hidden from AI clients cannot be told apart from the rest. This does not depend on the text to find. Nothing was changed. Change it in the WordPress admin.', $what ) );
	}

	/** Refusal for a write whose save would change a hidden part. */
	public static function would_change( string $what ): Tool_Refusal {
		return new Tool_Refusal( 'hidden_part_would_change', sprintf( 'Saving %s from this account would also change a part of it that is hidden from AI clients. Nothing was changed. Ask an administrator to make this change in the WordPress admin.', $what ) );
	}
}
