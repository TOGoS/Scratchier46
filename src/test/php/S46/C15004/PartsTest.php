<?php

/**
 * Pure tests for the 3D-parts helpers: predicate grouping, literal decoding,
 * file classification. No database or filesystem.
 *
 * @see S46_C15004_Parts
 */
class S46_C15004_PartsTest extends TOGoS_SimplerTest_TestCase
{
	private function byPred() {
		return S46_C15004_Parts::groupByPredicate([
			['predicate' => S46_C15004_Parts::RDF_TYPE, 'object' => S46_C15004_Parts::TYPE_PART],
			['predicate' => S46_C15004_Parts::GENERAL.'shortDescription', 'object' => "data:,2x2%20cap"],
			['predicate' => S46_C15004_Parts::RDFS_COMMENT, 'object' => "data:,Print%20two%20of%20these."],
			['predicate' => S46_C15004_Parts::PARTS.'openscadRendering', 'object' => 'http://pic/p1148-top.png'],
			['predicate' => S46_C15004_Parts::PARTS.'stlFile', 'object' => 'http://files/p1148.stl'],
			['predicate' => S46_C15004_Parts::GENERAL.'isMemberOf', 'object' => 'urn:oid:1.3.6.1.4.1.44848.265.999'],
		]);
	}

	public function testIsPart() {
		$this->assertTrue(S46_C15004_Parts::isPart($this->byPred()), 'typed as Part');
		$this->assertFalse(S46_C15004_Parts::isPart([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::GENERAL.'Format']]), 'other type is not a part');
	}

	public function testIsCollection() {
		$this->assertTrue(S46_C15004_Parts::isCollection([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::TYPE_PART_SET]]), 'PartSet is a collection');
		$this->assertTrue(S46_C15004_Parts::isCollection([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::TYPE_PART_CATEGORY]]), 'PartCategory is');
		$this->assertFalse(S46_C15004_Parts::isCollection($this->byPred()), 'plain part is not');
		$this->assertFalse(S46_C15004_Parts::isCollection([]), 'no types is not');
	}

	public function testTypeLabel() {
		$this->assertEquals('Part Set', S46_C15004_Parts::typeLabel([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::TYPE_PART_SET]]), 'friendly set label');
		$this->assertEquals('Part Category', S46_C15004_Parts::typeLabel([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::TYPE_PART_CATEGORY]]), 'friendly category label');
		$this->assertEquals('Widget', S46_C15004_Parts::typeLabel([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::PARTS.'Widget']]), 'unmapped falls back to last segment');
		$this->assertEquals('Part / File', S46_C15004_Parts::typeLabel([
			S46_C15004_Parts::RDF_TYPE => [S46_C15004_Parts::TYPE_PART, S46_C15004_Parts::TOGETL.'File']]),
			'multiple types joined');
		$this->assertNull(S46_C15004_Parts::typeLabel([]), 'untyped has no label');
	}

	public function testFirstTextDecodesLiteral() {
		$this->assertEquals('2x2 cap',
			S46_C15004_Parts::firstText($this->byPred(), S46_C15004_Parts::SUMMARY),
			'short description decoded from data: form');
	}

	public function testFirstTextNullWhenAbsent() {
		$this->assertNull(S46_C15004_Parts::firstText($this->byPred(), S46_C15004_Parts::NAMES),
			'no name/title present');
	}

	public function testTextsSkipsExclude() {
		$texts = S46_C15004_Parts::texts($this->byPred(), S46_C15004_Parts::SUMMARY, '2x2 cap');
		$this->assertEquals([], $texts, 'heading text excluded from summary body');
	}

	public function testTextsReturnRawRefs() {
		$out = S46_C15004_Parts::texts($this->byPred(), S46_C15004_Parts::SUMMARY);
		$this->assertEquals(['data:,2x2%20cap'], $out,
			'refs undecoded so any embedded media-type slot survives to toHtmlRef');
	}

	public function testFirstObject() {
		$this->assertEquals('data:,2x2%20cap',
			S46_C15004_Parts::firstObject($this->byPred(), S46_C15004_Parts::SUMMARY), 'raw first value');
		$this->assertNull(S46_C15004_Parts::firstObject($this->byPred(), S46_C15004_Parts::NAMES),
			'absent predicates give null');
	}

	public function testFilesHttpOnlyWithNames() {
		$images = S46_C15004_Parts::files($this->byPred(), S46_C15004_Parts::IMAGES);
		$this->assertEquals([['url' => 'http://pic/p1148-top.png', 'name' => 'p1148-top.png', 'pending' => null]],
			$images, 'rendering becomes a url+name pair');
		$downloads = S46_C15004_Parts::files($this->byPred(), S46_C15004_Parts::DOWNLOADS);
		$this->assertEquals('http://files/p1148.stl', $downloads[0]['url'], 'stl link');
		$this->assertEquals('p1148.stl', $downloads[0]['name'], 'stl filename');
	}

	public function testFilesSplitsPipelineTails() {
		$files = S46_C15004_Parts::files(
			[S46_C15004_Parts::GENERAL.'file' => ['http://x/p1.stl|gzip']],
			[S46_C15004_Parts::GENERAL.'file']);
		$this->assertEquals('http://x/p1.stl', $files[0]['url'], 'href is head only');
		$this->assertEquals('gzip', $files[0]['pending'], 'tail surfaced as pending');
	}

	public function testFirstImage() {
		$this->assertEquals('http://pic/p1148-top.png',
			S46_C15004_Parts::firstImage($this->byPred(), S46_C15004_Parts::IMAGES), 'thumbnail url');
		$this->assertNull(S46_C15004_Parts::firstImage([], S46_C15004_Parts::IMAGES), 'no images -> null');
	}

	public function testLiteralTextForms() {
		$this->assertEquals('123', S46_C15004_Parts::literalText('data:,123'), 'bare literal');
		$this->assertEquals('123', S46_C15004_Parts::literalText('data:,123|xsd:integer'), 'datatype suffix stripped');
		$this->assertEquals('a b', S46_C15004_Parts::literalText('data:,a%20b'), 'percent-decoded');
		$this->assertEquals('urn:x', S46_C15004_Parts::literalText('urn:x'), 'non-data passthrough');
	}

	public function testFilenameFromUrl() {
		$this->assertEquals('p1.stl',
			S46_C15004_Parts::filename('http://h/uri-res/raw/urn:bitprint:A/p1.stl'), 'basename of path');
	}

	public function testSortKey() {
		$this->assertEquals([1148, 'urn:oid:...265.1148'],
			S46_C15004_Parts::sortKey('urn:oid:...265.1148'), 'numeric trailing id');
		$this->assertEquals('1148', (string) S46_C15004_Parts::sortKey('urn:oid:x.1148')[0], 'int value');
	}

	public function testIsHttp() {
		$this->assertTrue(S46_C15004_Parts::isHttp('https://x/y'), 'https');
		$this->assertFalse(S46_C15004_Parts::isHttp('urn:x'), 'urn is not http');
		$this->assertFalse(S46_C15004_Parts::isHttp('data:,x'), 'data is not http');
	}
}
