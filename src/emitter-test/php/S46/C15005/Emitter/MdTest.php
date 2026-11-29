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
}
