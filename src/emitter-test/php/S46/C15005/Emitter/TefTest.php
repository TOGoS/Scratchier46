<?php

/**
 * TEF emission round-trips: canonical text survives parse->emit
 * byte-identically and parse->emit->parse is a fixpoint, including the
 * tricky content-boundary and '=='-escape shapes.
 *
 * @see S46_C15005_Emitter_Tef
 */
class S46_C15005_Emitter_TefTest extends TOGoS_SimplerTest_TestCase
{
	/** @return array [emitText, byteIdentical, fixpoint] */
	private function roundTrip( $src ) {
		$t1 = S46_C15005_Parser_Tef::parse( $src, 'r.tef' );
		$e1 = S46_C15005_Emitter_Tef::emit( $t1 );
		$t2 = S46_C15005_Parser_Tef::parse( $e1, 'r.tef' );
		$e2 = S46_C15005_Emitter_Tef::emit( $t2 );
		return [ $e1, $e1 === $src, $e1 === $e2 ];
	}

	public function testCanonicalRoundTripsByteIdentically() {
		// canonical continuation prefix is a TAB (see testSpaceContinuationNormalizesToTab)
		$src = "#!usr/bin/env tef\ntitle: An example\ntef:content-type: text/plain\n\nfile content here\n\n"
			."=journal-entry 2021-11-04\ntitle: Feeling gr8!\nnote: split\n\tacross lines\n\nWow today is amazing.\n\n"
			."=note\n==escaped: leading equals stays\n\nbody\n== <- equals\nlast\n";
		list( $e1, $same, $fix ) = $this->roundTrip( $src );
		$this->assertTrue( $same, 'canonical TEF re-emits byte-identically: '.var_export( $e1, true ) );
		$this->assertTrue( $fix, 'and is a fixpoint' );
	}

	public function testSpaceContinuationNormalizesToTab() {
		// architect's call: values are spec-exact (one ws char stripped),
		// emission always prefixes a tab; space-indented input drifts on
		// FIRST emit, then freezes
		$src = "note: split\n  across lines\n"; // two-space indent
		$t = S46_C15005_Parser_Tef::parse( $src, 's.tef' );
		$e1 = S46_C15005_Emitter_Tef::emit( $t );
		$this->assertSame( "note: split\n\t across lines\n", $e1,
			'tab replaces one space; the value keeps the other' );
		list( $e2, , $fix ) = $this->roundTrip( $e1 );
		$this->assertSame( $e1, $e2, 'and the tab form is the fixpoint' );
	}

	public function testContentWithoutFinalNewlineRoundTrips() {
		$src = "=e\n\nno trailing newline body";
		list( $e1, $same, $fix ) = $this->roundTrip( $src );
		$this->assertTrue( $same, 'EOF-without-LF content preserved exactly' );
		$this->assertTrue( $fix );
	}

	public function testCompactHeaderNormalizesToSpaced() {
		$src = "x-rdf-subject:http://example.org\nnext: ok\n";
		$t = S46_C15005_Parser_Tef::parse( $src, 'c.tef' );
		$e1 = S46_C15005_Emitter_Tef::emit( $t );
		$this->assertSame( "x-rdf-subject: http://example.org\nnext: ok\n", $e1,
			'compact header canonicalized (and warned at parse)' );
		$t2 = S46_C15005_Parser_Tef::parse( $e1, 'c.tef' );
		$this->assertSame( [], S46_C15005_Common_Diagnostics::collect( $t2 ), 'canonical text is clean' );
		$this->assertSame( $e1, S46_C15005_Emitter_Tef::emit( $t2 ) );
	}

	public function testEmptyEntryFollowedByEntryBoundary() {
		$src = "=a\n=b\n\ncontent\n";
		list( $e1, $same, $fix ) = $this->roundTrip( $src );
		$this->assertTrue( $same, 'empty-header entry keeps immediate boundary: '.str_replace( "\n", '\\n', $e1 ) );
		$this->assertTrue( $fix );
	}

