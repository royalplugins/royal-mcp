<?php
/**
 * Size limit for the result of a find-and-replace.
 *
 * The size is worked out from the matches before a text is built, so a result over the limit is
 * refused before it takes memory.
 *
 * @package Royal_MCP
 */

namespace Royal_MCP\MCP\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Result_Size {

	/** Most that all the texts one call changes may grow together, in bytes (32 MB). */
	const MAX_CALL_GROWTH = 33554432;

	/** @var string Tool name. */
	private $tool;

	/** @var string What is changed, for the refusal. */
	private $what;

	/** @var int Largest result, in bytes. */
	private $limit;

	/** @var callable|int fn(): int, the size as stored; read when something grows. */
	private $before;

	/** @var bool Whether the texts are stored inside JSON. */
	private $json;

	/** @var self|null Growth of the whole call, for a tool that changes several items. */
	private $call;

	/** @var int Bytes added so far. */
	private $grown = 0;

	/** @var array<int, array{0:string,1:string,2:int}> Bytes one match adds, for the texts in use. */
	private $steps = [];

	/**
	 * @param string       $tool   Tool name.
	 * @param string       $what   What is changed, as in "the content of post 12".
	 * @param int          $limit  Largest result, in bytes.
	 * @param callable|int $before Size as stored, without anything the reads hide.
	 * @param bool         $json   Whether the texts are stored inside JSON.
	 * @param self|null    $call   Growth of the whole call.
	 */
	public function __construct( $tool, $what, $limit, $before, $json = false, ?self $call = null ) {
		$this->tool   = (string) $tool;
		$this->what   = (string) $what;
		$this->limit  = (int) $limit;
		$this->before = $before;
		$this->json   = (bool) $json;
		$this->call   = $call;
	}

	/** Growth of everything one call changes. */
	public static function of_call( $tool ): self {
		return new self( $tool, 'everything this call changes', self::MAX_CALL_GROWTH, 0 );
	}

	/** The size of page data as it is stored, for the constructor. */
	public static function of_json( $value ): callable {
		return static function () use ( $value ) {
			return strlen( (string) wp_json_encode( $value ) );
		};
	}

	/**
	 * Count a replacement that is about to be made in a text.
	 *
	 * @throws Tool_Refusal When the result would be over the limit.
	 */
	public function replacing( $text, $find, $replace, $any_case = false ): void {
		$text = (string) $text;
		$find = (string) $find;
		if ( '' === $text || '' === $find || $this->step( $find, (string) $replace ) <= 0 ) {
			return;
		}
		$this->times( self::matches( $text, $find, $any_case ), $find, $replace );
	}

	/**
	 * Count a number of replacements of one text by another.
	 *
	 * @throws Tool_Refusal When the result would be over the limit.
	 */
	public function times( $matches, $find, $replace ): void {
		if ( $matches > 0 ) {
			$this->grow( $matches * $this->step( (string) $find, (string) $replace ) );
		}
	}

	/**
	 * Count bytes that are about to be added (or, below zero, taken away).
	 *
	 * @throws Tool_Refusal When the result would be over the limit.
	 */
	public function grow( $bytes ): void {
		$this->grown += $bytes;
		if ( $bytes <= 0 ) {
			return;
		}
		if ( ! is_int( $this->before ) ) {
			$this->before = (int) call_user_func( $this->before );
		}
		$size = $this->before + $this->grown;
		if ( $this->grown > 0 && $size > $this->limit ) {
			throw new Tool_Refusal(
				'value_too_large',
				sprintf(
					'This replacement would make %1$s larger than the %2$s MB (%3$d bytes) %4$s accepts, so nothing was written. Use a shorter replacement, or a longer find text that matches fewer places.',
					$this->what,
					number_format( $this->limit / 1048576, 1, '.', '' ),
					$this->limit,
					$this->tool
				),
				[
					'bytes'     => (int) $size,
					'max_bytes' => $this->limit,
				]
			);
		}
		if ( $this->call ) {
			$this->call->grow( $bytes );
		}
	}

	/** Bytes one match adds. */
	private function step( string $find, string $replace ): int {
		foreach ( $this->steps as $known ) {
			if ( $known[0] === $find && $known[1] === $replace ) {
				return $known[2];
			}
		}
		$step = $this->length( $replace ) - $this->length( $find );
		if ( count( $this->steps ) >= 8 ) {
			array_shift( $this->steps );
		}
		$this->steps[] = [ $find, $replace, $step ];
		return $step;
	}

	private function length( string $text ): int {
		return $this->json ? max( 0, strlen( (string) wp_json_encode( $text ) ) - 2 ) : strlen( $text );
	}

	/** How often a text is found. In any case, the matches are taken out rather than replaced, so nothing larger is built. */
	private static function matches( string $text, string $find, bool $any_case ): int {
		if ( ! $any_case ) {
			return substr_count( $text, $find );
		}
		$count = 0;
		if ( null === preg_replace( '/' . preg_quote( $find, '/' ) . '/iu', '', $text, -1, $count ) ) {
			return substr_count( strtolower( $text ), strtolower( $find ) );
		}
		return (int) $count;
	}
}
