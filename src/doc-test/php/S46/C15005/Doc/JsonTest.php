<?php

/**
 * Tests for the JSON view of the document model: org in, pretty JSON out,
 * and back to an equal tree (proving the array shape is JSON-native).
 *
 * @see S46_C15005_Doc_Json
 */
class S46_C15005_Doc_JsonTest extends TOGoS_SimplerTest_TestCase
{
	public function testOrgToJsonRoundTrip() {
		$doc = S46_C15005_Parser_Org::parseBlob(
			new Nife_StringBlob( "* Top\n\nBody.\n\n- one\n  * two\n" ), 'rt.org' );
		$blob = S46_C15005_Doc_Json::blob( $doc );
		$json = (string)$blob;
		$this->assertTrue( strpos( $json, 'tag:nuke24.net,2026-11:s46c15005:NodeType:Section' ) !== false,
			'classRef URIs appear verbatim' );
		$this->assertTrue( strpos( $json, '"startByte"' ) !== false, 'sourceLocations included' );
		$this->assertTrue( strpos( $json, "\n" ) !== false, 'pretty-printed multiline' );
		$round = S46_C15005_Doc_Json::parse( $blob );
		$this->assertEquals( $doc, $round, 'tree -> JSON -> tree is exact' );
	}

	public function testChildrenSerializeAsLists() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( "para\n" ), 'l.org' );
		$json = (string)S46_C15005_Doc_Json::blob( $doc );
		// children must be JSON arrays, never objects with integer-string keys.
		$this->assertTrue( preg_match( '/"children"\s*:\s*\[/', $json ) === 1,
			'children encoded as list syntax' );
	}

	public function testEmptyDocumentChildrenStayLists() {
		$doc = S46_C15005_Parser_Org::parseBlob( new Nife_StringBlob( '' ), 'e.org' );
		$round = S46_C15005_Doc_Json::parse( S46_C15005_Doc_Json::blob( $doc ) );
		$this->assertSame( [], $round['children'], 'empty children survives as empty list' );
	}

	public function testParseRejectsNonContainers() {
		$threw = false;
		try {
			S46_C15005_Doc_Json::parse( '5' );
		} catch( Exception $e ) {
			$threw = true;
		}
		$this->assertTrue( $threw, 'scalar JSON is not a document' );
	}
}
