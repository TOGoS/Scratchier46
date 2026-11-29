<?php

/**
 * Behavior helpers for sourceLocation arrays. The data itself is a plain
 * array — {source, startByte, startLine, startCol, endByte, endLine, endCol}
 * — per the project convention (arrays for data, objects for behavior),
 * deliberately without classRef since the holding field's role fixes it.
 *
 * Coordinates are zero-based in the array and 1-based in the display form
 * (TOGETLTSV's "L3C1...L11C5" spelling). Byte ranges are half-open,
 * [startByte, endByte), so zero-width positions are legal and adjacent
 * ranges never overlap.
 */
class S46_C15005_Common_SourceLocation
{
	private function __construct() {} // static-only

	/** @return array the canonical zero-based sourceLocation shape. */
	public static function create( $source, $startByte, $startLine, $startCol,
		$endByte, $endLine, $endCol ) {
		return [
			'source' => $source,
			'startByte' => $startByte, 'startLine' => $startLine, 'startCol' => $startCol,
			'endByte' => $endByte, 'endLine' => $endLine, 'endCol' => $endCol,
		];
	}

	/** 1-based, TOGETLTSV-style rendering; excludes the source label. */
	public static function toString( array $loc ) {
		return 'L'.($loc['startLine'] + 1).'C'.($loc['startCol'] + 1)
			.'...L'.($loc['endLine'] + 1).'C'.($loc['endCol'] + 1);
	}

	/**
	 * Parse the toString() display form. Byte offsets are not represented in
	 * it and come back 0. Returns null if $display isn't the range form.
	 */
	public static function fromString( $display, $source = '' ) {
		if( !preg_match('/^L(\d+)C(\d+)\.\.\.L(\d+)C(\d+)$/', $display, $m) ) return null;
		return self::create($source, 0, (int)$m[1] - 1, (int)$m[2] - 1,
			0, (int)$m[3] - 1, (int)$m[4] - 1);
	}

	/** Whether $byte falls in [startByte, endByte), optionally same-source. */
	public static function covers( array $loc, $byte, $source = null ) {
		if( $source !== null && $loc['source'] !== $source ) return false;
		return $byte >= $loc['startByte'] && $byte < $loc['endByte'];
	}
}
