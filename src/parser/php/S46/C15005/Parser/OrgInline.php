<?php

/**
 * Org inline-markup tokenizer (v1: no nesting inside spans).
 *
 * Consumes FOLDED text (paragraph/item/title lines joined with single
 * spaces) plus a region map tying folded offsets back to absolute source
 * positions, and emits inline child nodes: Text runs, Strong (*),
 * Emphasis (/), Underline (_), StrikeThrough (+), CodeSpan (~ and =), Link
 * ([[url]] / [[url][desc]]) and Image (![[url][alt]]).
 *
 * Flanking is regex-enforced: an opening marker may not follow an ASCII
 * word character and a closing marker may not precede one -- "2 * 3 = 6"
 * and "a*b*c" therefore stay plain text, while "see *five*." matches.
 * (Byte-wise classes: non-ASCII word characters like Greek letters do not
 * flank in v1, consistent with the project's byte-column convention.)
 * Code content is verbatim; link urls stay verbatim strings
 * (percent-decoding is the consumer's concern).
 */
class S46_C15005_Parser_OrgInline
{
	/** First-match-wins alternatives; \k backrefs pair emphasis delimiters. */
	private const RE =
		'/(?<IMAGE>!\[\[(?<IURL>[^\]\[]+)\](?:\[(?<IDESC>[^\]\[]*)\])?\])'
		.'|(?<LINK>\[\[(?<LURL>[^\]\[]+)\](?:\[(?<LDESC>[^\]\[]*)\])?\])'
		.'|(?<!\w)(?<CODE>(?<CD>[~=])(?<CBODY>\S(?:.*?\S)?)\k<CD>)(?!\w)'
		.'|(?<!\w)(?<EM>(?<ED>[*+\/_])(?<EBODY>\S(?:.*?\S)?)\k<ED>)(?!\w)/';

	/**
	 * @param string $folded joined text to tokenize
	 * @param array $regions one per source line: {foldStart, foldLen, absStart, line, lineStartByte}
	 * @param string $sourceRef label stamped into every sourceLocation
	 * @return array inline nodes (Text plus any markup spans), never empty
	 */
	public static function parse( $folded, array $regions, $sourceRef ) {
		if( $regions === [] ) {
			throw new InvalidArgumentException( 'OrgInline::parse: regions must not be empty' );
		}
		$nodes = [];
		$pos = 0;
		preg_match_all( self::RE, $folded, $sets, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach( $sets as $m ) {
			$start = $m[0][1];
			$end = $start + strlen( $m[0][0] );
			if( $start > $pos ) $nodes[] = self::textNode( $folded, $pos, $start, $regions, $sourceRef );
			$nodes[] = self::markNode( $m, $regions, $sourceRef );
			$pos = $end;
		}
		if( $pos < strlen( $folded ) || $nodes === [] ) {
			$nodes[] = self::textNode( $folded, $pos, strlen( $folded ), $regions, $sourceRef );
		}
		return $nodes;
	}

	private static function markNode( array $m, array $regions, $sourceRef ) {
		if( self::hit( $m, 'IMAGE' ) ) return self::linkish( S46_C15005_Common_Nodetypes::IMAGE, $m, 'IURL', 'IDESC', $regions, $sourceRef );
		if( self::hit( $m, 'LINK' ) ) return self::linkish( S46_C15005_Common_Nodetypes::LINK, $m, 'LURL', 'LDESC', $regions, $sourceRef );
		if( self::hit( $m, 'CODE' ) ) return self::spanNode( S46_C15005_Common_Nodetypes::CODE_SPAN, $m, 'CBODY', $regions, $sourceRef );
		return self::spanNode( self::emType( $m['ED'][0] ), $m, 'EBODY', $regions, $sourceRef );
	}

	private static function emType( $delim ) {
		return [
			'*' => S46_C15005_Common_Nodetypes::STRONG,
			'/' => S46_C15005_Common_Nodetypes::EMPHASIS,
			'_' => S46_C15005_Common_Nodetypes::UNDERLINE,
			'+' => S46_C15005_Common_Nodetypes::STRIKE_THROUGH,
		][$delim];
	}

	/** Emphasis/code forms: span covers the markers; body is the one Text child. */
	private static function spanNode( $classRef, array $m, $bodyKey, array $regions, $sourceRef ) {
		return [
			'classRef' => $classRef,
			'children' => [ self::groupNode( $m[$bodyKey], $regions, $sourceRef ) ],
			'sourceLocation' => self::matchSpan( $m[0], $regions, $sourceRef ),
		];
	}

	/** Link/Image: url prop; label = description when present, else the url itself. */
	private static function linkish( $classRef, array $m, $urlKey, $descKey, array $regions, $sourceRef ) {
		$labelGroup = self::hit( $m, $descKey ) ? $m[$descKey] : $m[$urlKey];
		$url = $m[$urlKey][0];
		return [
			'classRef' => $classRef,
			'url' => $url,
			'children' => [ self::groupNode( $labelGroup, $regions, $sourceRef ) ],
			'sourceLocation' => self::matchSpan( $m[0], $regions, $sourceRef ),
		];
	}

	/** True when the named group participated in this match. */
	private static function hit( array $m, $name ) {
		return isset( $m[$name] ) && is_array( $m[$name] ) && $m[$name][1] !== -1;
	}

	private static function groupNode( array $capture, array $regions, $sourceRef ) {
		return self::textNode( null, $capture[1], $capture[1] + strlen( $capture[0] ), $regions, $sourceRef, $capture[0] );
	}

	private static function textNode( $folded, $from, $to, array $regions, $sourceRef, $literal = null ) {
		$text = $literal !== null ? $literal : substr( $folded, $from, $to - $from );
		return [
			'classRef' => S46_C15005_Common_Nodetypes::TEXT,
			'text' => $text,
			'sourceLocation' => self::span( $regions, $sourceRef, $from, $to ),
		];
	}

	private static function matchSpan( array $match, array $regions, $sourceRef ) {
		return self::span( $regions, $sourceRef, $match[1], $match[1] + strlen( $match[0] ) );
	}

	/** Folded-offset range -> absolute sourceLocation (end-exclusive bytes). */
	private static function span( array $regions, $sourceRef, $from, $to ) {
		$s = self::map( $regions, $from );
		$e = self::map( $regions, $to );
		return S46_C15005_Common_SourceLocation::create(
			$sourceRef, $s['abs'], $s['line'], $s['col'], $e['abs'], $e['line'], $e['col'] );
	}

	/**
	 * Folded position -> absolute {abs, line, col}. A position at a region
	 * boundary (fold space, which belongs to no region) resolves against the
	 * region ending there; past-the-end resolves against the last region.
	 */
	private static function map( array $regions, $foldedPos ) {
		foreach( $regions as $r ) {
			if( $foldedPos <= $r['foldStart'] + $r['foldLen'] ) {
				$abs = $r['absStart'] + ( $foldedPos - $r['foldStart'] );
				return [ 'abs' => $abs, 'line' => $r['line'], 'col' => $abs - $r['lineStartByte'] ];
			}
		}
		$r = $regions[count( $regions ) - 1];
		$abs = $r['absStart'] + $r['foldLen'];
		return [ 'abs' => $abs, 'line' => $r['line'], 'col' => $abs - $r['lineStartByte'] ];
	}

	private function __construct() {} // static-only
}
