<?php

/**
 * Tests for the sourceLocation array convention and its rendering helpers.
 *
 * Convention: a sourceLocation is a plain array
 * {source, startByte, startLine, startCol, endByte, endLine, endCol},
 * all offsets zero-based. Display form is the TOGETLTSV-style
 * "L<line>C<col>...L<line>C<col>" with 1-based coordinates.
 *
 * @see S46_C15005_Common_SourceLocation
 */
class S46_C15005_Common_SourceLocationTest extends TOGoS_SimplerTest_TestCase
{
	public function testCreateStoresZeroBasedFields() {
		$loc = S46_C15005_Common_SourceLocation::create('a.org', 10, 2, 0, 25, 2, 15);
		$this->assertEquals([
			'source' => 'a.org',
			'startByte' => 10, 'startLine' => 2, 'startCol' => 0,
			'endByte' => 25, 'endLine' => 2, 'endCol' => 15,
		], $loc, 'plain array, exact keys, zero-based as given');
	}

	public function testToStringUsesOneBasedDisplay() {
		$loc = S46_C15005_Common_SourceLocation::create('a.org', 10, 2, 0, 25, 2, 15);
		$this->assertEquals('L3C1...L3C16',
			S46_C15005_Common_SourceLocation::toString($loc),
			'TOGETLTSV-style rendering, source not included');
	}

	public function testFromStringRoundTrip() {
		$loc = S46_C15005_Common_SourceLocation::fromString('L3C1...L11C5', 'a.org');
		$this->assertEquals(2, $loc['startLine'], 'display L3 -> zero-based 2');
		$this->assertEquals(0, $loc['startCol'], 'display C1 -> zero-based 0');
		$this->assertEquals(10, $loc['endLine'], 'display L11 -> zero-based 10');
		$this->assertEquals(4, $loc['endCol'], 'display C5 -> zero-based 4');
		$this->assertEquals('a.org', $loc['source'], 'source label attached');
		$this->assertEquals('L3C1...L11C5',
			S46_C15005_Common_SourceLocation::toString($loc), 'round-trips');
	}

	public function testFromStringRejectsGarbage() {
		$this->assertNull(S46_C15005_Common_SourceLocation::fromString('nonsense', 'a.org'),
			'unparseable -> null (caller decides severity)');
		$this->assertNull(S46_C15005_Common_SourceLocation::fromString('L1C1', 'a.org'),
			'single point is not the range form');
	}

	public function testCovers() {
		// Byte membership is half-open: [startByte, endByte). Empty ranges are
		// legal (a zero-width point), and adjacent ranges never overlap.
		$a = S46_C15005_Common_SourceLocation::create('x', 0, 0, 0, 5, 0, 5);
		$b = S46_C15005_Common_SourceLocation::create('y', 5, 0, 5, 12, 1, 2);
		$this->assertTrue(S46_C15005_Common_SourceLocation::covers($a, 0), 'start is inclusive');
		$this->assertTrue(S46_C15005_Common_SourceLocation::covers($a, 4), 'last covered byte');
		$this->assertFalse(S46_C15005_Common_SourceLocation::covers($a, 5), 'end is exclusive');
		$this->assertFalse(S46_C15005_Common_SourceLocation::covers($b, 7, 'x'), 'other source never covered');
		$this->assertTrue(S46_C15005_Common_SourceLocation::covers($b, 7, 'y'), 'matching source ok');
		$empty = S46_C15005_Common_SourceLocation::create('x', 3, 0, 3, 3, 0, 3);
		$this->assertFalse(S46_C15005_Common_SourceLocation::covers($empty, 3), 'zero-width covers nothing');
	}
}
