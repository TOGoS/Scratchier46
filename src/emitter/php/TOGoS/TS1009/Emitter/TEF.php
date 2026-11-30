<?php

/**
 * TEF tree -> canonical TEF text (the exact inverse of Parser_TEF's
 * model; Warning nodes render as nothing, per the annotation rule).
 *
 * Canonicalization applied at emit (all fixpoint-stable; documented per
 * pickle round 8 L4): header values always carry exactly one space after
 * the delimiter colon (compact and 'key:  ' inputs normalize, having
 * warned at parse); continuation lines are prefixed with one TAB; entry
 * openers emit '=' + type + ' ' + id (multi-space/tab runs collapse);
 * every header/comment/directive line is LF-terminated (a source whose
 * final such line lacks its LF gains one -- documented drift, stable
 * thereafter; content lacking a final LF is preserved exactly); '=='
 * line-start escaping is re-applied.
 *
 * Well-formedness precondition for hand-built trees (L5): header keys
 * must not contain ': ', start with '#'/' ', and values/contents must be
 * single logical lines-per-\n (no raw '=' openers or embedded blank-line
 * tricks); parser-produced trees satisfy this by construction, and the
 * '='-key escaping shows the pattern for extensions.
 */
class TOGoS_TS1009_Emitter_TEF
{
	/** @return string TEF text for a Document (or Fragment of entries). */
	public static function emit( array $document ) {
		$out = '';
		$entries = $document['children'] ?? [];
		$n = count( $entries );
		foreach( $entries as $i => $entry ) {
			if( ( $entry['classRef'] ?? '' ) !== TOGoS_TS1009_Common_Nodetypes::TEF_ENTRY ) continue;
			$out .= self::entry( $entry, $i < $n - 1 );
		}
		return $out;
	}

	/** Render one entry; $moreFollows adds the entry-boundary newline. */
	private static function entry( array $entry, $moreFollows ) {
		$out = '';
		if( ( $entry['scope'] ?? 'item' ) === 'item' ) {
			$out .= '='.$entry['type'];
			if( isset( $entry['id'] ) ) $out .= ' '.$entry['id'];
			$out .= "\n";
		}
		$content = null;
		foreach( $entry['children'] ?? [] as $child ) {
			$classRef = $child['classRef'] ?? '';
			if( $classRef === TOGoS_TS1009_Common_Nodetypes::TEF_CONTENT ) { $content = $child; continue; }
			if( $classRef === TOGoS_TS1009_Common_Nodetypes::WARNING ) continue;
			if( $classRef === TOGoS_TS1009_Common_Nodetypes::COMMENT ) {
				$out .= '#'.$child['text']."\n";
				continue;
			}
			if( $classRef === TOGoS_TS1009_Common_Nodetypes::TEF_DIRECTIVE ) {
				$out .= '#'.$child['name'];
				if( ( $child['value'] ?? '' ) !== '' ) $out .= ' '.$child['value'];
				$out .= "\n";
				continue;
			}
			if( $classRef === TOGoS_TS1009_Common_Nodetypes::TEF_HEADER ) {
				$parts = explode( "\n", $child['value'] );
				$key = $child['key'];
				if( substr( $key, 0, 1 ) === '=' ) $key = '='.$key; // escape
				$first = array_shift( $parts );
				// empty values emit 'key:' (no invented trailing space --
				// and inputs written 'key: ' normalize down to it, warned)
				$out .= $first === '' ? $key.":\n" : $key.': '.$first."\n";
				foreach( $parts as $p ) {
					// canonical continuation prefix: one tab (architect's call
					// -- input space-indenting normalizes; values are stored
					// spec-exact, so the tab re-strips to the same value)
					$out .= "\t".$p."\n";
				}
			}
		}
		if( $content !== null ) {
			// 'blank-line' boundaries are canonical; 'implied' ones came from
			// demotion and must not gain a blank line the source lacked
			if( ( $content['boundary'] ?? 'blank-line' ) === 'blank-line' ) $out .= "\n";
			$out .= self::escapeContent( $content['text'] ?? '' );
			// an 'empty' content node means the terminator blank's own LF
			// doubles as the boundary before the next entry: emit no second one
			if( $moreFollows && empty( $content['empty'] ) ) $out .= "\n";
		}
		return $out;
	}

	/** Re-apply the '==' line-start escape. */
	private static function escapeContent( $text ) {
		$lines = explode( "\n", $text );
		foreach( $lines as $i => $l ) {
			if( substr( $l, 0, 1 ) === '=' ) $lines[$i] = '='.$l;
		}
		return implode( "\n", $lines );
	}

	private function __construct() {} // static-only
}
