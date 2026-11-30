<?php

/**
 * Tests for the org hard line-break node: a paragraph line ending in '\'
 * emits a LineBreak child instead of a fold space, surviving org and md
 * round-trips and rendering <br> in html.
 *
 * @see S46_C15005_Parser_BlockBuilder
 */
class S46_C15005_Parser_LineBreakTest extends TOGoS_SimplerTest_TestCase
{
	private const T = 'tag:nuke24.net,2026-11:s46c15005:NodeType:';

	private function para( $org ) {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $org ), 'l.org' );
		return $doc['children'][0]['children']; // Paragraph children
	}

	private function refs( $nodes ) {
		return array_map( function ( $n ) { return str_replace( self::T, '', $n['classRef'] ); }, $nodes );
	}

	public function testTrailingBackslashBecomesLineBreak() {
		$kids = $this->para( "first\\\nsecond\n" );
		$this->assertSame( [ 'Text', 'LineBreak', 'Text' ], $this->refs( $kids ) );
		$this->assertSame( 'first', $kids[0]['text'] );
		$this->assertSame( 'second', $kids[2]['text'] );
		// LineBreak spans the backslash itself (byte 5..6)
		$this->assertSame( [ 5, 6 ], [ $kids[1]['sourceLocation']['startByte'], $kids[1]['sourceLocation']['endByte'] ] );
	}

	public function testBackslashSpaceThenBreak() {
		// org idiom: ' \' (space before backslash). Trailing spaces live in
		// the text until the break strip runs; canonical emit re-adds them.
		$kids = $this->para( "up \\\ndown\n" );
		$this->assertSame( [ 'Text', 'LineBreak', 'Text' ], $this->refs( $kids ) );
		$this->assertSame( 'up', $kids[0]['text'] );
	}

	public function testMidWordBackslashNotABreak() {
		$kids = $this->para( "path\\name continues\n" );
		$this->assertSame( [ 'Text' ], $this->refs( $kids ) );
		$this->assertSame( 'path\\name continues', $kids[0]['text'] );
	}

	public function testBreakInsideItemText() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( "- a\\\n  b\n" ), 'i.org' );
		$this->assertSame( [ 'Text', 'LineBreak', 'Text' ], $this->refs( $doc['children'][0]['children'] ) );
	}

	public function testBreakBeforeInlineStillParsesInline() {
		$kids = $this->para( "see *b*\\\nafter\n" );
		$this->assertSame( [ 'Text', 'Strong', 'LineBreak', 'Text' ], $this->refs( $kids ) );
	}

	public function testOrgRoundTripStable() {
		$src = "first\\\nsecond\n";
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $src ), 'r.org' );
		$out = S46_C15005_Emitter_Org::emit( $doc );
		$this->assertSame( $src, $out, 'backslash break re-emits byte-identically' );
		$again = S46_C15005_Emitter_Org::emit( S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $out ), 'r.org' ) );
		$this->assertSame( $out, $again );
	}

	public function testMdRoundTripAndHtml() {
		$src = "first\\\nsecond\n";
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $src ), 'r.org' );
		$md = S46_C15005_Emitter_Md::emit( $doc );
		$this->assertSame( "first\\\nsecond\n", $md, 'md uses the same hard-break spelling' );
		$html = S46_C15005_Emitter_Html::emit( $doc );
		$this->assertTrue( strpos( $html, 'first<br>' . "\n" . 'second' ) !== false, 'html gets a br' );
	}
}
