<?php

/**
 * Tests for the conversion pipeline facade: one registry of formats,
 * tree/text/blob entry points, and same-format "no-op" semantics
 * (parse+emit = projection onto canonical form, idempotent thereafter).
 *
 * @see S46_C15005_Pipeline_Pipeline
 */
class S46_C15005_Pipeline_PipelineTest extends TOGoS_SimplerTest_TestCase
{
	private function canon( $format, $text ) {
		return S46_C15005_Pipeline_Pipeline::convert(
			new Nife_StringBlob( $text ), 'x', $format, $format );
	}

	public function testRegistryHonesty() {
		$this->assertTrue( S46_C15005_Pipeline_Pipeline::canParse( 'org' ) );
		$this->assertTrue( S46_C15005_Pipeline_Pipeline::canParse( 'md' ) );
		$this->assertTrue( S46_C15005_Pipeline_Pipeline::canParse( 'json' ) );
		$this->assertFalse( S46_C15005_Pipeline_Pipeline::canParse( 'html' ), 'parser pending' );
		$this->assertTrue( S46_C15005_Pipeline_Pipeline::canEmit( 'html' ) );
		$this->assertTrue( S46_C15005_Pipeline_Pipeline::canEmit( 'json' ) );
		$formats = S46_C15005_Pipeline_Pipeline::formats();
		$this->assertSame( [ 'html', 'json', 'md', 'org' ], $formats, 'sorted, complete' );
	}

