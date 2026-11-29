<?php

/**
 * Pure tests for S46_C15004_LineSplitter: chunk -> line buffering, with no
 * database or filesystem. Feeding arbitrary chunk boundaries must reproduce the
 * same line stream as feeding the whole text at once.
 *
 * The splitter's only public method is accept(): feed a chunk string, or null
 * to flush the tail and signal end-of-input. A trailing LF terminates the
 * current line; it does NOT add a phantom empty line (only "\n\n" yields "").
 */
class S46_C15004_LineSplitterTest extends TOGoS_SimplerTest_TestCase
{
	/** Collect everything a splitter emits into an array, ending with the EOF null. */
	private function collect( array $chunks ) {
		$out = [];
		$sp = new S46_C15004_LineSplitter(function( $line ) use (&$out) { $out[] = $line; });
		foreach( $chunks as $c ) $sp->accept($c);
		$sp->accept(null);
		return $out;
	}

	public function testSimpleLines() {
		$out = $this->collect(["a\nb\nc\n"]);
		$this->assertEquals(['a', 'b', 'c', null], $out, 'three lines, then EOF');
	}

	public function testFinalLineWithoutNewlineIsFlushed() {
		$out = $this->collect(["a\nb"]);
		$this->assertEquals(['a', 'b', null], $out, 'unterminated last line emitted at EOF');
	}

	public function testBlankLineOnlyForDoubleNewline() {
		$out = $this->collect(["a\n\nb\n"]);
		$this->assertEquals(['a', '', 'b', null], $out, 'empty line between the two LFs');
	}

	public function testEmptyStreamEmitsOnlyEof() {
		$out = $this->collect([]);
		$this->assertEquals([null], $out, 'only the EOF signal');
	}

	public function testChunkBoundariesDoNotMatter() {
		$text = "line one\nline two\nline three";
		$whole = $this->collect([$text]);
		// Slice the real bytes at awkward offsets, including across the LFs.
		$pieces = [
			substr($text, 0, 2),      // "li"
			substr($text, 2, 8),      // "ne one\nl" (crosses a newline)
			substr($text, 10, 4),     // "ine "
			substr($text, 14, 10),    // "two\nline t"
			substr($text, 24),        // remainder
		];
		$this->assertEquals($text, implode('', $pieces), 'pieces rejoin to original');
		$sliced = $this->collect($pieces);
		$this->assertEquals($whole, $sliced, 'chunking does not change output');
		$this->assertEquals(['line one', 'line two', 'line three', null], $sliced, 'expected lines');
	}

	public function testCrBeforeLfIsDropped() {
		$out = $this->collect(["a\r\nb\r\n"]);
		$this->assertEquals(['a', 'b', null], $out, 'CRLF lines have no trailing CR');
	}

	public function testBareCrIsOrdinaryText() {
		$out = $this->collect(["a\rb\n"]);
		$this->assertEquals(["a\rb", null], $out, 'lone CR kept, only LF splits');
	}

	public function testPendingTailIsNotEmittedBeforeEof() {
		$out = [];
		$sp = new S46_C15004_LineSplitter(function( $line ) use (&$out) { $out[] = $line; });
		$sp->accept("x\ny");
		$this->assertEquals(['x'], $out, 'partial tail held back until EOF');
		$sp->accept(null);
		$this->assertEquals(['x', 'y', null], $out, 'tail flushed at EOF');
	}
}
