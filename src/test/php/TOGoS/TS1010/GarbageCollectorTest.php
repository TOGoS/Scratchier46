<?php

/**
 * GarbageCollector and update-handling importer behavior, against in-memory
 * SQLite. Streams are synthetic; predicate/entity URIs are the real ones.
 */
class TOGoS_TS1010_GarbageCollectorTest extends TOGoS_SimplerTest_TestCase
{
	private function gc() {
		return new TOGoS_TS1010_GarbageCollector(new TOGoS_TS1010_Registry('/nonexistent-root'));
	}

	private function db() {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		return $pdo;
	}

	private function row( PDO $pdo, $source, $subject, $predicate, $object ) {
		$pdo->prepare('INSERT OR IGNORE INTO statement VALUES(?,?,?,?,?)')
			->execute([$source, '-', $subject, $predicate, $object]);
	}

	/** S1 (v1) and S2 (v2) share entity E; S3 has no identity. */
	private function populate( PDO $pdo ) {
		$E = 'tag:nuke24.net,2026-11:togetl:source:E';
		$this->row($pdo, 'S1', 'D1', TOGoS_TS1010_GarbageCollector::SOURCE_FILE, $E);
		$this->row($pdo, 'S1', 'D1', 'general:name', 'data:,Old');
		$this->row($pdo, 'S2', 'D2', TOGoS_TS1010_GarbageCollector::SOURCE_FILE, $E);
		$this->row($pdo, 'S2', 'D2', 'general:name', 'data:,New');
		$this->row($pdo, 'S3', 'D3', 'general:name', 'data:,Orphan');
		return $E;
	}

	public function testEntitiesAndOrphans() {
		$pdo = $this->db();
		$E = $this->populate($pdo);
		$gc = $this->gc();
		$this->assertEquals([$E], $gc->entitiesOf($pdo, ['S1']), 'entity read back');
		$this->assertEquals([], $gc->entitiesOf($pdo, []), 'no sources, no entities');
		$this->assertEquals(['S3'], $gc->sourcesWithoutIdentity($pdo, ['S1','S2','S3']),
			'identity-less source detected among loaded');
		$this->assertEquals(['S3'], $gc->sourcesWithoutIdentity($pdo), 'and in full scan');
	}

	public function testStaleGroupsKeepNewestByRowid() {
		$pdo = $this->db();
		$this->populate($pdo);
		$groups = $this->gc()->staleGroups($pdo);
		$this->assertTrue(count($groups) === 1, 'one stale entity');
		$this->assertEquals('S2', $groups[0]['keep'], 'newest (later rowid) kept');
		$this->assertEquals(['S1'], $groups[0]['drop'], 'older dropped');
	}

	public function testSupersedeForRemovesRivals() {
		$pdo = $this->db();
		$this->populate($pdo);
		$report = $this->gc()->supersedeFor($pdo, ['S2']);
		$this->assertEquals(1, $report['entities'], 'one entity claimed');
		$this->assertEquals(['S1'], $report['dropped'], 'rival identified');
		$all = $pdo->query('SELECT source FROM statement')->fetchAll(PDO::FETCH_COLUMN);
		$this->assertEquals(['S2','S3'], array_values(array_unique($all)),
			'rival rows gone; new load and unrelated orphan remain');
	}

	public function testSupersedeNoopWithoutRivals() {
		$pdo = $this->db();
		$this->populate($pdo);
		$report = $this->gc()->supersedeFor($pdo, ['S1', 'S2']);
		$this->assertEquals([], $report['dropped'], 'loaded sources never supersede each other');
	}
}
