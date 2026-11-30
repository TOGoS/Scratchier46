<?php

/**
 * In-repo source-fidelity test: parse fixtures/org/kitchen-sink.org, emit,
 * and assert the round-trip preserves content (after whitespace-collapse
 * and self-label link canonicalization) plus pins the expected structure.
 *
 * This generalizes the 1.2MB 3DPrintingLog.org verification (parse+emit was
 * byte-equal post-normalization) into something that runs anywhere, so the
 * guarantee cannot rot with an inaccessible private corpus.
 *
 * (An earlier note here claimed hard line breaks folded to spaces; the
 * LineBreak node has existed since c289119 — pickle round 8 L7 caught the
 * stale comment.)
 */
class S46_C15005_Emitter_FidelityTest extends TOGoS_SimplerTest_TestCase
{
	private function fixture() {
		return file_get_contents( dirname( __DIR__, 6 ) . '/fixtures/org/kitchen-sink.org' );
	}

	/** Normalize for fidelity comparison (applied to BOTH sides). */
	private function norm( $t ) {
		$t = preg_replace_callback( '/\[\[([^\[\]]+)\]\[([^\[\]]+)\]\]/', function ( $m ) {
			return $m[1] === $m[2] ? '[[' . $m[1] . ']]' : $m[0];
		}, $t );
		return trim( preg_replace( '/\s+/', ' ', $t ) );
	}

	public function testStructureCounts() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $this->fixture() ), 'ks.org' );
		$kinds = [];
		$tally = function ( $n ) use ( &$tally, &$kinds ) {
			$k = str_replace( 'tag:nuke24.net,2026-11:s46c15005:NodeType:', '', $n['classRef'] );
			$kinds[$k] = ( $kinds[$k] ?? 0 ) + 1;
			foreach( $n['children'] ?? [] as $c ) $tally( $c );
		};
		$tally( $doc );
		$this->assertSame( 1, $kinds['Table'] ?? 0, 'one table (with column-group separator)' );
		$this->assertSame( 3, $kinds['TableRow'] ?? 0 ); // header, dash-row is separator, x\y row
		$this->assertSame( 1, $kinds['TableSeparator'] ?? 0 );
		$this->assertSame( 1, $kinds['OrgLiteral'] ?? 0 );
		$this->assertSame( 1, $kinds['Comment'] ?? 0 );
		$this->assertSame( 2, $kinds['OrgDirective'] ?? 0, 'TITLE + NAME' );
		$this->assertSame( 1, $kinds['Metadata'] ?? 0, 'properties drawer' );
		$this->assertSame( 2, $kinds['Property'] ?? 0, 'CUSTOM_ID + STATUS' );
		$this->assertSame( 7, $kinds['Item'] ?? 0, 'two bullets + two ordered + three tasks' );
		$this->assertSame( 1, $kinds['HorizontalRule'] ?? 0 );
		$checkboxes = [];
		array_walk_recursive( $doc, function ( $v, $k ) use ( &$checkboxes ) {
			if( $k === 'checkbox' ) $checkboxes[] = $v;
		} );
		$this->assertSame( [ ' ', 'X', '-' ], $checkboxes, 'task states as data' );
		$this->assertSame( 6, $kinds['TableCell'] ?? 0, '3 rows x 2 cells (incl. the backslash row)' );
	}

	public function testBackslashesInsideCellsPreserved() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $this->fixture() ), 'ks.org' );
		$found = false;
		array_walk_recursive( $doc, function ( $v ) use ( &$found ) {
			if( is_string( $v ) && strpos( $v, 'x\\y' ) !== false ) $found = true;
		} );
		$this->assertTrue( $found, 'cell "x\\y" survives verbatim (no escape processing)' );
	}

	public function testKitchenSinkIsWarningFree() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $this->fixture() ), 'ks.org' );
		$ws = S46_C15005_Common_Diagnostics::collect( $doc );
		$this->assertSame( [], $ws, 'fixture stays clean: '.S46_C15005_Common_Diagnostics::summarize( $ws ) );
	}

	public function testRoundTripFidelity() {
		$src = $this->fixture();
		$doc1 = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $src ), 'ks.org' );
		$text = S46_C15005_Emitter_Org::emit( $doc1 );
		$doc2 = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $text ), 'ks.org' );
		$this->assertSame( $text, S46_C15005_Emitter_Org::emit( $doc2 ), 'emission is a fixpoint' );
		$this->assertSame( $this->norm( $src ), $this->norm( $text ),
			'content preserved up to documented canonicalizations' );
	}

	public function testJsonTransportIsLosslessOverCoreApi() {
		// the guarantee the removed facade pinned, now over the core API:
		// Common_JSON round-trips trees losslessly, so a tree can cross a
		// process boundary mid-conversion without changing meaning
		$src = "* Head\n\ntext *b* [[u][d]]\n\n#+begin_example\nraw\n#+end_example\n";
		$tree = S46_C15005_Parser_Org::parse( $src, 't.org' );
		$json = (string)S46_C15005_Common_JSON::blob( $tree );
		$back = S46_C15005_Common_JSON::parse( $json );
		$this->assertSame( S46_C15005_Emitter_Org::emit( $tree ),
			S46_C15005_Emitter_Org::emit( $back ), 'org->json->org == org->org' );
		$this->assertSame( S46_C15005_Emitter_Md::emit( $tree ),
			S46_C15005_Emitter_Md::emit( $back ), 'org->json->md == org->md' );
		// same-format composition is a canonicalizing no-op: idempotent
		$once = S46_C15005_Emitter_Org::emit( S46_C15005_Parser_Org::parse( $src, 't.org' ) );
		$twice = S46_C15005_Emitter_Org::emit( S46_C15005_Parser_Org::parse( $once, 't.org' ) );
		$this->assertSame( $once, $twice );
	}

	public function testLiteralInteriorByteExact() {
		// Pickle round-4 L2: make FidelityTest self-standing — norm() alone
		// could not notice dropped newlines inside a verbatim region.
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( $this->fixture() ), 'ks.org' );
		$literal = null;
		$find = function ( $n ) use ( &$find, &$literal ) {
			if( ( $n['classRef'] ?? '' ) === 'tag:nuke24.net,2026-11:s46c15005:NodeType:OrgLiteral' ) $literal = $n;
			foreach( $n['children'] ?? [] as $c ) $find( $c );
		};
		$find( $doc );
		$this->assertNotNull( $literal, 'fixture contains a literal block' );
		$this->assertSame( "verbatim |not| a table\nand a blank line follows\n",
			$literal['text'], 'interior newlines and trailing blank byte-exact' );
		$this->assertSame( '#+begin_example', $literal['open'] );
		$this->assertSame( '#+end_example', $literal['close'] );
	}
}
