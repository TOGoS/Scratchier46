<?php

/**
 * Tests for the sourceLocation array convention and its rendering helpers.
 *
 * Convention: a sourceLocation is a plain array
 * {source, startByte, startLine, startCol, endByte, endLine, endCol},
 * all offsets zero-based. Display form is the TOGETLTSV-style
 * "L<line>C<col>...L<line>C<col>" with 1-based coordinates.
 *
 * @see TOGoS_TS1009_Common_SourceLocation
 */
class TOGoS_TS1009_Common_SourceLocationTest extends TOGoS_SimplerTest_TestCase
{
	public function testCreateStoresZeroBasedFields() {
		$loc = TOGoS_TS1009_Common_SourceLocation::create('a.org', 10, 2, 0, 25, 2, 15);
		$this->assertEquals([
			'source' => 'a.org',
			'startByte' => 10, 'startLine' => 2, 'startCol' => 0,
			'endByte' => 25, 'endLine' => 2, 'endCol' => 15,
		], $loc, 'plain array, exact keys, zero-based as given');
	}

	public function testToStringUsesOneBasedDisplay() {
		$loc = TOGoS_TS1009_Common_SourceLocation::create('a.org', 10, 2, 0, 25, 2, 15);
		$this->assertEquals('L3C1...L3C16',
			TOGoS_TS1009_Common_SourceLocation::toString($loc),
			'TOGETLTSV-style rendering, source not included');
	}

	public function testFromStringRoundTrip() {
		$loc = TOGoS_TS1009_Common_SourceLocation::fromString('L3C1...L11C5', 'a.org');
		$this->assertEquals(2, $loc['startLine'], 'display L3 -> zero-based 2');
		$this->assertEquals(0, $loc['startCol'], 'display C1 -> zero-based 0');
		$this->assertEquals(10, $loc['endLine'], 'display L11 -> zero-based 10');
		$this->assertEquals(4, $loc['endCol'], 'display C5 -> zero-based 4');
		$this->assertEquals('a.org', $loc['source'], 'source label attached');
		$this->assertNull($loc['startByte'], 'LC tokens do not imply byte offsets');
		$this->assertEquals('L3C1...L11C5',
			TOGoS_TS1009_Common_SourceLocation::toString($loc), 'round-trips');
	}

	public function testFromStringLowercaseIsZeroBased() {
		// Per TOGETLTSV grammar (Location.java in S0036): l/c are 0-based,
		// normalized to the same internal shape as their L/C equivalents.
		$this->assertEquals(
			TOGoS_TS1009_Common_SourceLocation::fromString('L3C1...L11C5', 'a.org'),
			TOGoS_TS1009_Common_SourceLocation::fromString('l2c0...l10c4', 'a.org'),
			'lowercase parses zero-based');
		$this->assertEquals('L3C1',
			TOGoS_TS1009_Common_SourceLocation::toString(
				TOGoS_TS1009_Common_SourceLocation::fromString('l2c0', 'x')),
			'single position renders without end; canonical display is uppercase 1-based');
	}

	public function testByteOffsetTokens() {
		$span = TOGoS_TS1009_Common_SourceLocation::fromString('b10...b23', 'x');
		$this->assertEquals(10, $span['startByte']);
		$this->assertEquals(23, $span['endByte']);
		$this->assertNull($span['startLine'], 'b tokens carry no line/col');
		$this->assertEquals('b10...b23', TOGoS_TS1009_Common_SourceLocation::toString($span),
			'byte form round-trips when it is all we know');
		$at = TOGoS_TS1009_Common_SourceLocation::fromString('b0', 'x');
		$this->assertEquals(0, $at['startByte'], 'b0 is the very beginning');
		$this->assertNull($at['endByte'], 'bare position, no span');
		$this->assertEquals('b0', TOGoS_TS1009_Common_SourceLocation::toString($at));
	}

	public function testDashIsNoLocation() {
		$this->assertNull(TOGoS_TS1009_Common_SourceLocation::fromString('-', 'x'),
			'TOGETLTSV null-location marker');
	}

	public function testToStringPrefersLineColumn() {
		$both = TOGoS_TS1009_Common_SourceLocation::create('x', 10, 2, 0, 25, 2, 15);
		$this->assertEquals('L3C1...L3C16',
			TOGoS_TS1009_Common_SourceLocation::toString($both),
			'arrays may carry both representations; display prefers the familiar one');
	}

	public function testFromStringRejectsGarbage() {
		$this->assertNull(TOGoS_TS1009_Common_SourceLocation::fromString('nonsense', 'a.org'),
			'unparseable -> null (caller decides severity)');
		$this->assertNull(TOGoS_TS1009_Common_SourceLocation::fromString('L1C1x', 'a.org'),
			'anchored: trailing junk rejected');
	}

	public function testCovers() {
		// Byte membership is half-open: [startByte, endByte). Empty ranges are
		// legal (a zero-width point), and adjacent ranges never overlap.
		$a = TOGoS_TS1009_Common_SourceLocation::create('x', 0, 0, 0, 5, 0, 5);
		$b = TOGoS_TS1009_Common_SourceLocation::create('y', 5, 0, 5, 12, 1, 2);
		$this->assertTrue(TOGoS_TS1009_Common_SourceLocation::covers($a, 0), 'start is inclusive');
		$this->assertTrue(TOGoS_TS1009_Common_SourceLocation::covers($a, 4), 'last covered byte');
		$this->assertFalse(TOGoS_TS1009_Common_SourceLocation::covers($a, 5), 'end is exclusive');
		$this->assertFalse(TOGoS_TS1009_Common_SourceLocation::covers($b, 7, 'x'), 'other source never covered');
		$this->assertTrue(TOGoS_TS1009_Common_SourceLocation::covers($b, 7, 'y'), 'matching source ok');
		$empty = TOGoS_TS1009_Common_SourceLocation::create('x', 3, 0, 3, 3, 0, 3);
		$this->assertFalse(TOGoS_TS1009_Common_SourceLocation::covers($empty, 3), 'zero-width covers nothing');
		$positionOnly = TOGoS_TS1009_Common_SourceLocation::fromString('b5', 'x');
		$this->assertFalse(TOGoS_TS1009_Common_SourceLocation::covers($positionOnly, 5),
			'a bare position (endByte null) covers nothing');
	}

	public function testToStringDegradationForPartialData() {
		$lcNoCols = TOGoS_TS1009_Common_SourceLocation::create( 'x', 5, 3, null, 9, null, null );
		$this->assertSame( 'b5...b9', TOGoS_TS1009_Common_SourceLocation::toString( $lcNoCols ),
			'lines without columns have no grammar spelling; bytes take over' );
		$lineOnly = TOGoS_TS1009_Common_SourceLocation::create( 'x', null, 3, null, null, null, null );
		$this->assertSame( '-', TOGoS_TS1009_Common_SourceLocation::toString( $lineOnly ),
			'unrepresentable rather than fabricated' );
	}
}