	public function testUnknownFormatListsOptions() {
		$threw = null;
		try {
			S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( 'x' ), 'x', 'tex', 'org' );
		} catch( S46_C15005_Pipeline_Exception $e ) {
			$threw = $e->getMessage();
		}
		$this->assertNotNull( $threw, 'unknown source rejected' );
		$this->assertTrue( strpos( $threw, "Pipeline cannot parse 'tex'" ) === 0,
			'message names the offender: '.$threw );
		$this->assertTrue( strpos( $threw, 'org' ) !== false, 'message lists known formats' );
	}

	public function testHtmlSourceRejectedUntilParserExists() {
		$threw = null;
		try {
			S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( '<p>x</p>' ), 'x', 'html', 'org' );
		} catch( S46_C15005_Pipeline_Exception $e ) {
			$threw = $e->getMessage();
		}
		$this->assertNotNull( $threw );
		$this->assertTrue( strpos( $threw, 'html' ) !== false, 'names the unsupported format' );
	}

	public function testSameFormatCanonicalIsNoOp() {
		$src = "#+TITLE: Doc\n\n* Head\n\ntext with *emphasis*\n\n- a\n  - b\n\n| x | y |\n|---|\n| 1 | 2 |\n";
		$once = $this->canon( 'org', $src );
		$twice = $this->canon( 'org', $once );
		$this->assertSame( $once, $twice, 'idempotent (no-op on canonical text)' );
		$this->assertSame( $src, $once, 'this fixture is already canonical' );
	}

	public function testJsonIsLosslessTransport() {
		$src = "* Head\n\ntext *b* [[u][d]]\n\n#+begin_example\nraw\n#+end_example\n";
		$json = S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( $src ), 't', 'org', 'json' );
		$back = S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( $json ), 't', 'json', 'org' );
		$this->assertSame( S46_C15005_Pipeline_Pipeline::convert(
			new Nife_StringBlob( $src ), 't', 'org', 'org' ), $back, 'org->json->org == org->org' );
	}

	public function testCrossFormatConverts() {
		$md = S46_C15005_Pipeline_Pipeline::convert(
			new Nife_StringBlob( "* H\n\nciao\n" ), 't', 'org', 'md' );
		$this->assertSame( "# H\n\nciao\n", $md );
		$html = S46_C15005_Pipeline_Pipeline::convert(
			new Nife_StringBlob( "a **b** _c_\n" ), 't', 'md', 'html' );
		$this->assertTrue( strpos( $html, '<p>a <strong>b</strong> <em>c</em></p>' ) !== false,
			'md->html works (** is strong in md, unlike org\'s single star)' );
	}

	public function testGarbageJsonSpeaksPipelineException() {
		$threw = null;
		try {
			S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( 'not json {{{' ), 'x', 'json', 'org' );
		} catch( S46_C15005_Pipeline_Exception $e ) {
			$threw = $e->getMessage();
		}
		$this->assertNotNull( $threw, 'malformed json wrapped (pickle L4)' );
	}

	public function testConversionIncludesAssociationPass() {
		// Pipeline trees are associated: named table + preamble survive
		// org->org byte-identically, and the JSON transport carries the
		// affiliated/Metadata structure (visible as keys in the tree).
		$src = "#+TITLE: Doc\n\n#+NAME: t1\n| a |\n| 1 |\n#+TBLFM: x\n";
		$this->assertSame( $src, $this->canon( 'org', $src ), 'canonical named-table is a no-op' );
		$json = S46_C15005_Pipeline_Pipeline::convert( new Nife_StringBlob( $src ), 't', 'org', 'json' );
		$this->assertTrue( strpos( $json, '"affiliated"' ) !== false, 'affiliated in transport' );
		$this->assertTrue( strpos( $json, 'NodeType:Metadata' ) !== false, 'wrapper in transport' );
		$this->assertSame( $src, S46_C15005_Pipeline_Pipeline::convert(
			new Nife_StringBlob( $json ), 't', 'json', 'org' ), 'json->org re-emits canonical' );
	}

	public function testStrictModeEscalatesWarnings() {
		$src = ":PROPERTIES:\nbad line\n:END:\n";
		$this->assertSame( 1, count( S46_C15005_Pipeline_Pipeline::warnings(
			new Nife_StringBlob( $src ), 'w', 'org' ) ) );
		$threw = null;
		try {
			S46_C15005_Pipeline_Pipeline::convertStrict( new Nife_StringBlob( $src ), 'w', 'org', 'org' );
		} catch( S46_C15005_Pipeline_Exception $e ) {
			$threw = $e->getMessage();
		}
		$this->assertNotNull( $threw, 'strict mode refuses recovering parses' );
		$this->assertTrue( strpos( $threw, 'L2C1...L2C9' ) !== false, 'summary carries locations: '.$threw );
		// clean input passes
		$this->assertSame( "text\n", S46_C15005_Pipeline_Pipeline::convertStrict(
			new Nife_StringBlob( "text\n" ), 'c', 'org', 'org' ) );
	}

	public function testGuessFormat() {
		$this->assertSame( 'org', S46_C15005_Pipeline_Pipeline::guessFormat( 'notes/Thing.org' ) );
		$this->assertSame( 'md', S46_C15005_Pipeline_Pipeline::guessFormat( 'x.MD' ) );
		$this->assertSame( 'html', S46_C15005_Pipeline_Pipeline::guessFormat( 'page.HTML' ) );
		$this->assertSame( 'json', S46_C15005_Pipeline_Pipeline::guessFormat( 'tree.json' ) );
		$this->assertNull( S46_C15005_Pipeline_Pipeline::guessFormat( 'data.tef' ), 'unknown yet' );
		$this->assertNull( S46_C15005_Pipeline_Pipeline::guessFormat( 'noext' ) );
	}

	public function testConvertPath() {
		$dir = sys_get_temp_dir().'/c15005-pth';
		@mkdir( $dir );
		$src = $dir.'/in.org';
		$dst = $dir.'/out.md';
		file_put_contents( $src, "* H\n\ntext *b*\n" );
		$this->assertSame( "# H\n\ntext **b**\n", S46_C15005_Pipeline_Pipeline::convertPath( $src, $dst ),
			'org *strong* becomes md **strong**' );
		$this->assertSame( file_get_contents( $dst ), "# H\n\ntext **b**\n", 'destination written' );
		// explicit source format beats the extension; destination must be guessable
		$this->assertSame( "# H\n\ntext **b**\n",
			S46_C15005_Pipeline_Pipeline::convertPath( $src, $dir.'/o2.md', 'org' ) );
		unlink( $dir.'/o2.md' );
		$threw = null;
		try {
			S46_C15005_Pipeline_Pipeline::convertPath( $src, $dir.'/o2', 'org' );
		} catch( S46_C15005_Pipeline_Exception $e ) {
			$threw = $e->getMessage();
		}
		$this->assertNotNull( $threw, 'unguessable destination extension is an error' );
		unlink( $src ); unlink( $dst ); rmdir( $dir );
	}

	public function testBlobIsPushSink() {
		$blob = S46_C15005_Pipeline_Pipeline::blob(
			new Nife_StringBlob( "hi\n" ), 't', 'md', 'html' );
		$this->assertTrue( $blob instanceof Nife_Blob, 'chainable blob output' );
		$got = '';
		$blob->writeTo( function ( $chunk ) use ( &$got ) { $got .= $chunk; } );
		$this->assertTrue( strpos( $got, '<p>hi</p>' ) !== false, 'writeTo pushes content' );
	}
}
