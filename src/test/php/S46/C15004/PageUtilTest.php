<?php

/**
 * Tests for the pure/static pieces of PageUtil (IDB-ref display primitives).
 *
 * @see S46_C15004_PageUtil
 */
class S46_C15004_PageUtilTest extends TOGoS_SimplerTest_TestCase
{
	public function testSplitPipelinePlain() {
		$this->assertEquals(['http://x/y.png', null],
			S46_C15004_PageUtil::splitPipeline('http://x/y.png'), 'no bar, no tail');
	}

	public function testSplitPipelineLiteralWithDatatype() {
		$this->assertEquals(['data:,42', 'xsd:integer'],
			S46_C15004_PageUtil::splitPipeline('data:,42|xsd:integer'), 'head is the only URI-shaped part');
	}

	public function testSplitPipelineMultiTail() {
		$this->assertEquals(['data:,x', 'a|b'],
			S46_C15004_PageUtil::splitPipeline('data:,x|a|b'), 'everything after the first bar is the tail');
	}

	public function testSplitPipelineEmptyTail() {
		$this->assertEquals(['data:,x', null],
			S46_C15004_PageUtil::splitPipeline('data:,x|'), 'trailing bar alone is not a pending tail');
	}

	public function testLiteralTextKeepsEncodedBars() {
		// %7C must survive: the split happens on raw bars before decoding, so a
		// pipe *inside* the value is content, not structure.
		$this->assertEquals('a|b', S46_C15004_PageUtil::literalText('data:,a%7Cb'),
			'percent-encoded bar is literal text');
		$this->assertEquals('ab', S46_C15004_PageUtil::literalText('data:,ab|xsd:string'),
			'raw bar ends the value');
	}

	public function testLiteralTextTrimsTrailingWhitespace() {
		$this->assertEquals('thin.', S46_C15004_PageUtil::literalText('data:,thin.%0A%20'),
			'trailing newline/space stripped so the closing quote stays inline');
		$this->assertEquals("a\nb", S46_C15004_PageUtil::literalText('data:,a%0Ab%0A'),
			'interior newlines kept; only the tail is trimmed');
	}
}
