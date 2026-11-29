<?php

/**
 * Pure tests for S46_C15004_TOGETLTSVParser: no database, no filesystem.
 * Run under bare phpsimplertest with no grants.
 */
class S46_C15004_TOGETLTSVParserTest extends TOGoS_SimplerTest_TestCase
{
	public function testParseLine_expandsFiveColumns() {
		$p = new S46_C15004_TOGETLTSVParser();
		$p->parseLine('#alias gen: tag:nuke24.net,2026-11:general:', 1);
		$row = $p->parseLine(
			'import1 L1C1 gen:Foo gen:bar data:,hi', 1);
		$this->assertEquals(
			[
				'import1',
				'L1C1',
				'tag:nuke24.net,2026-11:general:Foo',
				'tag:nuke24.net,2026-11:general:bar',
				'data:,hi',
			],
			$row, 'five expanded columns');
	}

	public function testParseLine_skipsBlankCommentAndDirectives() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->assertNull($p->parseLine('', 1), 'blank line');
		$this->assertNull($p->parseLine('   ', 2), 'whitespace line');
		$this->assertNull($p->parseLine('# not a directive', 3), 'free comment');
		$this->assertNull($p->parseLine(
			'#format '.S46_C15004_TOGETLTSVParser::FORMAT_URI, 4), 'valid format line');
	}

	public function testParseLine_passesThroughUnknownDirectives() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->assertNull($p->parseLine('#somethingelse foo bar', 1), 'unknown directive ignored');
	}

	public function testWrongColumnCountThrows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->expectException('RuntimeException');
		$p->parseLine('only four fields here', 1);
	}

	public function testBadFormatIriThrows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->expectException('RuntimeException');
		$p->parseLine('#format urn:uuid:not-the-right-format', 1);
	}

	public function testFormatWithoutIriThrows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->expectException('RuntimeException');
		$p->parseLine('#format', 1);
	}

	public function testAliasWithWrongArityThrows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->expectException('RuntimeException');
		$p->parseLine('#alias lonely-name', 1);
	}

	public function testInvokingWithNullPropagatesEofToRowSink() {
		$seen = [];
		$p = new S46_C15004_TOGETLTSVParser(function( $row ) use (&$seen) { $seen[] = $row; });
		$p("#format ".S46_C15004_TOGETLTSVParser::FORMAT_URI."\n"); // directive: no row
		$p("s - gen:a gen:b data:,v\n");                             // one row
		$p(null);                                                    // EOF -> null to sink
		$this->assertEquals(
			[['s', '-', 'gen:a', 'gen:b', 'data:,v'], null],
			$seen, 'row pushed, then the EOF null propagated');
	}

	public function testFormatWithTrailingJunkThrows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$this->expectException('RuntimeException');
		$p->parseLine('#format '.S46_C15004_TOGETLTSVParser::FORMAT_URI.' extra', 1);
	}

	public function testParseAll_returnsOnlyDataRows() {
		$p = new S46_C15004_TOGETLTSVParser();
		$rows = $p->parseAll([
			'#format '.S46_C15004_TOGETLTSVParser::FORMAT_URI,
			'#alias a: http://e/a/',
			'',
			'x - a:subj a:pred a:obj',
			'# trailing comment',
		]);
		$this->assertEquals(1, count($rows), 'one data row');
		$this->assertEquals(
			['x', '-', 'http://e/a/subj', 'http://e/a/pred', 'http://e/a/obj'],
			$rows[0], 'expanded row');
	}

	// --- alias expansion unit cases ---

	public function testExpandAlias_exactMatchReturnsTarget() {
		$this->assertEquals('http://e/a/',
			S46_C15004_TOGETLTSVParser::expandAlias('a:', ['a:'=>'http://e/a/']),
			'token equal to alias expands to bare target');
	}

	public function testExpandAlias_longestPrefixWins() {
		$aliases = [
			'ge'=>'nope/',
			'gen:'=>'http://e/general/',
		];
		$this->assertEquals('http://e/general/name',
			S46_C15004_TOGETLTSVParser::expandAlias('gen:name', $aliases),
			'longest namespace alias applied');
	}

	public function testExpandAlias_ignoresNonNamespaceAlias() {
		// An alias not ending in : # / must not prefix-match.
		$this->assertEquals('abc:xyz',
			S46_C15004_TOGETLTSVParser::expandAlias('abc:xyz', ['abc'=>'BAD/']),
			'non-namespace alias is not a prefix match');
	}

	public function testExpandAlias_noMatchPassesThrough() {
		$this->assertEquals('http://elsewhere/x',
			S46_C15004_TOGETLTSVParser::expandAlias('http://elsewhere/x', ['a:'=>'http://e/a/']),
			'unmatched token unchanged');
	}

	public function testExpandHead_expandsLeadingRefOnly() {
		$aliases = ['d:'=>'http://e/d/'];
		$this->assertEquals('http://e/d/x|d:not-expanded',
			S46_C15004_TOGETLTSVParser::expandHead('d:x|d:not-expanded', $aliases),
			'first ref expands, everything from first | stays verbatim');
	}

	public function testExpandHead_dataLiteralDatatypeUntouched() {
		$aliases = ['xsd:'=>'http://www.w3.org/2001/XMLSchema#'];
		// data: payload has no alias; the |datatype token is left verbatim (MVP).
		$this->assertEquals('data:,123|xsd:integer',
			S46_C15004_TOGETLTSVParser::expandHead('data:,123|xsd:integer', $aliases),
			'data: head has no alias match; suffix kept raw');
	}

	public function testIsNamespaceAlias_detectsTrailingSeparators() {
		$this->assertTrue(S46_C15004_TOGETLTSVParser::isNamespaceAlias('a:'), 'colon');
		$this->assertTrue(S46_C15004_TOGETLTSVParser::isNamespaceAlias('a#'), 'hash');
		$this->assertTrue(S46_C15004_TOGETLTSVParser::isNamespaceAlias('a/'), 'slash');
		$this->assertFalse(S46_C15004_TOGETLTSVParser::isNamespaceAlias('a'), 'bare');
	}
}
