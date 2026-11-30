<?php

/**
 * Behavior helpers for sourceLocation arrays. The data itself is a plain
 * array — {source, startByte, startLine, startCol, endByte, endLine, endCol}
 * — per the project convention (arrays for data, objects for behavior),
 * deliberately without classRef since the holding field's role fixes it.
 *
 * Any field may be null ("we don't know that dimension"): LineSplitter
 * produces fully-populated arrays, while a location parsed from a TOGETLTSV
 * `b10...b23` token carries no line/column, and `L3C1...L11C5` no bytes.
 * Internal coordinates are zero-based; byte ranges are half-open,
 * [startByte, endByte), so zero-width positions are legal and adjacent
 * ranges never overlap.
 *
 * The display form follows the TOGETLTSV location grammar (mirroring
 * net.nuke24.togetl.rdf.Location in Scratch38-S0036): "L5C2" one-based or
 * "l4c1" zero-based line/column tokens, "b10" zero-based byte-offset tokens,
 * optionally "start...end" spans (one kind per side-set), and "-" meaning
 * "no location". toString() emits the uppercase/span form, preferring
 * line/column when known; fromString() accepts the rest.
 */
class TOGoS_TS1009_Common_SourceLocation
{
	private function __construct() {} // static-only

	/** @return array the canonical sourceLocation shape (nulls allowed). */
	public static function create( $sourceRef, $startByte, $startLine, $startCol,
		$endByte, $endLine, $endCol ) {
		return [
			'source' => $sourceRef,
			'startByte' => $startByte, 'startLine' => $startLine, 'startCol' => $startCol,
			'endByte' => $endByte, 'endLine' => $endLine, 'endCol' => $endCol,
		];
	}

	/**
	 * TOGETLTSV-style rendering (1-based L/C preferred when known, else the
	 * byte form, "-" when nothing is known). Line/column known only
	 * partially (no column) has no grammar spelling, so it degrades to the
	 * byte form or "-" rather than fabricating C1. Not lossless for arrays
	 * carrying both representations — the array remains the source of truth.
	 * N.B. this project's *Col values are byte offsets from line start
	 * (LineSplitter convention); rendering true character columns would
	 * require the source text, and no stage does that yet.
	 */
	public static function toString( array $loc ) {
		if( $loc['startLine'] !== null && $loc['startCol'] !== null
			&& ( $loc['endLine'] === null || $loc['endCol'] !== null ) ) {
			$start = 'L'.($loc['startLine'] + 1).'C'.($loc['startCol'] + 1);
			return $loc['endLine'] === null ? $start
				: $start.'...L'.($loc['endLine'] + 1).'C'.($loc['endCol'] + 1);
		}
		if( $loc['startByte'] !== null ) {
			$start = 'b'.$loc['startByte'];
			return $loc['endByte'] === null ? $start : $start.'...b'.$loc['endByte'];
		}
		return '-';
	}

	/**
	 * Parse a TOGETLTSV location token (see class docblock for the grammar).
	 * Unknown dimensions come back null: LC tokens leave bytes null, b tokens
	 * leave line/column null. Returns null for "-" and for unparseable input.
	 */
	public static function fromString( $display, $sourceRef = '' ) {
		if( $display === '-' ) return null;
		if( preg_match('/^([Ll])(\d+)[Cc](\d+)(?:\.\.\.([Ll])(\d+)[Cc](\d+))?$/', $display, $m) ) {
			$startLine = (int)$m[2]; $startCol = (int)$m[3];
			if( $m[1] === 'L' ) { --$startLine; --$startCol; } // display is 1-based
			$endLine = $endCol = null;
			if( ($m[4] ?? '') !== '' ) {
				$endLine = (int)$m[5]; $endCol = (int)$m[6];
				if( $m[4] === 'L' ) { --$endLine; --$endCol; }
			}
			return self::create($sourceRef, null, $startLine, $startCol, null, $endLine, $endCol);
		}
		if( preg_match('/^b(\d+)(?:\.\.\.b(\d+))?$/', $display, $m) ) {
			$endByte = ($m[2] ?? '') === '' ? null : (int)$m[2];
			return self::create($sourceRef, (int)$m[1], null, null, $endByte, null, null);
		}
		return null;
	}

	/** Whether $byte falls in [startByte, endByte); false if either is null. */
	public static function covers( array $loc, $byte, $sourceRef = null ) {
		if( $sourceRef !== null && $loc['source'] !== $sourceRef ) return false;
		if( $loc['startByte'] === null || $loc['endByte'] === null ) return false;
		return $byte >= $loc['startByte'] && $byte < $loc['endByte'];
	}
}
