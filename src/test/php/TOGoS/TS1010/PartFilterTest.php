<?php

/**
 * PartFilter: query-string parsing, type-term expansion, error behavior, and
 * the togetltext()-backed word matching against percent-encoded literals.
 */
class TOGoS_TS1010_PartFilterTest extends TOGoS_SimplerTest_TestCase
{
	private function db() {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		TOGoS_TS1010_Database::registerSearchFunction($pdo);
		return $pdo;
	}

	private function row( PDO $pdo, $source, $subject, $predicate, $object ) {
		$pdo->prepare('INSERT OR IGNORE INTO statement VALUES(?,?,?,?,?)')
			->execute([$source, '-', $subject, $predicate, $object]);
	}

	private function P() { return 'tag:nuke24.net,2026-11:3dparts:Part'; }
	private function RDF() { return TOGoS_TS1010_Parts::RDF_TYPE; }

	private function buildFixture( PDO $pdo ) {
		// p1: description w/ encoded space+percent; p2: keyword; p3: wrong type.
		$this->row($pdo, 'S', 'p1', $this->RDF(), $this->P());
		$this->row($pdo, 'S', 'p1', 'tag:nuke24.net,2026-11:general:shortDescription',
			'data:,Filament%20port%20holder');
		$this->row($pdo, 'S', 'p2', $this->RDF(), $this->P());
		$this->row($pdo, 'S', 'p2', 'tag:nuke24.net,2026-11:general:keyword', 'data:,FILAMENT');
		$this->row($pdo, 'S', 'p3', $this->RDF(), 'tag:nuke24.net,2026-11:3dparts:PartSet');
		$this->row($pdo, 'S', 'p3', 'tag:nuke24.net,2026-11:general:shortDescription',
			'data:,filament spool stand');
	}

	private function subjects( PDO $pdo, TOGoS_TS1010_PartFilter $f ) {
		list($sql, $params) = $f->subjectsSql();
		$st = $pdo->prepare($sql);
		$st->execute($params);
		$out = array_column($st->fetchAll(), 'subject');
		sort($out);
		return $out;
	}

	public function testDefaultsToListAllParts() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$f = TOGoS_TS1010_PartFilter::fromParams([]);
		$this->assertEquals(['p1','p2'], $this->subjects($pdo, $f), 'no filters -> all Part-typed');
		$this->assertFalse($f->isFiltered(), 'empty filter is the plain list');
	}

	public function testWordMatchingDecodesAndLowercases() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$f = TOGoS_TS1010_PartFilter::fromParams(['anyText:containsWords' => 'Filament Port']);
		$this->assertEquals(['p1'], $this->subjects($pdo, $f),
			'both words ANDed, crossing %20 encoding and case');
		$this->assertTrue($f->isFiltered(), 'active search marks the filter');
	}

	public function testWordsMatchAcrossDifferentRows() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		// 'spool FILAMENT' on Parts: p2 has the keyword but no spool; p1 has
		// neither term's pair -> [] proves AND across words...
		$f = TOGoS_TS1010_PartFilter::fromParams(['anyText:containsWords' => 'spool FILAMENT']);
		$this->assertEquals([], $this->subjects($pdo, $f), 'both words must hit the same subject');
		// ...while p3 (PartSet-typed) HAS both, in different rows -> visible with a type filter.
		$g = TOGoS_TS1010_PartFilter::fromParams([
			'anyText:containsWords' => 'spool filament', 'type' => '3dparts:PartSet']);
		$this->assertEquals(['p3'], $this->subjects($pdo, $g),
			'AND is across statements of one subject, not one row');
	}

	public function testTypeAliasAndUri() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$f = TOGoS_TS1010_PartFilter::fromParams(['type' => '3dparts:PartSet']);
		$this->assertEquals('tag:nuke24.net,2026-11:3dparts:PartSet',
			$f->typeUri(), 'alias expanded');
		$this->assertEquals(['p3'], $this->subjects($pdo, $f));
		$u = TOGoS_TS1010_PartFilter::fromParams(['type' => 'urn:x:y']);
		$this->assertEquals('urn:x:y', $u->typeUri(), 'absolute URIs pass through');
	}

	public function testMalformedInputThrows() {
		$bad = false;
		try { TOGoS_TS1010_PartFilter::fromParams(['bogus:op' => 'x']); }
		catch( TOGoS_TS1010_BadRequestException $e ) { $bad = strpos($e->getMessage(), 'Unknown filter') === 0; }
		$this->assertTrue($bad, 'unknown field:op rejected, not silently dropped');
		$this->expectException('TOGoS_TS1010_BadRequestException');
		TOGoS_TS1010_PartFilter::fromParams(['type' => 'just-a-word']);
	}

	public function testArrayParamsThrow() {
		$this->expectException('TOGoS_TS1010_BadRequestException');
		TOGoS_TS1010_PartFilter::fromParams(['anyText:containsWords' => ['a', 'b']]);
	}

	public function testWildcardsInWordsAreLiteral() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$f = TOGoS_TS1010_PartFilter::fromParams(['anyText:containsWords' => '100%']);
		$this->assertEquals([], $this->subjects($pdo, $f), '% is escaped, not a wildcard');
	}
}
