<?php

/**
 * QueryString primitive tests: byte-exact keys (the grammar's '.' '$' ':'),
 * pair semantics, and duplicate folding into arrays.
 */
class TOGoS_TS1010_QueryStringTest extends TOGoS_SimplerTest_TestCase
{
	public function testPairsPreserveGrammarCharacters() {
		$pairs = TOGoS_TS1010_QueryString::parsePairs(
			'x=1&$format.layout=list&$anyText:containsWords=fi%20lam&empty=&novalue');
		$this->assertEquals([['x','1'], ['$format.layout','list'],
			['$anyText:containsWords','fi lam'], ['empty',''], ['novalue','']],
			$pairs, 'dots/colons/dollars survive; %20 decodes; bare names get empty value');
	}

	public function testPlusDecodesToSpacePercentPlusStays() {
		$p = TOGoS_TS1010_QueryString::parsePairs('q=a+b%2Bc');
		$this->assertEquals([['q', 'a b+c']], $p, 'form-style + and literal %2B');
	}

	public function testSplitOnFirstLiteralEqualsOnly() {
		$p = TOGoS_TS1010_QueryString::parsePairs('k=a=b&key%3Dx=c');
		$this->assertEquals([['k','a=b'], ['key=x','c']], $p,
			'raw = splits once; encoded %3D decodes into the key after splitting');
	}

	public function testPairsToParamsFoldsDuplicates() {
		$m = TOGoS_TS1010_QueryString::pairsToParams(
			TOGoS_TS1010_QueryString::parsePairs('a=1&b=2&a=3&a=4'));
		$this->assertEquals('2', $m['b'], 'single value stays scalar');
		$this->assertEquals(['1','3','4'], $m['a'], 'repeats become ordered lists');
	}

	public function testEmptyAndEdgeInputs() {
		$this->assertEquals([], TOGoS_TS1010_QueryString::parsePairs(''));
		$this->assertEquals([], TOGoS_TS1010_QueryString::parsePairs(null));
		$this->assertEquals([], TOGoS_TS1010_QueryString::parsePairs('&&&'));
		$this->assertEquals([['', 'x']], TOGoS_TS1010_QueryString::parsePairs('=x'),
			'leading = yields an empty key (pairs layer keeps it; map drops it)');
		$m = TOGoS_TS1010_QueryString::parse('=&a=1');
		$this->assertEquals(['a' => '1'], $m, 'empty keys dropped in the map');
	}
}
