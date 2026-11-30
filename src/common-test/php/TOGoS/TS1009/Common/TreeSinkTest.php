<?php

/**
 * Tests for the generic event->tree assembler: the "mountain top" consumer
 * of the Open / Open+Close / Close stream, format-agnostic by design.
 *
 * @see TOGoS_TS1009_Common_TreeSink
 */
class TOGoS_TS1009_Common_TreeSinkTest extends TOGoS_SimplerTest_TestCase
{
	private function open( $classRef, $props = [] ) {
		return [ 'event' => TOGoS_TS1009_Common_Events::OPEN,
			'node' => array_merge( ['classRef' => $classRef], $props ) ];
	}
	private function openClose( $node ) {
		return [ 'event' => TOGoS_TS1009_Common_Events::OPEN_CLOSE, 'node' => $node ];
	}
	private function close( $loc = null ) {
		return [ 'event' => TOGoS_TS1009_Common_Events::CLOSE, 'sourceLocation' => $loc ];
	}

	public function testSimpleTree() {
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$doc = 'tag:nuke24.net,2026-11:s46c15005:NodeType:Document';
		$sink( $this->open( $doc ) );
		$sink( $this->openClose( [ 'classRef' => $doc, 'text' => 'hi' ] ) );
		$sink( $this->close() );
		$sink( null );
		$tree = $sink->getRoot();
		$this->assertEquals( $doc, $tree['classRef'], 'root classRef' );
		$this->assertEquals( 1, count( $tree['children'] ), 'one child' );
		$this->assertEquals( 'hi', $tree['children'][0]['text'], 'leaf passed through intact' );
	}

	public function testNesting() {
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$sink( $this->open( 'root' ) );
		$sink( $this->open( 'outer', ['level' => 1] ) );
		$sink( $this->openClose( ['classRef' => 'leafA'] ) );
		$sink( $this->open( 'inner' ) );
		$sink( $this->openClose( ['classRef' => 'leafB'] ) );
		$sink( $this->close() );
		$sink( $this->close() );
		$sink( $this->close() );
		$sink( null );
		$root = $sink->getRoot();
		$this->assertEquals( ['outer'], array_column( $root['children'], 'classRef' ) );
		$outer = $root['children'][0];
		$this->assertEquals( 1, $outer['level'], 'stub props survive' );
		$this->assertEquals( ['leafA', 'inner'], array_column( $outer['children'], 'classRef' ) );
		$this->assertEquals( ['leafB'], array_column( $outer['children'][1]['children'], 'classRef' ) );
	}

	public function testClosePatchesSourceLocation() {
		$openLoc = TOGoS_TS1009_Common_SourceLocation::create( 'f', 0, 0, 0, null, null, null );
		$finalLoc = TOGoS_TS1009_Common_SourceLocation::create( 'f', 0, 0, 0, 42, 5, 3 );
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$sink( $this->open( 'root' ) );
		$sink( $this->open( 'sect', ['sourceLocation' => $openLoc] ) );
		$sink( $this->close( $finalLoc ) );
		$sink( $this->close() );
		$sink( null );
		$this->assertEquals( $finalLoc, $sink->getRoot()['children'][0]['sourceLocation'],
			'retroactive end span written at close' );
	}

	public function testEmptyOpenedNodeHasChildrenList() {
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$sink( $this->open( 'root' ) );
		$sink( $this->open( 'empty' ) );
		$sink( $this->close() );
		$sink( $this->close() );
		$sink( null );
		$this->assertSame( [], $sink->getRoot()['children'][0]['children'],
			'children key is always a list, never absent/null' );
	}

	public function testUnbalancedCloseThrows() {
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$sink( $this->open( 'root' ) );
		$sink( $this->close() );
		$threw = false;
		try {
			$sink( $this->close() ); // nothing left open
		} catch( RuntimeException $e ) {
			$threw = true;
		}
		$this->assertTrue( $threw, 'unbalanced close is a pipeline bug, not silent acceptance' );
	}

	public function testEventAfterEofThrows() {
		$sink = new TOGoS_TS1009_Common_TreeSink();
		$sink( $this->open( 'root' ) );
		$sink( $this->close() );
		$sink( null );
		$threw = false;
		try {
			$sink( $this->openClose( [ 'classRef' => 'late' ] ) );
		} catch( RuntimeException $e ) {
			$threw = true;
		}
		$this->assertTrue( $threw, 'streams are over: late events indicate a broken stage' );
		$dupThrew = false;
		try {
			$sink( null );
		} catch( RuntimeException $e ) {
			$dupThrew = (bool) preg_match( '/duplicate end-of-input/', $e->getMessage() );
		}
		$this->assertTrue( $dupThrew, 'a repeated terminator gets its own diagnosis' );
	}
}