	public function testWarningsInvisibleInTefText() {
		$src = "just prose, not a header\n";
		$t = S46_C15005_Parser_Tef::parse( $src, 'w.tef' );
		$this->assertSame( 1, count( S46_C15005_Common_Diagnostics::collect( $t ) ), 'bad header line warns' );
		$e = S46_C15005_Emitter_Tef::emit( $t );
		$this->assertSame( "just prose, not a header\n", $e, 'text round-trips byte-identically' );
		$t2 = S46_C15005_Parser_Tef::parse( $e, 'w.tef' );
		$this->assertSame( 1, count( S46_C15005_Common_Diagnostics::collect( $t2 ) ),
			'demoted content has an IMPLIED blank boundary: warning reproduces stably' );
		$this->assertSame( $e, S46_C15005_Emitter_Tef::emit( $t2 ) );
	}

	public function testJsonTransportLosslessForTefTrees() {
		$src = "=e x\nk: v\n\nbody\n";
		$t = S46_C15005_Parser_Tef::parse( $src, 'j.tef' );
		$back = S46_C15005_Common_JSON::parse( (string)S46_C15005_Common_JSON::blob( $t ) );
		$this->assertSame( S46_C15005_Emitter_Tef::emit( $t ), S46_C15005_Emitter_Tef::emit( $back ) );
	}

	public function testKitchenSinkFixtureRoundTrips() {
		// pickle round-8 M2: the fixture must be LOADED by the suite, not
		// just exist -- claims about it cannot rot unpinned
		$src = file_get_contents( dirname( __DIR__, 6 ) . '/fixtures/tef/kitchen-sink.tef' );
		$t1 = S46_C15005_Parser_Tef::parse( $src, 'ks.tef' );
		$e1 = S46_C15005_Emitter_Tef::emit( $t1 );
		$this->assertSame( $src, $e1, 'fixture re-emits byte-identically' );
		$t2 = S46_C15005_Parser_Tef::parse( $e1, 'ks.tef' );
		$this->assertSame( $e1, S46_C15005_Emitter_Tef::emit( $t2 ), 'and is a fixpoint' );
		$this->assertSame( [], S46_C15005_Common_Diagnostics::collect( $t1 ), 'zero warnings' );
		$kinds = [];
		$tally = function ( $n ) use ( &$tally, &$kinds ) {
			$k = str_replace( 'tag:nuke24.net,2026-11:s46c15005:NodeType:', '', $n['classRef'] );
			$kinds[$k] = ( $kinds[$k] ?? 0 ) + 1;
			foreach( $n['children'] ?? [] as $c ) $tally( $c );
		};
		$tally( $t1 );
		$this->assertSame( 5, $kinds['TefEntry'] ?? 0, 'fileHeader + 4 entries' );
		$this->assertSame( 4, $kinds['TefContent'] ?? 0 );
		$this->assertSame( 1, $kinds['TefDirective'] ?? 0, '#format line' );
		$this->assertSame( 1, $kinds['Comment'] ?? 0, 'shebang comment' );
		// valueless 'key:' header present and byte-exact (pickle M2 gap)
		$this->assertTrue( strpos( $src, "\nflag:\n" ) !== false, 'fixture contains a valueless header' );
		// entry bodies are the org-parser feed: spot-check one fixes there
		foreach( $t1['children'] as $e ) {
			foreach( $e['children'] ?? [] as $c ) {
				if( ( $c['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::TEF_CONTENT
					&& strpos( $c['text'], 'Wow today' ) !== false ) {
					$o = S46_C15005_Parser_Org::parse( $c['text'], 'ks.tef#body' );
					$x = S46_C15005_Emitter_Org::emit( $o );
					$this->assertSame( $x, S46_C15005_Emitter_Org::emit(
						S46_C15005_Parser_Org::parse( $x, 'ks.tef#body' ) ), 'body feed fixpoints' );
					$this->assertTrue( strpos( $x, '= <- an equal sign' ) !== false,
						'decoded content survives the org round-trip (re-escaping is Emitter_Tef\'s job, proven by the byte-identity above)' );
				}
			}
		}
	}
}
