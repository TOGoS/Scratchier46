<?php

/**
 * Tests for the markdown emitter and md round-trip fixpoints.
 *
 * Canonical markdown: '#' * level headings, single-space folded paragraphs,
 * list markers preserved with two-space nesting indent, fenced code keeping
 * the language word, bold '**', emphasis '*', code '`', strike '~~',
 * links [label](url) (always labeled form — stable across reparse),
 * images ![alt](url).
 *
 * @see S46_C15005_Emitter_Md
 */
class S46_C15005_Emitter_MdTest extends TOGoS_SimplerTest_TestCase
{
	public function testRoundTripFixpointOnTrees() {
		$inputs = [
			"# A\n\ntext\n\n## B\n\nmore\n",
			"- a\n  + b\n  + c\n- d\n",
			"para with **strong**, *em*, `code`, ~~gone~~, [t](http://u) and ![i](p.png)\n",
			"```php\n<?php\necho 1;\n```\n",
			"",
			"# H\n\n```js\nconst a = 1\n\nconst b = 2\n```\n\n- item\n  - nested\n",
			"- item\n  ```\ncode\n  ```\n",
			"[](u) and ![](p.png) and [x](y)\n",
			"~~~\na\n```\nb\n~~~\n",
			"```\nx\n\n```\n",
			"| a | b |\n|---+---|\n| 1 | 2 |\n",
			"- a\\\n  - b\n", // pickle H1: break-final item line above a nested item
			"a\n\\\nc\n",     // pickle H2: lone-backslash line
			"1. first\n\n3) third\n\n- [x] done\n\n---\n\n***\n\n___\n",
		];
		foreach( $inputs as $i => $sourceText ) {
			$doc1 = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $sourceText ), "in$i.md" );
			$text = S46_C15005_Emitter_Md::emit( $doc1 );
			$doc2 = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $text ), "in$i.md" );
			$this->assertEquals( S46_C15005_Common_TestSupport::stripLocations( $doc1 ),
				S46_C15005_Common_TestSupport::stripLocations( $doc2 ),
				"md trees stable across reparse for #{$i}" );
			$this->assertSame( $text, S46_C15005_Emitter_Md::emit( $doc2 ),
				"md text fixpoint for #{$i}" );
		}
	}

	public function testCanonicalFromCanonicalizedOrgStyleHeading() {
		$canonical = "# A *b* c\n\ntext\n";
		$doc = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $canonical ), 'c.md' );
		$this->assertSame( $canonical, S46_C15005_Emitter_Md::emit( $doc ) );
	}

	public function testCodeBlockInItemKeepsStructure() {
		// Pickle 3 H1: the md parser documents Item > CodeBlock; the emitter
		// must keep it a fenced block (indented), never glue "itemcode".
		$doc = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob(
			"- item\n  ```\ncode\n  ```\n" ), 'f.md' );
		$md = S46_C15005_Emitter_Md::emit( $doc );
		$this->assertFalse( strpos( $md, 'itemcode' ) !== false, 'no glued text' );
		$this->assertSame( "- item\n  ```\n  code\n  ```\n", $md );
		$again = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $md ), 'f.md' );
		$this->assertEquals(
			S46_C15005_Common_TestSupport::stripLocations( $doc ),
			S46_C15005_Common_TestSupport::stripLocations( $again ), 'reparse stable' );
	}

	public function testFenceCharChosenForBacktickContent() {
		// Pickle 3 M3: interior ``` lines must not terminate the fence.
		$doc = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob(
			"~~~\na\n```\nb\n~~~\n" ), 't.md' );
		$md = S46_C15005_Emitter_Md::emit( $doc );
		$this->assertTrue( strpos( $md, '~~~' ) === 0, 'tilde fence selected' );
		$again = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $md ), 't.md' );
		$this->assertSame( [ 'CodeBlock' ], array_map( function ( $n ) {
			return str_replace( 'tag:nuke24.net,2026-11:s46c15005:NodeType:', '', $n['classRef'] );
		}, $again['children'] ), 'reparses as exactly one CodeBlock' );
	}

	public function testFourSpaceBulletStillAnItem() {
		// Pickle round-4 M3: the branch that used to reference parent-private
		// state (warning + dead) is now honest — deep bullets are ALWAYS
		// items (documented CommonMark deviation; keeps the fixpoint).
		$doc = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob(
			"text\n\n    - deep\n" ), 'd.md' );
		$this->assertSame( [ 'Paragraph', 'Item' ], array_map( function ( $n ) {
			return str_replace( 'tag:nuke24.net,2026-11:s46c15005:NodeType:', '', $n['classRef'] );
		}, $doc['children'] ) );
		$text = S46_C15005_Emitter_Md::emit( $doc );
		$this->assertSame( $text, S46_C15005_Emitter_Md::emit(
			S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( $text ), 'd.md' ) ), 'fixpoint holds' );
	}

	public function testEmptyLinkLabelStaysEmpty() {
		$type = 'tag:nuke24.net,2026-11:s46c15005:NodeType:';
		$doc = S46_C15005_Parser_Md::parseBlob( new Nife_StringBlob( "[](u)\n" ), 'e.md' );
		$this->assertSame( '[](u)', trim( S46_C15005_Emitter_Md::emit( $doc ) ) );
	}

	public function testUnderlineDegradesToEmphasisMarker() {
		// md has no underline syntax. Emitting _t_ is the closest stable
		// spelling; reparse yields Emphasis, not Underline -- accepted
		// one-way degradation for cross-format output, pinned as a known edge.
		$type = 'tag:nuke24.net,2026-11:s46c15005:NodeType:';
		$md = S46_C15005_Emitter_Md::emit( [
			'classRef' => $type.'Document', 'children' => [
				[ 'classRef' => $type.'Paragraph', 'children' => [
					[ 'classRef' => $type.'Underline', 'children' => [
						[ 'classRef' => $type.'Text', 'text' => 'u' ] ] ] ] ] ],
		] );
		$this->assertSame( "_u_\n", $md );
	}

	public function testHardBreakSameSpellingAsOrg() {
		// Relocated from LineBreakTest: md uses the same ' \' hard-break idiom.
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( "first\\\nsecond\n" ), 'r.org' );
		$this->assertSame( "first\\\nsecond\n", S46_C15005_Emitter_Md::emit( $doc ) );
	}

	public function testAssociatedTreeEmitsByteIdentically() {
		// Affiliated lines + Metadata wrapper re-emit through the md emitter
		// in their org spelling (canonical directive preservation).
		$src = "#+TITLE: Doc\n\n#+NAME: t1\n| a |\n| 1 |\n#+TBLFM: x\n";
		$assoc = S46_C15005_Parser_OrgTransform::associate(
			S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $src ), 'a.org' ) );
		$this->assertSame( $src, S46_C15005_Emitter_Md::emit( $assoc ) );
	}

	public function testDrawerSurvivesMdEmission() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob(
			"* H\n:PROPERTIES:\n:CUSTOM_ID: abc\n:STATUS: go\n:END:\n\nbody\n" ), 'd.org' );
		$md = S46_C15005_Emitter_Md::emit( $doc ); // heading converts to '# H'; drawer lines do not
		$this->assertTrue(
			strpos( $md, ":PROPERTIES:\n:CUSTOM_ID: abc\n:STATUS: go\n:END:" ) !== false,
			'drawer survives the md emitter intact: '.str_replace( "\n", '\\n', $md ) );
	}
}
