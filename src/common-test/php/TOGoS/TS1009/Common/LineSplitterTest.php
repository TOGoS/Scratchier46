<?php

/**
 * Tests for the shared streaming LineSplitter stage. It consumes byte chunks
 * and emits {sourceLocation, text} line tokens to a downstream invokable,
 * forwarding the null end-of-input marker exactly once after flushing any
 * final unterminated line.
 *
 * Termination rules (matching C15004's splitter): only LF ends a line; a
 * single CR immediately before an LF is dropped as terminator; any other CR
 * is ordinary text. Chunk boundaries must not matter.
 *
 * @see TOGoS_TS1009_Common_LineSplitter
 */
class TOGoS_TS1009_Common_LineSplitterTest extends TOGoS_SimplerTest_TestCase
{
	/** Run $chunks through a splitter; return [collected tokens, eof count]. */
	private function run( $sourceRef, array $chunks ) {
		$got = []; $eofCount = 0;
		$splitter = new TOGoS_TS1009_Common_LineSplitter($sourceRef,
			function( $token ) use ( &$got, &$eofCount ) {
				if( $token === null ) { $eofCount++; return; }
				$got[] = $token;
			});
		foreach( $chunks as $c ) $splitter($c);
		$splitter(null);
		return [$got, $eofCount];
	}

	public function testSimpleLinesWithPositions() {
		list($got, $eofCount) = $this->run('t.org', ["ab\r\ncd\n"]);
		$this->assertEquals(2, count($got), 'two lines');
		$this->assertEquals(1, $eofCount, 'EOF forwarded once');
		$this->assertSame('ab', $got[0]['text'], 'CR before LF is terminator, not content');
		$this->assertEquals('t.org', $got[0]['sourceLocation']['source']);
		$this->assertEquals([0, 0, 0, 2, 0, 2], [
			$got[0]['sourceLocation']['startByte'], $got[0]['sourceLocation']['startLine'],
			$got[0]['sourceLocation']['startCol'], $got[0]['sourceLocation']['endByte'],
			$got[0]['sourceLocation']['endLine'], $got[0]['sourceLocation']['endCol'],
		], 'span covers content only (CRLF excluded)');
		$this->assertEquals('cd', $got[1]['text']);
		$this->assertEquals([4, 1, 0, 6, 1, 2], [
			$got[1]['sourceLocation']['startByte'], $got[1]['sourceLocation']['startLine'],
			$got[1]['sourceLocation']['startCol'], $got[1]['sourceLocation']['endByte'],
			$got[1]['sourceLocation']['endLine'], $got[1]['sourceLocation']['endCol'],
		], 'second line starts past ab + CRLF');
	}

	public function testChunkBoundariesDontMatter() {
		list($got,) = $this->run('x', ["ab\nc", "d\ne"]);
		$this->assertEquals(['ab', 'cd', 'e'], array_column($got, 'text'),
			'lines reassembled across pushes');
		$this->assertEquals(6, $got[2]['sourceLocation']['startByte'], 'absolute byte offsets');
		$this->assertEquals(2, $got[2]['sourceLocation']['startLine'], 'line index counts across chunks');
	}

	public function testCrLfSplitAcrossChunks() {
		list($got,) = $this->run('x', ["a\r", "\nb\n"]);
		$this->assertEquals(['a', 'b'], array_column($got, 'text'),
			'a CR/LF pair delivered in two chunks still ends one line');
		$this->assertEquals(1, $got[0]['sourceLocation']['endByte'], 'dropped CR not in span');
	}

	public function testLoneCRIsContent() {
		list($got,) = $this->run('x', ["a\rb"]);
		$this->assertEquals(1, count($got), 'no LF, so one flushed line at EOF');
		$this->assertSame("a\rb", $got[0]['text']);
		$this->assertEquals(3, $got[0]['sourceLocation']['endCol'], 'lone CR counts as content column');
	}

	public function testEmptyLinesPreserved() {
		list($got,) = $this->run('x', ["\n\na\n"]);
		$this->assertEquals(['', '', 'a'], array_column($got, 'text'), 'blank lines are lines');
		$mid = $got[1]['sourceLocation'];
		$this->assertEquals($mid['startByte'], $mid['endByte'], 'empty line span is zero-width');
		$this->assertEquals(1, $mid['startByte'], 'second line sits after the first LF');
		$this->assertEquals(1, $mid['startLine']);
	}

	public function testNoPhantomLineAfterTrailingNewline() {
		list($got,) = $this->run('x', ["a\n"]);
		$this->assertEquals(1, count($got), 'terminated input yields no extra empty line');
	}

	public function testEmptyInputEmitsNothingButEof() {
		list($got, $eofCount) = $this->run('x', []);
		$this->assertEquals(0, count($got), 'nothing to emit');
		$this->assertEquals(1, $eofCount, 'marker still forwarded');
	}

	public function testTokensArePlainArrays() {
		list($got,) = $this->run('x', ["hi\n"]);
		$this->assertEquals(['sourceLocation', 'text'], array_keys($got[0]),
			'line token shape: sourceLocation + text, no classRef (context-typed)');
	}

	public function testMultiByteSafetyAcrossChunks() {
		// "é" is two UTF-8 bytes; fed one byte at a time, it must reassemble
		// intact (byte-based spans, never a mid-codepoint split).
		list($got,) = $this->run('x', ["\xC3", "\xA9", " ok\n"]);
		$this->assertEquals(["\xC3\xA9 ok"], array_column($got, 'text'), 'codepoint never split');
		$this->assertEquals(5, $got[0]['sourceLocation']['endByte'], 'spans are byte counts');
		$this->assertEquals(5, $got[0]['sourceLocation']['endCol'], 'columns are bytes too at this stage');
	}
}
